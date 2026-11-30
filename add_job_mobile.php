<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * หน้ามือถือแนบรูป/วิดีโออาการตอนเปิดใบซ่อม — เปิดจาก QR ในหน้าเปิดใบซ่อม (ไม่ต้องล็อกอิน ใช้ token ใน URL หมดอายุตาม qr_hours)
 * แบบเดียวกับ photo_upload ของหน้าประเมิน แต่ไฟล์เข้า "รอผูก" ของฟอร์ม (cl_job_media) จนกว่าจะกดบันทึกใบซ่อมบนคอม
 * GET  ?t=                       หน้า HTML
 * GET  ?t=&action=state          รายการเครื่อง + ไฟล์ที่แนบแล้ว
 * POST t, action=image|vchunk|del (row, photo/thumb | uid/idx/total/size/name/chunk | id)
 */

date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/includes/mysql_odbc_compat.php';
require_once __DIR__ . '/includes/job_media_helpers.php';

header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');

$is_post = isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST';
$tok = $is_post ? (isset($_POST['t']) ? (string) $_POST['t'] : '') : (isset($_GET['t']) ? (string) $_GET['t'] : '');
list($link, $link_err) = mn_jml_get($connect, $tok);
$attach = $link ? (string) $link['cml_attach'] : '';
$by = $link ? trim((string) $link['cml_by']) . ' (มือถือ)' : '';

function mn_ajm_json($connect, array $out)
{
    while (ob_get_level() > 0) { ob_end_clean(); }
    maintenance_db_odbc_close($connect);
    header('Content-type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

// รูปย่อที่แนบแล้ว (เฉพาะของฟอร์มนี้)
if (!$is_post && isset($_GET['v'])) {
    $r = $link ? mn_jm_row($connect, (int) $_GET['v']) : null;
    maintenance_db_odbc_close($connect);
    if (!$r || (string) $r['cm_token'] !== $attach || (int) $r['cm_trp_id'] !== 0) { http_response_code(404); exit; }
    while (ob_get_level() > 0) { ob_end_clean(); }
    mn_jm_stream($r, true);
}

$action = $is_post ? (isset($_POST['action']) ? (string) $_POST['action'] : '') : (isset($_GET['action']) ? (string) $_GET['action'] : '');
if ($action !== '') {
    if (!$link) { mn_ajm_json($connect, array('ok' => false, 'expired' => true, 'error' => $link_err)); }
    $row = isset($_REQUEST['row']) ? max(1, min(8, (int) $_REQUEST['row'])) : 1;
    if ($action === 'state') {
        $items = array();
        foreach (mn_jm_list_token($connect, $attach) as $it) {
            $items[] = array('id' => $it['id'], 'row' => $it['row'], 'kind' => $it['kind'], 'name' => $it['name'], 'size' => $it['size']);
        }
        mn_ajm_json($connect, array('ok' => true, 'rows' => json_decode((string) $link['cml_rows'], true), 'items' => $items,
            'expiresText' => date('H:i', strtotime((string) $link['cml_expires']))));
    }
    if (!$is_post) { mn_ajm_json($connect, array('ok' => false, 'error' => 'ไม่รู้จักคำสั่ง')); }
    mn_jm_cleanup($connect);
    if ($action === 'image') {
        list($ok, $err, $item) = mn_jm_add_image($connect, $attach, $row, isset($_FILES['photo']) ? $_FILES['photo'] : array(),
            isset($_FILES['thumb']) ? $_FILES['thumb'] : array(), isset($_POST['name']) ? (string) $_POST['name'] : '', $by);
        mn_ajm_json($connect, $ok ? array('ok' => true, 'id' => $item['id']) : array('ok' => false, 'error' => $err));
    }
    if ($action === 'vchunk') {
        list($ok, $err, $item) = mn_jm_video_chunk($connect, $attach, $row, isset($_POST['uid']) ? (string) $_POST['uid'] : '', isset($_POST['idx']) ? (int) $_POST['idx'] : -1,
            isset($_POST['total']) ? (int) $_POST['total'] : 0, isset($_POST['size']) ? (int) $_POST['size'] : 0, isset($_POST['name']) ? (string) $_POST['name'] : '',
            isset($_FILES['chunk']) ? $_FILES['chunk'] : array(), $by);
        mn_ajm_json($connect, $ok ? array('ok' => true, 'id' => $item ? $item['id'] : 0) : array('ok' => false, 'error' => $err));
    }
    if ($action === 'del') {
        $ok = mn_jm_remove($connect, isset($_POST['id']) ? (int) $_POST['id'] : 0, $attach);
        mn_ajm_json($connect, $ok ? array('ok' => true) : array('ok' => false, 'error' => 'ลบไม่ได้'));
    }
    mn_ajm_json($connect, array('ok' => false, 'error' => 'ไม่รู้จักคำสั่ง'));
}

// ---------- หน้า HTML ----------
$lim = mn_jm_limits();
maintenance_db_odbc_close($connect);
header('Content-type: text/html; charset=utf-8');
header('Cache-Control: no-store');
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$boot = $link ? array('t' => $tok, 'row' => isset($_GET['row']) ? max(1, min(8, (int) $_GET['row'])) : 1, 'videoMb' => (int) $lim['video_mb'], 'chunk' => (int) $lim['chunk']) : null;
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
<meta name="referrer" content="no-referrer" />
<meta name="robots" content="noindex, nofollow" />
<meta name="theme-color" content="#0369a1" />
<?php require_once __DIR__ . '/includes/mn_favicon.php'; ?>
<link rel="stylesheet" href="css/mn-theme.css" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.6.3/css/font-awesome.min.css" />
<link rel="stylesheet" href="css/mn-page-photo-upload.css?v=<?php echo filemtime(__DIR__ . '/css/mn-page-photo-upload.css'); ?>" />
<link rel="stylesheet" href="css/mn-page-addjob-mobile.css?v=<?php echo filemtime(__DIR__ . '/css/mn-page-addjob-mobile.css'); ?>" />
<title>แนบรูป/วิดีโออาการ</title>
</head>
<body class="mn-addjob-page mn-photo-upload-page mn-ajmb-page">
<?php if (!$link) { ?>
  <main class="mn-pu mn-pu--msg">
    <div class="mn-pu-msg">
      <i class="fa fa-chain-broken" aria-hidden="true"></i>
      <h1><?php echo $h($link_err); ?></h1>
      <p>เปิดหน้าเปิดใบซ่อมบนคอม แล้วกดปุ่ม "มือถือ" เพื่อสร้าง QR ใหม่</p>
    </div>
  </main>
<?php } else { ?>
  <main class="mn-pu" id="mn_ajmb">
    <header class="mn-pu-top">
      <div class="mn-pu-top__job">
        <strong>แนบรูป/วิดีโออาการ</strong>
        <span>ใบซ่อมที่กำลังเปิดบนคอม (ยังไม่บันทึก)</span>
      </div>
      <span class="mn-pu-top__exp" id="mn_ajmb_exp"></span>
    </header>
    <div class="mn-ajmb-rows" id="mn_ajmb_rows"></div>
    <div class="mn-ajmb-btns">
      <button type="button" class="mn-ajmb-btn is-main" data-pick="cam"><i class="fa fa-camera" aria-hidden="true"></i> ถ่ายรูป</button>
      <button type="button" class="mn-ajmb-btn" data-pick="lib"><i class="fa fa-picture-o" aria-hidden="true"></i> เลือกรูป</button>
      <button type="button" class="mn-ajmb-btn" data-pick="vcam"><i class="fa fa-video-camera" aria-hidden="true"></i> ถ่ายวิดีโอ</button>
      <button type="button" class="mn-ajmb-btn" data-pick="vlib"><i class="fa fa-film" aria-hidden="true"></i> เลือกวิดีโอ</button>
    </div>
    <p class="mn-ajmb-note">วิดีโอไม่เกิน <?php echo (int) $lim['video_mb']; ?> MB ต่อไฟล์ ไฟล์จะขึ้นที่หน้าคอมทันที</p>
    <div class="mn-ajmb-list" id="mn_ajmb_list"></div>
    <div class="mn-pu-toast" id="mn_pu_toast" role="status" aria-live="polite"></div>
  </main>
  <input type="file" id="mn_ajmb_cam" accept="image/*" capture="environment" hidden />
  <input type="file" id="mn_ajmb_lib" accept="image/*" multiple hidden />
  <input type="file" id="mn_ajmb_vcam" accept="video/*" capture="environment" hidden />
  <input type="file" id="mn_ajmb_vlib" accept="video/*" multiple hidden />
<script type="text/javascript">
window.mnAjmb = <?php echo json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
</script>
<script type="text/javascript" src="js/add_job_mobile-page.js?v=<?php echo filemtime(__DIR__ . '/js/add_job_mobile-page.js'); ?>"></script>
<?php } ?>
</body>
</html>
