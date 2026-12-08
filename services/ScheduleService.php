<?php
declare(strict_types=1);

final class ScheduleService {
    public function __construct(private PDO $pdo) {}

    /**
     * Bác sĩ đăng ký lịch làm việc định kỳ
     */
    public function registerSchedule(int $doctorId, string $date, string $start, string $end, string $shift, int $maxPatients = 10): int {
        if ($maxPatients < 1 || $maxPatients > 100) throw new InvalidArgumentException('Số bệnh nhân không hợp lệ.');
        if ($date < date('Y-m-d')) {
            throw new InvalidArgumentException('Không thể đăng ký lịch làm việc trong quá khứ.');
        }
        if ($start >= $end) {
            throw new InvalidArgumentException('Giờ kết thúc phải sau giờ bắt đầu.');
        }

        // Kiểm tra trùng lịch làm việc hoặc tăng ca
        $this->checkScheduleConflict($doctorId, $date, $start, $end);

        // Xem hệ thống có cấu hình tự động duyệt không
        $autoApprove = get_setting('require_schedule_approval', '1') === '0';
        $status = $autoApprove ? 'Approved' : 'Pending';

        $st = $this->pdo->prepare("
            INSERT INTO doctor_schedules (doctor_id, work_date, start_time, end_time, shift, max_patients, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $st->execute([$doctorId, $date, $start, $end, $shift, $maxPatients, $status]);
        $scheduleId = (int)$this->pdo->lastInsertId();

        // Lấy thông tin bác sĩ để ghi audit log và thông báo
        $stDoc = $this->pdo->prepare("SELECT user_id FROM doctors WHERE id = ?");
        $stDoc->execute([$doctorId]);
        $docUserId = (int)$stDoc->fetchColumn();

        audit_log($docUserId, 'CREATE_SCHEDULE', 'DoctorSchedule', $scheduleId, 'Success', [
            'date' => $date, 'start' => $start, 'end' => $end, 'shift' => $shift, 'status' => $status
        ]);

        if ($autoApprove) {
            $this->generateSlotsForSchedule($scheduleId, $doctorId, $date, $start, $end, 30, $maxPatients);
            send_notification($docUserId, 'Lịch làm việc đã kích hoạt tự động', "Lịch làm việc ngày $date ($start - $end) đã được kích hoạt.");
        } else {
            send_notification($docUserId, 'Đăng ký lịch làm việc thành công', "Lịch làm việc ngày $date ($start - $end) đã gửi lên Quản trị viên và đang Chờ duyệt.");
        }

        return $scheduleId;
    }

    /**
     * Bác sĩ đăng ký tăng ca ngoài giờ
     */
    public function registerOvertime(int $doctorId, string $date, string $start, string $end, string $reason, int $maxPatients = 6): int {
        if ($maxPatients < 1 || $maxPatients > 100) throw new InvalidArgumentException('Số bệnh nhân không hợp lệ.');
        if ($date < date('Y-m-d')) {
            throw new InvalidArgumentException('Không thể đăng ký tăng ca trong quá khứ.');
        }
        if ($start >= $end) {
            throw new InvalidArgumentException('Giờ kết thúc tăng ca phải sau giờ bắt đầu.');
        }
        if (trim($reason) === '') {
            throw new InvalidArgumentException('Vui lòng nêu rõ lý do tăng ca.');
        }

        $this->checkScheduleConflict($doctorId, $date, $start, $end);

        $st = $this->pdo->prepare("
            INSERT INTO overtime_requests (doctor_id, work_date, start_time, end_time, reason, max_patients, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, 'Pending', NOW())
        ");
        $st->execute([$doctorId, $date, $start, $end, trim($reason), $maxPatients]);
        $overtimeId = (int)$this->pdo->lastInsertId();

        $stDoc = $this->pdo->prepare("SELECT user_id FROM doctors WHERE id = ?");
        $stDoc->execute([$doctorId]);
        $docUserId = (int)$stDoc->fetchColumn();

        audit_log($docUserId, 'CREATE_OVERTIME', 'OvertimeRequest', $overtimeId, 'Success', [
            'date' => $date, 'start' => $start, 'end' => $end, 'reason' => $reason
        ]);

        send_notification($docUserId, 'Yêu cầu tăng ca đã ghi nhận', "Yêu cầu tăng ca ngày $date ($start - $end) đã được gửi tới Quản trị viên chờ phê duyệt.");

        return $overtimeId;
    }

    /**
     * Admin duyệt lịch làm việc
     */
    public function approveSchedule(int $scheduleId, int $adminUserId): void {
        $st = $this->pdo->prepare("SELECT * FROM doctor_schedules WHERE id = ? FOR UPDATE");
        $this->pdo->beginTransaction();
        try {
            $st->execute([$scheduleId]);
            $sch = $st->fetch(PDO::FETCH_ASSOC);
            if (!$sch) throw new RuntimeException('Không tìm thấy lịch làm việc.');
            if ($sch['status'] !== 'Pending') throw new RuntimeException('Lịch này đã được duyệt trước đó.');

            $lock=$this->pdo->prepare('SELECT id FROM doctors WHERE id=? FOR UPDATE');$lock->execute([$sch['doctor_id']]);
            if (strtotime($sch['work_date'].' '.$sch['start_time']) <= time()) throw new RuntimeException('Ca làm đã quá ngày.');
            foreach (['doctor_schedules','overtime_requests'] as $tbl) {
                $conflict=$this->pdo->prepare("SELECT id FROM $tbl WHERE doctor_id=? AND work_date=? AND status='Approved' AND start_time<? AND end_time>? LIMIT 1");
                $conflict->execute([$sch['doctor_id'],$sch['work_date'],$sch['end_time'],$sch['start_time']]);
                if($conflict->fetchColumn()) throw new RuntimeException('Ca làm chồng lấn với ca đã duyệt.');
            }
            $stUp = $this->pdo->prepare("UPDATE doctor_schedules SET status = 'Approved', approved_by = ?, approved_at = NOW(), rejection_reason = NULL WHERE id = ?");
            $stUp->execute([$adminUserId, $scheduleId]);

            // Sinh các khung giờ khám
            $this->generateSlotsForSchedule($scheduleId, (int)$sch['doctor_id'], $sch['work_date'], $sch['start_time'], $sch['end_time'], 30, (int)$sch['max_patients']);

            // Bác sĩ nhận thông báo
            $stDoc = $this->pdo->prepare("SELECT user_id FROM doctors WHERE id = ?");
            $stDoc->execute([$sch['doctor_id']]);
            $docUserId = (int)$stDoc->fetchColumn();

            send_notification($docUserId, 'Lịch làm việc đã được phê duyệt', "Lịch làm việc ngày " . format_date($sch['work_date']) . " ({$sch['start_time']} - {$sch['end_time']}) đã được Admin phê duyệt và công khai.");
            audit_log($adminUserId, 'APPROVE_SCHEDULE', 'DoctorSchedule', $scheduleId, 'Success');

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Admin từ chối lịch làm việc
     */
    public function rejectSchedule(int $scheduleId, int $adminUserId, string $reason): void {
        $st = $this->pdo->prepare("SELECT * FROM doctor_schedules WHERE id = ?");
        $st->execute([$scheduleId]);
        $sch = $st->fetch(PDO::FETCH_ASSOC);
        if (!$sch || $sch['status'] !== 'Pending') throw new RuntimeException('Chỉ được từ chối ca đang chờ duyệt.');

        $stUp = $this->pdo->prepare("UPDATE doctor_schedules SET status = 'Rejected', approved_by = ?, approved_at = NOW(), rejection_reason = ? WHERE id = ?");
        $stUp->execute([$adminUserId, trim($reason), $scheduleId]);

        // Hủy các slot chưa ai đặt nếu có
        $stDel = $this->pdo->prepare("DELETE FROM appointment_slots WHERE schedule_id = ? AND status = 'Available'");
        $stDel->execute([$scheduleId]);

        $stDoc = $this->pdo->prepare("SELECT user_id FROM doctors WHERE id = ?");
        $stDoc->execute([$sch['doctor_id']]);
        $docUserId = (int)$stDoc->fetchColumn();

        send_notification($docUserId, 'Lịch làm việc bị từ chối', "Lịch làm việc ngày " . format_date($sch['work_date']) . " bị từ chối. Lý do: $reason");
        audit_log($adminUserId, 'REJECT_SCHEDULE', 'DoctorSchedule', $scheduleId, 'Success', ['reason' => $reason]);
    }

    /**
     * Admin duyệt yêu cầu tăng ca
     */
    public function approveOvertime(int $overtimeId, int $adminUserId): void {
        $st = $this->pdo->prepare("SELECT * FROM overtime_requests WHERE id = ? FOR UPDATE");
        $this->pdo->beginTransaction();
        try {
            $st->execute([$overtimeId]);
            $ot = $st->fetch(PDO::FETCH_ASSOC);
            if (!$ot) throw new RuntimeException('Không tìm thấy yêu cầu tăng ca.');
            if ($ot['status'] !== 'Pending') throw new RuntimeException('Yêu cầu tăng ca này đã được duyệt.');

            $lock=$this->pdo->prepare('SELECT id FROM doctors WHERE id=? FOR UPDATE');$lock->execute([$ot['doctor_id']]);
            if (strtotime($ot['work_date'].' '.$ot['start_time']) <= time()) throw new RuntimeException('Ca làm đã quá ngày.');
            foreach (['overtime_requests','doctor_schedules'] as $tbl) {
                $conflict=$this->pdo->prepare("SELECT id FROM $tbl WHERE doctor_id=? AND work_date=? AND status='Approved' AND start_time<? AND end_time>? LIMIT 1");
                $conflict->execute([$ot['doctor_id'],$ot['work_date'],$ot['end_time'],$ot['start_time']]);
                if($conflict->fetchColumn()) throw new RuntimeException('Ca làm chồng lấn với ca đã duyệt.');
            }
            $stUp = $this->pdo->prepare("UPDATE overtime_requests SET status = 'Approved', approved_by = ?, approved_at = NOW(), rejection_reason = NULL WHERE id = ?");
            $stUp->execute([$adminUserId, $overtimeId]);

            // Sinh các slot cho ca tăng ca
            $this->generateSlotsForOvertime($overtimeId, (int)$ot['doctor_id'], $ot['work_date'], $ot['start_time'], $ot['end_time'], 30, (int)$ot['max_patients']);

            $stDoc = $this->pdo->prepare("SELECT user_id FROM doctors WHERE id = ?");
            $stDoc->execute([$ot['doctor_id']]);
            $docUserId = (int)$stDoc->fetchColumn();

            send_notification($docUserId, 'Yêu cầu tăng ca đã được phê duyệt', "Yêu cầu tăng ca ngày " . format_date($ot['work_date']) . " ({$ot['start_time']} - {$ot['end_time']}) đã được phê duyệt mở khung giờ.");
            audit_log($adminUserId, 'APPROVE_OVERTIME', 'OvertimeRequest', $overtimeId, 'Success');

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Admin từ chối yêu cầu tăng ca
     */
    public function rejectOvertime(int $overtimeId, int $adminUserId, string $reason): void {
        $st = $this->pdo->prepare("SELECT * FROM overtime_requests WHERE id = ?");
        $st->execute([$overtimeId]);
        $ot = $st->fetch(PDO::FETCH_ASSOC);
        if (!$ot || $ot['status'] !== 'Pending') throw new RuntimeException('Chỉ được từ chối ca đang chờ duyệt.');

        $stUp = $this->pdo->prepare("UPDATE overtime_requests SET status = 'Rejected', approved_by = ?, approved_at = NOW(), rejection_reason = ? WHERE id = ?");
        $stUp->execute([$adminUserId, trim($reason), $overtimeId]);

        $stDel = $this->pdo->prepare("DELETE FROM appointment_slots WHERE overtime_id = ? AND status = 'Available'");
        $stDel->execute([$overtimeId]);

        $stDoc = $this->pdo->prepare("SELECT user_id FROM doctors WHERE id = ?");
        $stDoc->execute([$ot['doctor_id']]);
        $docUserId = (int)$stDoc->fetchColumn();

        send_notification($docUserId, 'Yêu cầu tăng ca bị từ chối', "Yêu cầu tăng ca ngày " . format_date($ot['work_date']) . " bị từ chối. Lý do: $reason");
        audit_log($adminUserId, 'REJECT_OVERTIME', 'OvertimeRequest', $overtimeId, 'Success', ['reason' => $reason]);
    }

    /**
     * Kiểm tra chồng lấn thời gian
     */
    private function checkScheduleConflict(int $doctorId, string $date, string $start, string $end): void {
        // Kiểm tra bảng doctor_schedules
        $st = $this->pdo->prepare("
            SELECT id FROM doctor_schedules 
            WHERE doctor_id = ? AND work_date = ? AND status IN ('Pending','Approved')
            AND NOT (end_time <= ? OR start_time >= ?)
            LIMIT 1
        ");
        $st->execute([$doctorId, $date, $start, $end]);
        if ($st->fetch()) {
            throw new RuntimeException("Khoảng thời gian $start - $end bị trùng hoặc chồng lấn với một ca làm việc đã đăng ký!");
        }

        // Kiểm tra bảng overtime_requests
        $st2 = $this->pdo->prepare("
            SELECT id FROM overtime_requests 
            WHERE doctor_id = ? AND work_date = ? AND status IN ('Pending','Approved')
            AND NOT (end_time <= ? OR start_time >= ?)
            LIMIT 1
        ");
        $st2->execute([$doctorId, $date, $start, $end]);
        if ($st2->fetch()) {
            throw new RuntimeException("Khoảng thời gian $start - $end bị trùng hoặc chồng lấn với một ca tăng ca đã đăng ký!");
        }
    }

    /**
     * Sinh các khung giờ khám (slots) cho lịch làm việc
     */
    private function generateSlotsForSchedule(int $scheduleId, int $doctorId, string $date, string $start, string $end, int $minutes = 30, int $maxPatients = 10): void {
        $cur = strtotime("$date $start");
        $finish = strtotime("$date $end");
        while ($maxPatients-- > 0 && $cur + $minutes * 60 <= $finish) {
            $slotStart = date('Y-m-d H:i:s', $cur);
            $slotEnd = date('Y-m-d H:i:s', $cur + $minutes * 60);

            // Kiểm tra slot đã tồn tại chưa để tránh lỗi duplicate key
            $stCheck = $this->pdo->prepare("SELECT id FROM appointment_slots WHERE doctor_id = ? AND start_at = ?");
            $stCheck->execute([$doctorId, $slotStart]);
            if (!$stCheck->fetch()) {
                $st = $this->pdo->prepare("INSERT INTO appointment_slots (doctor_id, schedule_id, start_at, end_at, status) VALUES (?, ?, ?, ?, 'Available')");
                $st->execute([$doctorId, $scheduleId, $slotStart, $slotEnd]);
            }
            $cur += $minutes * 60;
        }
    }

    /**
     * Sinh các khung giờ khám cho yêu cầu tăng ca
     */
    private function generateSlotsForOvertime(int $overtimeId, int $doctorId, string $date, string $start, string $end, int $minutes = 30, int $maxPatients = 10): void {
        $cur = strtotime("$date $start");
        $finish = strtotime("$date $end");
        while ($maxPatients-- > 0 && $cur + $minutes * 60 <= $finish) {
            $slotStart = date('Y-m-d H:i:s', $cur);
            $slotEnd = date('Y-m-d H:i:s', $cur + $minutes * 60);

            $stCheck = $this->pdo->prepare("SELECT id FROM appointment_slots WHERE doctor_id = ? AND start_at = ?");
            $stCheck->execute([$doctorId, $slotStart]);
            if (!$stCheck->fetch()) {
                $st = $this->pdo->prepare("INSERT INTO appointment_slots (doctor_id, overtime_id, start_at, end_at, status) VALUES (?, ?, ?, ?, 'Available')");
                $st->execute([$doctorId, $overtimeId, $slotStart, $slotEnd]);
            }
            $cur += $minutes * 60;
        }
    }
}
