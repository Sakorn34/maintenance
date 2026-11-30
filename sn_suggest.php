<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * AJAX JSON — แนะนำ S/N ตามคำที่พิมพ์ (ประวัติซ่อม / คลังสำรอง)
 * GET ?q=&product=&limit=   (ต้องล็อกอิน) — ใช้ใน `update_wait_hardware` ผ่าน `js/update_wait_hw-sn-suggest.js`
 *
 * Flow:
 * require_auth → bootstrap → maintenance_wait_hardware_sn_suggest → JSON
 */

date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/includes/require_auth.php';
require_once __DIR__ . '/includes/bootstrap_maintenance_legacy.php';
require_once __DIR__ . '/includes/status_wait_hardware_helpers.php';

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$q = isset($_GET['q']) ? mb_substr(trim((string) $_GET['q']), 0, 40, 'UTF-8') : '';
$product = isset($_GET['product']) ? mb_substr(trim((string) $_GET['product']), 0, 100, 'UTF-8') : '';
$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 12;
$items = maintenance_wait_hardware_sn_suggest($connect, $q, $product, $limit);
maintenance_db_odbc_close($connect);
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(array('ok' => true, 'items' => $items), JSON_UNESCAPED_UNICODE);