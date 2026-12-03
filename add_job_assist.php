<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * AJAX JSON ตัวช่วยกรอกหน้าเปิดใบซ่อม (อ่านอย่างเดียว)
 * GET ?a=sn&sn=                      → รุ่น ลูกค้า ประวัติซ่อม งานค้าง ประกัน
 * GET ?a=company&enduser=&security=  → ผู้ติดต่อเดิม ที่อยู่ส่งสำรองเดิม งานที่เพิ่มเครื่องได้ สำรองที่ค้างอยู่
 * GET ?a=blacklist&enduser=&security= → Blacklist ลูกค้า (เบา — ใช้ตอนพิมพ์ชื่อบริษัท)
 * GET ?a=product&product=            → อาการที่พบบ่อย เครื่องสำรองที่แนะนำ
 *
 * Flow: require_auth → bootstrap DB → includes/add_job_assist_helpers.php → JSON
 */

date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/includes/require_auth.php';
require_once __DIR__ . '/includes/mysql_odbc_compat.php';
require_once __DIR__ . '/includes/add_job_assist_helpers.php';

if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }

$g = function ($k, $max) { return isset($_GET[$k]) ? mb_substr(trim((string) $_GET[$k]), 0, $max, 'UTF-8') : ''; };
$a = $g('a', 10);
$data = array('ok' => true);
if ($a === 'sn') {
    $data['info'] = mn_aj_sn_info($connect, $g('sn', 60));
} elseif ($a === 'company') {
    $data['info'] = mn_aj_company_info($connect, $g('enduser', 200), $g('security', 200));
} elseif ($a === 'blacklist') {
    require_once __DIR__ . '/includes/customer_blacklist_helpers.php';
    $bl = mn_customer_blacklist_lookup_typing($connect, $g('enduser', 200), $g('security', 200));
    $data['blacklist'] = $bl ? $bl : null;
} elseif ($a === 'product') {
    $data['info'] = mn_aj_product_info($connect, $g('product', 100));
} else {
    $data = array('ok' => false, 'error' => 'ไม่รู้จักคำสั่ง');
}
maintenance_db_odbc_close($connect);
while (ob_get_level() > 0) { ob_end_clean(); }
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode($data, JSON_UNESCAPED_UNICODE);
