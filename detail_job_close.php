<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * Endpoint POST (JSON) ปิดใบงานทันทีจากหน้า detail_job — เฉพาะผู้มีบทบาท Admin/Manager ในโปรไฟล์พนักงาน
 *
 * Flow: require_auth → bootstrap → POST ts_id, trp_id, reason → maintenance_detail_job_force_close_repair() → JSON
 */

date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/includes/require_auth.php';
require_once __DIR__ . '/includes/bootstrap_maintenance_legacy.php';
require_once __DIR__ . '/includes/maintenance_flow_sql_helpers.php';
require_once __DIR__ . '/includes/detail_job_edit_helpers.php';
require_once __DIR__ . '/includes/activity_log_helpers.php';
require_once __DIR__ . '/includes/bootstrap_logistic_recorder.php';

header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(array('ok' => false, 'error' => 'ต้องใช้เมธอด POST'), JSON_UNESCAPED_UNICODE);
    exit;
}

$ts_id = isset($_POST['ts_id']) ? (int) $_POST['ts_id'] : 0;
$trp_id = isset($_POST['trp_id']) ? (int) $_POST['trp_id'] : 0;
$reason = isset($_POST['reason']) ? (string) $_POST['reason'] : '';
$by = isset($mn_logistic_recorder_value) ? (string) $mn_logistic_recorder_value : '';

$result = maintenance_detail_job_force_close_repair($connect, $ts_id, $trp_id, $reason, $by);
maintenance_db_odbc_close($connect);
echo json_encode($result, JSON_UNESCAPED_UNICODE);