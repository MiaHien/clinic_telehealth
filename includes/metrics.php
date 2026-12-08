<?php
function report_period(): array {
    $from=$_GET['from']??date('Y-m-01'); $to=$_GET['to']??date('Y-m-t');
    foreach ([$from,$to] as $v) { if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v) || date('Y-m-d',strtotime($v))!==$v) { http_response_code(400); exit('Ngày không hợp lệ.'); } }
    if ($from>$to) {http_response_code(400); exit('Khoảng thời gian không hợp lệ.');}
    return [$from,$to];
}
function metrics(string $from,string $to,?int $doctor=null,?int $specialty=null): array {
    $sql="SELECT COUNT(*) total, COALESCE(SUM(a.status='Completed'),0) completed, COALESCE(SUM(a.status='Pending'),0) pending, COALESCE(SUM(a.status='Confirmed'),0) confirmed, COALESCE(SUM(a.status IN ('Cancelled','Rejected')),0) cancelled, COALESCE(SUM(a.status='NoShow'),0) noshow, COALESCE(SUM(a.appointment_type='Online'),0) online_count, COALESCE(SUM(a.appointment_type='Direct'),0) direct_count, COALESCE(SUM(CASE WHEN a.status='Confirmed' THEN a.price ELSE 0 END),0) expected, COALESCE(SUM(CASE WHEN a.status='Completed' THEN a.price ELSE 0 END),0) completed_value, COALESCE(SUM(CASE WHEN a.status='Completed' THEN COALESCE(p.amount,0) ELSE 0 END),0) collected, COALESCE(SUM(a.status IN ('Confirmed','Completed','NoShow') AND s.end_at<=NOW()),0) due_count, COALESCE(SUM(a.status='Completed' AND s.end_at<=NOW()),0) due_completed FROM appointments a JOIN appointment_slots s ON s.id=a.slot_id JOIN doctors d ON d.id=a.doctor_id LEFT JOIN demo_payments p ON p.appointment_id=a.id WHERE s.start_at>=? AND s.start_at<DATE_ADD(?,INTERVAL 1 DAY)";
    $args=[$from,$to]; if($doctor){$sql.=' AND a.doctor_id=?';$args[]=$doctor;} if($specialty){$sql.=' AND d.specialty_id=?';$args[]=$specialty;}
    $st=db()->prepare($sql);$st->execute($args);return $st->fetch();
}
function metrics_cards(array $items): void { echo '<div class="stats-grid">';foreach($items as $label=>$val){echo '<div class="stat-card"><div class="stat-info"><span class="stat-label">'.e($label).'</span><span class="stat-value">'.e((string)$val).'</span></div></div>';}echo '</div>'; }
