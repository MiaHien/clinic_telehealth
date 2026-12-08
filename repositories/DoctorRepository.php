<?php
declare(strict_types=1);

final class DoctorRepository {
    public function __construct(private PDO $pdo) {}

    /**
     * Tìm danh sách bác sĩ đang hoạt động
     */
    public function search(string $q = '', int $specialtyId = 0): array {
        $sql = "
            SELECT d.id, u.full_name, d.bio, d.qualification, d.title, d.experience_years,
                   d.gender, d.tier, d.consultation_fee, d.work_email, s.name AS specialty, s.id AS specialty_id
            FROM doctors d 
            JOIN users u ON u.id = d.user_id
            JOIN specialties s ON s.id = d.specialty_id
            WHERE d.is_active = 1 AND u.status = 'active'
        ";
        $params = [];
        if ($q !== '') {
            $sql .= " AND (u.full_name LIKE ? OR s.name LIKE ? OR d.qualification LIKE ?)";
            $term = '%' . $q . '%';
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }
        if ($specialtyId > 0) {
            $sql .= " AND s.id = ?";
            $params[] = $specialtyId;
        }
        $sql .= " ORDER BY d.experience_years DESC, u.full_name ASC";
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy chi tiết 1 bác sĩ theo ID
     */
    public function find(int $doctorId): ?array {
        $st = $this->pdo->prepare("
            SELECT d.id, d.user_id, u.full_name, u.email, u.phone, d.bio, d.qualification,
                   d.title, d.experience_years, d.gender, d.tier, d.consultation_fee, d.work_email,
                   s.name AS specialty, s.id AS specialty_id
            FROM doctors d
            JOIN users u ON u.id = d.user_id
            JOIN specialties s ON s.id = d.specialty_id
            WHERE d.id = ? AND d.is_active = 1 AND u.status = 'active'
        ");
        $st->execute([$doctorId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Danh sách chuyên khoa đang kích hoạt
     */
    public function specialties(): array {
        return $this->pdo->query("SELECT id, name, description, icon FROM specialties WHERE is_active = 1 ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy các khung giờ KHẢ DỤNG của 1 bác sĩ vào ngày cụ thể
     * QUAN TRỌNG: Chỉ lấy slot thuộc Lịch làm việc ĐÃ DUYỆT (Approved) hoặc Ca tăng ca ĐÃ DUYỆT (Approved)
     */
    public function slots(int $doctorId, string $date): array {
        $sql = "
            SELECT s.id, s.start_at, s.end_at, s.status, s.overtime_id,
                   CASE 
                       WHEN s.overtime_id IS NOT NULL THEN 'Tăng ca ngoài giờ'
                       ELSE 'Giờ hành chính'
                   END AS slot_kind
            FROM appointment_slots s
            LEFT JOIN doctor_schedules sch ON sch.id = s.schedule_id
            LEFT JOIN overtime_requests ot ON ot.id = s.overtime_id
            WHERE s.doctor_id = ?
              AND DATE(s.start_at) = ?
              AND s.status = 'Available'
              AND s.start_at > NOW()
              AND (sch.status = 'Approved' OR ot.status = 'Approved')
            ORDER BY s.start_at ASC
        ";
        $st = $this->pdo->prepare($sql);
        $st->execute([$doctorId, $date]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Tìm kiếm khung giờ khám theo dạng BẢNG LỊCH KHÁM (cho bệnh nhân lọc và so sánh)
     */
    public function searchAvailableSlots(string $date, int $specialtyId = 0, string $q = ''): array {
        $sql = "
            SELECT s.id AS slot_id, s.start_at, s.end_at,
                   d.id AS doctor_id, d.title, d.tier, d.consultation_fee * CASE WHEN s.overtime_id IS NULL THEN 1 ELSE 1.25 END AS consultation_fee,
                   u.full_name AS doctor_name, sp.name AS specialty_name,
                   CASE 
                       WHEN s.overtime_id IS NOT NULL THEN 'Khám ngoài giờ'
                       ELSE 'Khám thường'
                   END AS slot_type
            FROM appointment_slots s
            JOIN doctors d ON d.id = s.doctor_id
            JOIN users u ON u.id = d.user_id
            JOIN specialties sp ON sp.id = d.specialty_id
            LEFT JOIN doctor_schedules sch ON sch.id = s.schedule_id
            LEFT JOIN overtime_requests ot ON ot.id = s.overtime_id
            WHERE DATE(s.start_at) = ?
              AND s.status = 'Available'
              AND s.start_at > NOW()
              AND (sch.status = 'Approved' OR ot.status = 'Approved')
              AND d.is_active = 1
              AND u.status = 'active'
        ";
        $params = [$date];

        if ($specialtyId > 0) {
            $sql .= " AND sp.id = ?";
            $params[] = $specialtyId;
        }

        if ($q !== '') {
            $sql .= " AND (u.full_name LIKE ? OR sp.name LIKE ?)";
            $term = '%' . $q . '%';
            $params[] = $term;
            $params[] = $term;
        }

        $sql .= " ORDER BY s.start_at ASC, u.full_name ASC";
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
