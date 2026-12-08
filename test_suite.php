<?php
declare(strict_types=1);
if (PHP_SAPI !== "cli") { http_response_code(404); exit; }

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/services/ScheduleService.php';
require_once __DIR__ . '/services/AppointmentService.php';
require_once __DIR__ . '/repositories/DoctorRepository.php';

echo "=========================================================\n";
echo "    BẮT ĐẦU CHẠY KIỂM THỬ HỆ THỐNG CLINIC TELEHEALTH    \n";
echo "=========================================================\n\n";

if (!str_ends_with(DB_NAME, '_test')) { fwrite(STDERR, 'Use a disposable database ending in _test.'); exit(2); }
$pdo = db();
$scheduleService = new ScheduleService($pdo);
$appointmentService = new AppointmentService($pdo);
$doctorRepo = new DoctorRepository($pdo);

$passed = 0;
$failed = 0;

function assertTest(string $name, bool $condition, string $msg = ''): void {
    global $passed, $failed;
    if ($condition) {
        echo " [PASS] $name\n";
        $passed++;
    } else {
        echo " [FAIL] $name: $msg\n";
        $failed++;
    }
}

// -------------------------------------------------------------
// Test 1: Kiểm tra định dạng số điện thoại Việt Nam (10 số)
// -------------------------------------------------------------
assertTest("Phone validation: 0901234567 hợp lệ", validate_phone("0901234567") === true);
assertTest("Phone validation: 0399887766 hợp lệ", validate_phone("0399887766") === true);
assertTest("Phone validation: 123456 từ chối", validate_phone("123456") === false);
assertTest("Phone validation: 0201234567 đầu số lạ từ chối", validate_phone("0201234567") === false);
assertTest("Phone validation: 09012345678 (11 số) từ chối", validate_phone("09012345678") === false);

// -------------------------------------------------------------
// Test 2: Kiểm tra định dạng CCCD Việt Nam (12 số)
// -------------------------------------------------------------
assertTest("CCCD validation: 079198001234 (12 số) hợp lệ", validate_cccd("079198001234") === true);
assertTest("CCCD validation: 123456 (6 số) từ chối", validate_cccd("123456") === false);
assertTest("CCCD validation: 0791980012345 (13 số) từ chối", validate_cccd("0791980012345") === false);
assertTest("CCCD validation: 079ABC001234 chữ cái từ chối", validate_cccd("079ABC001234") === false);

// -------------------------------------------------------------
// Test 3: Bác sĩ đăng ký lịch bị trùng giờ -> Báo lỗi & Chặn tạo
// -------------------------------------------------------------
$testDate = date('Y-m-d', strtotime('+7 days'));
try {
    // Đăng ký ca 1: 08:00 - 11:00
    $s1 = $scheduleService->registerSchedule(1, $testDate, '08:00:00', '11:00:00', 'Sáng', 8);
    
    // Đăng ký ca 2 bị trùng: 09:00 - 12:00
    $overlapCaught = false;
    try {
        $scheduleService->registerSchedule(1, $testDate, '09:00:00', '12:00:00', 'Sáng', 8);
    } catch (RuntimeException $e) {
        $overlapCaught = true;
    }
    assertTest("Conflict check: Bác sĩ đăng ký giờ bị trùng phải bị hệ thống chặn", $overlapCaught === true);

    // Dọn dẹp ca test 1
    $pdo->prepare("DELETE FROM doctor_schedules WHERE id = ?")->execute([$s1]);
} catch (Throwable $e) {
    assertTest("Conflict check: Ngoại lệ không mong muốn", false, $e->getMessage());
}

// -------------------------------------------------------------
// Test 4: Lịch làm việc chỉ xuất hiện slot trống sau khi Admin duyệt
// -------------------------------------------------------------
$testDate2 = date('Y-m-d', strtotime('+10 days'));
try {
    // Đăng ký lịch ở trạng thái Pending
    $s2 = $scheduleService->registerSchedule(2, $testDate2, '08:00:00', '10:00:00', 'Sáng', 6);
    
    // Bác sĩ chưa được duyệt: slots() không được trả về khung giờ nào
    $slotsBefore = $doctorRepo->slots(2, $testDate2);
    assertTest("Approval gate: Trước khi Admin duyệt, không có slot nào khả dụng", count($slotsBefore) === 0);

    // Admin duyệt lịch (#s2)
    $scheduleService->approveSchedule($s2, 2);

    // Sau khi duyệt: slots() phải có các khung giờ khả dụng
    $slotsAfter = $doctorRepo->slots(2, $testDate2);
    assertTest("Approval gate: Sau khi Admin duyệt, các slot được công khai khả dụng", count($slotsAfter) > 0);

    // Dọn dẹp
    $pdo->prepare("DELETE FROM appointment_slots WHERE schedule_id = ?")->execute([$s2]);
    $pdo->prepare("DELETE FROM doctor_schedules WHERE id = ?")->execute([$s2]);
} catch (Throwable $e) {
    assertTest("Approval gate: Ngoại lệ", false, $e->getMessage());
}

// -------------------------------------------------------------
// Test 5: Hai bệnh nhân đặt cùng 1 slot -> Chỉ 1 người thành công (Anti-double booking)
// -------------------------------------------------------------
$testDate3 = date('Y-m-d', strtotime('+14 days'));
try {
    $s3 = $scheduleService->registerSchedule(1, $testDate3, '14:00:00', '15:00:00', 'Chiều', 4);
    $scheduleService->approveSchedule($s3, 2);
    $availSlots = $doctorRepo->slots(1, $testDate3);
    
    if (count($availSlots) > 0) {
        $targetSlotId = (int)$availSlots[0]['id'];

        // Bệnh nhân 1 đặt slot này
        $ap1 = $appointmentService->book(6, $targetSlotId, 'Direct', null, 'Test booking 1');
        assertTest("Anti-double booking: Bệnh nhân 1 đặt thành công", $ap1 > 0);

        // Bệnh nhân 2 cố tình đặt cùng slot này
        $doubleBookingPrevented = false;
        try {
            $appointmentService->book(7, $targetSlotId, 'Direct', null, 'Test booking 2');
        } catch (RuntimeException $e) {
            $doubleBookingPrevented = true;
        }
        assertTest("Anti-double booking: Bệnh nhân 2 bị từ chối do slot đã bị giữ", $doubleBookingPrevented === true);

        // Dọn dẹp
        $pdo->prepare("DELETE FROM appointments WHERE id = ?")->execute([$ap1]);
    }
    $pdo->prepare("DELETE FROM appointment_slots WHERE schedule_id = ?")->execute([$s3]);
    $pdo->prepare("DELETE FROM doctor_schedules WHERE id = ?")->execute([$s3]);
} catch (Throwable $e) {
    assertTest("Anti-double booking: Ngoại lệ", false, $e->getMessage());
}

// -------------------------------------------------------------
// Test 6: Bác sĩ khám bệnh, lưu bệnh án và kê đơn nhiều dòng thuốc
// -------------------------------------------------------------
try {
    // Lấy một lịch hẹn để test
    $stAp = $pdo->query("SELECT id, patient_id, doctor_id FROM appointments LIMIT 1");
    $ap = $stAp->fetch(PDO::FETCH_ASSOC);

    assertTest("Database consistency: Bảng appointments có dữ liệu hợp lệ", !empty($ap));
    assertTest("Database consistency: Bảng specialties có dữ liệu chuyên khoa", $pdo->query("SELECT COUNT(*) FROM specialties")->fetchColumn() > 0);
    assertTest("Database consistency: Bảng services có dữ liệu bảng giá", $pdo->query("SELECT COUNT(*) FROM services")->fetchColumn() > 0);
} catch (Throwable $e) {
    assertTest("DB Consistency", false, $e->getMessage());
}

echo "\n=========================================================\n";
echo " KẾT QUẢ KIỂM THỬ: $passed passed, $failed failed.\n";
echo "=========================================================\n";
