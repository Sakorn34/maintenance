<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * ประกันงานซ่อม (JSON) — ใช้กับหน้าต่างบันทึกประกันใน status_logistic / detail_job (js/mn-repair-warranty.js)
 * - GET  ?trp_id=            ข้อมูลใบงาน + รายการซ่อม + ประกันที่บันทึกไว้ + ระยะเวลาให้เลือก
 * - POST trp_id, months (0 = ไม่ให้ประกัน), start, parts[] , none_reason, change_reason
 *
 * Flow: require_auth → bootstrap → GET/POST → JSON
 */

date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/includes/require_auth.php';
require_once __DIR__ . '/includes/bootstrap_maintenance_legacy.php';
require_once __DIR__ . '/includes/maintenance_flow_sql_helpers.php';
require_once __DIR__ . '/includes/job_stamp_helpers.php';
require_once __DIR__ . '/includes/activity_log_helpers.php';
require_once __DIR__ . '/includes/repair_warranty_helpers.php';

if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }

function mn_rw_json($connect, array $out)
{
    while (ob_get_level() > 0) { ob_end_clean(); }
    maintenance_db_odbc_close($connect);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

$is_post = isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST';
$trp_id = (int) ($is_post ? (isset($_POST['trp_id']) ? $_POST['trp_id'] : 0) : (isset($_GET['trp_id']) ? $_GET['trp_id'] : 0));
$job = $trp_id > 0 ? mn_rw_job($connect, $trp_id) : null;
if (!$job) { mn_rw_json($connect, array('ok' => false, 'error' => 'ไม่พบใบงาน')); }

if ($is_post) {
    $parts = isset($_POST['parts']) && is_array($_POST['parts']) ? $_POST['parts'] : array();
    $r = mn_rw_save($connect, $trp_id, array(
        'months' => isset($_POST['months']) ? $_POST['months'] : -1,
        'start' => isset($_POST['start']) ? $_POST['start'] : '',
        'parts' => $parts,
        'none_reason' => isset($_POST['none_reason']) ? $_POST['none_reason'] : '',
        'change_reason' => isset($_POST['change_reason']) ? $_POST['change_reason'] : '',
    ), mn_job_stamp_who($connect));
    unset($r['row']);
    mn_rw_json($connect, $r);
}

list($choices, $def) = mn_rw_choices($connect);
$cur = mn_rw_current($connect, $trp_id);
$send = substr($job['send_date'], 0, 10);
mn_rw_json($connect, array(
    'ok' => true,
    'job' => array('trp_id' => $job['trp_id'], 'mtn' => $job['mtn'], 'sn' => $job['sn'], 'product' => $job['product'], 'customer' => $job['customer'],
        'required' => mn_rw_required($job['firmma']), 'firmma' => $job['firmma'], 'items' => $job['items']),
    'choices' => array_map(function ($m) { return array('m' => $m, 'label' => mn_rw_months_label($m)); }, $choices),
    'default' => $def,
    'start' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $send) ? $send : date('Y-m-d'),
    'current' => $cur ? array('months' => $cur['rw_months'], 'start' => $cur['rw_start'], 'parts' => $cur['parts'], 'none_reason' => $cur['rw_none_reason'],
        'by' => $cur['rw_by'], 'at' => $cur['rw_at'], 'summary' => mn_rw_summary($cur)) : null,
));
