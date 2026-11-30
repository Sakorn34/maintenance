<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * แนบรูป/วิดีโออาการตอนเปิดใบซ่อม (includes/job_media_helpers.php) — ต้องล็อกอิน
 * POST a=image  token, row, photo, thumb, name   (รูปที่ย่อจากเบราว์เซอร์แล้ว)
 * POST a=vchunk token, row, uid, idx, total, size, name, chunk   (วิดีโอแบบส่งเป็นท่อน — ใช้ตัวนี้)
 * POST a=video  token, row, video                                 (ส่งทั้งไฟล์ ติดเพดาน php.ini)
 * POST a=del    token, id                        (เฉพาะไฟล์ที่ยังไม่ผูกใบงาน)
 * POST a=link / link_rows / link_revoke  token, rows (JSON [{row,label}]), renew   ลิงก์มือถือ (QR) → add_job_mobile
 * GET  a=list&token=                             (กู้ร่าง: ไฟล์ที่แนบไว้)
 * GET  v=<id>[&s=t]                              ดูไฟล์ (รูปที่ยังไม่ผูก / วิดีโอ)
 */

date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/includes/require_auth.php';
require_once __DIR__ . '/includes/mysql_odbc_compat.php';
require_once __DIR__ . '/includes/session_profile.php';
require_once __DIR__ . '/includes/job_media_helpers.php';

if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }

function mn_aja_json($connect, array $out)
{
    while (ob_get_level() > 0) { ob_end_clean(); }
    maintenance_db_odbc_close($connect);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

if (isset($_GET['v'])) {
    $r = mn_jm_row($connect, (int) $_GET['v']);
    maintenance_db_odbc_close($connect);
    if (!$r) { http_response_code(404); exit; }
    while (ob_get_level() > 0) { ob_end_clean(); }
    mn_jm_stream($r, isset($_GET['s']) && $_GET['s'] === 't');
}

$is_post = isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST';
$src = $is_post ? $_POST : $_GET;
$a = isset($src['a']) ? (string) $src['a'] : '';
$token = isset($src['token']) ? (string) $src['token'] : '';
if (!mn_jm_token_ok($token)) {
    // ไฟล์ใหญ่เกิน post_max_size: PHP ทิ้ง $_POST ทั้งหมด
    $big = $is_post && empty($_POST) && isset($_SERVER['CONTENT_LENGTH']) && (int) $_SERVER['CONTENT_LENGTH'] > 0;
    mn_aja_json($connect, array('ok' => false, 'error' => $big ? 'ไฟล์ใหญ่เกินที่ server รับได้' : 'ฟอร์มหมดอายุ รีเฟรชหน้าแล้วลองใหม่'));
}
$row = isset($src['row']) ? max(1, min(8, (int) $src['row'])) : 1;
$by = (string) maintenance_new_profile_login_name();

if ($a === 'list') {
    mn_aja_json($connect, array('ok' => true, 'items' => mn_jm_list_token($connect, $token)));
}
if (!$is_post) { mn_aja_json($connect, array('ok' => false, 'error' => 'ไม่รู้จักคำสั่ง')); }

mn_jm_cleanup($connect);
if ($a === 'image') {
    list($ok, $err, $item) = mn_jm_add_image($connect, $token, $row, isset($_FILES['photo']) ? $_FILES['photo'] : array(),
        isset($_FILES['thumb']) ? $_FILES['thumb'] : array(), isset($_POST['name']) ? (string) $_POST['name'] : '', $by);
    mn_aja_json($connect, $ok ? array('ok' => true, 'item' => $item) : array('ok' => false, 'error' => $err));
}
if ($a === 'vchunk') {
    list($ok, $err, $item) = mn_jm_video_chunk($connect, $token, $row, isset($_POST['uid']) ? (string) $_POST['uid'] : '', isset($_POST['idx']) ? (int) $_POST['idx'] : -1,
        isset($_POST['total']) ? (int) $_POST['total'] : 0, isset($_POST['size']) ? (int) $_POST['size'] : 0, isset($_POST['name']) ? (string) $_POST['name'] : '',
        isset($_FILES['chunk']) ? $_FILES['chunk'] : array(), $by);
    mn_aja_json($connect, $ok ? array('ok' => true, 'item' => $item) : array('ok' => false, 'error' => $err));
}
if ($a === 'video') {
    list($ok, $err, $item) = mn_jm_add_video($connect, $token, $row, isset($_FILES['video']) ? $_FILES['video'] : array(), $by);
    mn_aja_json($connect, $ok ? array('ok' => true, 'item' => $item) : array('ok' => false, 'error' => $err));
}
// ลิงก์มือถือ (QR) — includes/job_media_helpers.php mn_jml_*
if ($a === 'link') {
    list($lk, $err) = mn_jml_create($connect, $token, isset($_POST['rows']) ? (string) $_POST['rows'] : '', $by, !empty($_POST['renew']));
    mn_aja_json($connect, $lk ? array('ok' => true, 'link' => mn_jml_out($lk)) : array('ok' => false, 'error' => $err));
}
if ($a === 'link_rows') {
    mn_jml_set_rows($connect, $token, mn_jml_clean_rows(isset($_POST['rows']) ? (string) $_POST['rows'] : ''));
    mn_aja_json($connect, array('ok' => true));
}
if ($a === 'link_revoke') {
    mn_jml_revoke($connect, $token);
    mn_aja_json($connect, array('ok' => true));
}
if ($a === 'row') {
    // ย้ายไฟล์ไปเครื่องลำดับอื่น (ยังไม่ผูกใบงาน)
    $r = mn_jm_row($connect, isset($_POST['id']) ? (int) $_POST['id'] : 0);
    if (!$r || (int) $r['cm_trp_id'] !== 0 || !hash_equals((string) $r['cm_token'], $token)) { mn_aja_json($connect, array('ok' => false, 'error' => 'ไม่พบไฟล์')); }
    $st = mysqli_prepare($connect, 'UPDATE cl_job_media SET cm_row = ? WHERE cm_id = ? AND cm_trp_id = 0');
    $cid = (int) $r['cm_id'];
    mysqli_stmt_bind_param($st, 'ii', $row, $cid);
    $ok = mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    mn_aja_json($connect, array('ok' => (bool) $ok));
}
if ($a === 'del') {
    $ok = mn_jm_remove($connect, isset($_POST['id']) ? (int) $_POST['id'] : 0, $token);
    mn_aja_json($connect, $ok ? array('ok' => true) : array('ok' => false, 'error' => 'ลบไม่ได้ (บันทึกเข้าใบงานแล้ว หรือไม่พบไฟล์)'));
}
mn_aja_json($connect, array('ok' => false, 'error' => 'ไม่รู้จักคำสั่ง'));
