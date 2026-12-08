<?php
declare(strict_types=1);

final class AppointmentService {
    public function __construct(private PDO $pdo) {}

    /**
     * Bệnh nhân đặt lịch khám (Được bảo vệ bằng Transaction và Pessimistic Locking FOR UPDATE)
     */
    public function book(int $patientUserId, int $slotId, string $type, ?int $serviceId = null, string $reason = ''): int {
        if (!in_array($type, ['Direct', 'Online'], true)) {
            throw new InvalidArgumentException('Hình thức khám không hợp lệ (chỉ chấp nhận Direct hoặc Online).');
        }

        $this->pdo->beginTransaction();
        try {
            $lock=$this->pdo->prepare("SELECT id FROM users WHERE id=? AND role='Patient' AND status='active' FOR UPDATE"); $lock->execute([$patientUserId]);
            if (!$lock->fetchColumn()) throw new RuntimeException('Tài khoản không hợp lệ.');
            // Khóa dòng slot để chống đặt trùng (Race Condition)
            $st = $this->pdo->prepare("
                SELECT s.id, s.doctor_id, s.start_at, s.end_at, s.status,
                       sch.status AS sch_status, ot.status AS ot_status,
                       d.consultation_fee,d.specialty_id,d.tier,d.is_active,u.status AS doctor_status, d.user_id AS doctor_user_id, u.full_name AS doctor_name
                FROM appointment_slots s
                JOIN doctors d ON d.id = s.doctor_id
                JOIN users u ON u.id = d.user_id
                LEFT JOIN doctor_schedules sch ON sch.id = s.schedule_id
                LEFT JOIN overtime_requests ot ON ot.id = s.overtime_id
                WHERE s.id = ?
                FOR UPDATE
            ");
            $st->execute([$slotId]);
            $slot = $st->fetch(PDO::FETCH_ASSOC);

            if (!$slot) {
                throw new RuntimeException('Khung giờ được chọn không tồn tại.');
            }

            // Kiểm tra trạng thái khung giờ
            if ($slot['status'] !== 'Available') {
                throw new RuntimeException('Khung giờ này vừa có người đặt hoặc không còn khả dụng.');
            }

            // Kiểm tra thời gian bắt đầu
            if (strtotime($slot['start_at']) <= time()) {
                throw new RuntimeException('Khung giờ này đã qua trong quá khứ. Vui lòng chọn khung giờ khác.');
            }

            // CHỈ CHO PHÉP ĐẶT NẾU LỊCH LÀM VIỆC ĐÃ ĐƯỢC ADMIN DUYỆT (Approved)
            $isApproved = ($slot['sch_status'] === 'Approved') || ($slot['ot_status'] === 'Approved');
            if (!$isApproved) {
                throw new RuntimeException('Lịch làm việc của bác sĩ chưa được Quản trị viên duyệt, chưa thể đặt khám.');
            }

            $overlap=$this->pdo->prepare("SELECT a.id FROM appointments a JOIN appointment_slots s ON s.id=a.slot_id WHERE a.patient_id=? AND a.status IN ('Pending','Confirmed') AND s.start_at < ? AND s.end_at > ? LIMIT 1");
            $overlap->execute([$patientUserId,$slot['end_at'],$slot['start_at']]);
            if ($overlap->fetchColumn()) throw new RuntimeException('Bạn đã có lịch khám trùng giờ.');
            // Tính giá khám
            $price = round((float)$slot['consultation_fee'] * ($slot['ot_status'] === 'Approved' ? 1.25 : 1));
            if(!$slot['is_active']||$slot['doctor_status']!=='active')throw new RuntimeException('Bác sĩ không nhận lịch');
            $codes=[1=>'SRV_GEN_01',2=>'SRV_CARD_01',3=>'SRV_DERM_01',4=>'SRV_PED_01'];$code=$type==='Online'?'SRV_TELE_01':($slot['ot_status']==='Approved'?'SRV_OVERTIME_01':($slot['tier']==='Expert'?'SRV_VIP_01':($codes[$slot['specialty_id']]??'SRV_SPEC_'.$slot['specialty_id'])));$svc=$this->pdo->prepare('SELECT id FROM services WHERE code=? AND is_active=1');$svc->execute([$code]);$serviceId=(int)$svc->fetchColumn();if(!$serviceId)throw new RuntimeException('Dịch vụ chưa khả dụng');

            // Trạng thái ban đầu dựa trên cấu hình hệ thống
            $requireApproval = get_setting('require_appointment_approval', '1') === '1';
            $initialStatus = $requireApproval ? 'Pending' : 'Confirmed';

            // Tạo lịch hẹn
            $stInsert = $this->pdo->prepare("
                INSERT INTO appointments (patient_id, doctor_id, slot_id, service_id, appointment_type, price, status, reason, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stInsert->execute([
                $patientUserId,
                $slot['doctor_id'],
                $slotId,
                $serviceId > 0 ? $serviceId : null,
                $type,
                $price,
                $initialStatus,
                trim($reason)
            ]);
            $appointmentId = (int)$this->pdo->lastInsertId();

            // Cập nhật trạng thái slot sang Booked
            $stUpSlot = $this->pdo->prepare("UPDATE appointment_slots SET status = 'Booked' WHERE id = ? AND status = 'Available'");
            $stUpSlot->execute([$slotId]);
            if ($stUpSlot->rowCount() !== 1) {
                throw new RuntimeException('Xung đột lịch: Khung giờ vừa được đặt bởi người khác. Vui lòng thử lại!');
            }

            // Nếu là khám Online -> Tự động khởi tạo phiên Telehealth
            if ($type === 'Online') {
                $roomCode = bin2hex(random_bytes(24));
                $joinUrl = null;
                $stTele = $this->pdo->prepare("
                    INSERT INTO telehealth_sessions (appointment_id, room_code, status, join_url, created_at)
                    VALUES (?, ?, 'Ready', ?, NOW())
                ");
                $stTele->execute([$appointmentId, $roomCode, $joinUrl]);
            }

            // Gửi thông báo cho bệnh nhân và bác sĩ
            $timeStr = format_datetime($slot['start_at']);
            if ($initialStatus === 'Pending') {
                send_notification(
                    $patientUserId,
                    "Yêu cầu đặt lịch #$appointmentId đang chờ duyệt",
                    "Yêu cầu đặt lịch khám với {$slot['doctor_name']} vào lúc $timeStr đã được ghi nhận và đang chờ Quản trị viên duyệt.",
                    $appointmentId
                );
            } else {
                send_notification(
                    $patientUserId,
                    "Lịch khám #$appointmentId đã được xác nhận",
                    "Lịch khám với {$slot['doctor_name']} vào lúc $timeStr đã được xác nhận thành công.",
                    $appointmentId
                );
            }

            // Bác sĩ nhận thông báo
            send_notification(
                (int)$slot['doctor_user_id'],
                "Có bệnh nhân đăng ký lịch khám mới",
                "Lịch khám mới #$appointmentId vào lúc $timeStr (Hình thức: $type).",
                $appointmentId
            );

            // Ghi audit log
            audit_log($patientUserId, 'CREATE_APPOINTMENT', 'Appointment', $appointmentId, 'Success', [
                'type' => $type, 'slot_id' => $slotId, 'price' => $price, 'status' => $initialStatus
            ]);

            $this->pdo->commit();
            return $appointmentId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Admin xác nhận lịch hẹn (Pending -> Confirmed)
     */
    public function confirm(int $appointmentId, int $adminUserId): void {
        $st = $this->pdo->prepare("
            SELECT a.*, s.start_at, u.full_name AS doctor_name, d.user_id AS doc_user_id, pat.full_name AS patient_name
            FROM appointments a
            JOIN appointment_slots s ON s.id = a.slot_id
            JOIN doctors d ON d.id = a.doctor_id
            JOIN users u ON u.id = d.user_id
            JOIN users pat ON pat.id = a.patient_id
            WHERE a.id = ?
        ");
        $st->execute([$appointmentId]);
        $ap = $st->fetch(PDO::FETCH_ASSOC);
        if (!$ap) throw new RuntimeException('Không tìm thấy lịch hẹn.');
        if ($ap['status'] !== 'Pending') throw new RuntimeException('Chỉ có thể xác nhận lịch hẹn đang ở trạng thái Chờ duyệt.');
        if (strtotime($ap['start_at']) <= time()) throw new RuntimeException('Lịch khám đã quá giờ.');

        $stUp = $this->pdo->prepare("UPDATE appointments SET status = 'Confirmed', rejection_reason = NULL, updated_at = NOW() WHERE id = ? AND status = 'Pending'");
        $stUp->execute([$appointmentId]);

        if (!$stUp->rowCount()) throw new RuntimeException('Lịch đã thay đổi.');
        $timeStr = format_datetime($ap['start_at']);
        send_notification((int)$ap['patient_id'], 'Lịch khám đã được xác nhận', "Lịch khám #$appointmentId với {$ap['doctor_name']} vào lúc $timeStr đã được phê duyệt.", $appointmentId);
        send_notification((int)$ap['doc_user_id'], 'Lịch khám đã xác nhận', "Lịch khám #$appointmentId với bệnh nhân {$ap['patient_name']} lúc $timeStr đã được xác nhận.", $appointmentId);

        audit_log($adminUserId, 'CONFIRM_APPOINTMENT', 'Appointment', $appointmentId, 'Success');
        if ($ap['appointment_type']==='Online') {
            $this->pdo->prepare("INSERT INTO telehealth_sessions(appointment_id,room_code,status) VALUES (?,?,'Ready') ON DUPLICATE KEY UPDATE status='Ready',join_url=NULL")->execute([$appointmentId,bin2hex(random_bytes(24))]);
        }
    }

    /**
     * Admin từ chối lịch hẹn
     */
    public function reject(int $appointmentId, int $adminUserId, string $reason): void {
        $st = $this->pdo->prepare("SELECT * FROM appointments WHERE id = ?");
        $st->execute([$appointmentId]);
        $ap = $st->fetch(PDO::FETCH_ASSOC);
        if (!$ap) throw new RuntimeException('Không tìm thấy lịch hẹn.');

        $this->pdo->beginTransaction();
        try {
            $stUp = $this->pdo->prepare("UPDATE appointments SET status = 'Rejected', rejection_reason = ?, updated_at = NOW() WHERE id = ? AND status = 'Pending'");
            $stUp->execute([trim($reason), $appointmentId]);
            if (!$stUp->rowCount()) throw new RuntimeException('Lịch đã thay đổi hoặc không hợp lệ.');

            // Trả lại slot về Available
            $stSlot = $this->pdo->prepare("UPDATE appointment_slots SET status = 'Available' WHERE id = ?");
            $stSlot->execute([$ap['slot_id']]);

            send_notification((int)$ap['patient_id'], 'Lịch hẹn bị từ chối', "Yêu cầu lịch khám #$appointmentId bị từ chối. Lý do: $reason", $appointmentId);
            audit_log($adminUserId, 'REJECT_APPOINTMENT', 'Appointment', $appointmentId, 'Success', ['reason' => $reason]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Hủy lịch khám (Bởi Bệnh nhân hoặc Admin)
     */
    public function cancel(int $appointmentId, int $userId, string $reason): void {
        $st = $this->pdo->prepare("SELECT * FROM appointments WHERE id = ?");
        $st->execute([$appointmentId]);
        $ap = $st->fetch(PDO::FETCH_ASSOC);
        if (!$ap) throw new RuntimeException('Không tìm thấy lịch hẹn.');

        if (!in_array($ap['status'], ['Pending', 'Confirmed'], true)) {
            throw new RuntimeException("Lịch hẹn đã ở trạng thái {$ap['status']}, không thể hủy.");
        }

        $this->pdo->beginTransaction();
        try {
            $stUp = $this->pdo->prepare("UPDATE appointments SET status = 'Cancelled', cancellation_reason = ?, cancelled_by = ?, updated_at = NOW() WHERE id = ? AND status IN ('Pending','Confirmed')");
            $stUp->execute([trim($reason), $userId, $appointmentId]);
            if (!$stUp->rowCount()) throw new RuntimeException('Lịch đã thay đổi hoặc không hợp lệ.');

            // Mở lại khung giờ cho người khác
            $stSlot = $this->pdo->prepare("UPDATE appointment_slots SET status = 'Available' WHERE id = ?");
            $stSlot->execute([$ap['slot_id']]);

            // Thông báo
            send_notification((int)$ap['patient_id'], 'Lịch khám đã được hủy', "Lịch khám #$appointmentId đã được hủy. Lý do: $reason", $appointmentId);
            
            $stDoc = $this->pdo->prepare("SELECT user_id FROM doctors WHERE id = ?");
            $stDoc->execute([$ap['doctor_id']]);
            $docUserId = (int)$stDoc->fetchColumn();
            send_notification($docUserId, 'Một lịch khám đã bị hủy', "Lịch khám #$appointmentId đã bị hủy. Lý do: $reason", $appointmentId);

            audit_log($userId, 'CANCEL_APPOINTMENT', 'Appointment', $appointmentId, 'Success', ['reason' => $reason]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Hoàn tất lịch khám (Bác sĩ khám xong)
     */
    public function complete(int $appointmentId, int $doctorUserId): void {
        $st = $this->pdo->prepare("UPDATE appointments SET status = 'Completed', updated_at = NOW() WHERE id = ?");
        $st->execute([$appointmentId]);
        audit_log($doctorUserId, 'COMPLETE_APPOINTMENT', 'Appointment', $appointmentId, 'Success');
    }
}
