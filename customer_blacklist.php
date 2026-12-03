<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * ทะเบียน Blacklist ลูกค้าตามชื่อบริษัท (ตั้งค่าระบบหลังบ้าน) — เพิ่ม แก้ไข ลบ
 * แสดงเตือนสีแดงใน add_job เมื่อชื่อ End user / รปภ. ตรงทะเบียน
 *
 * Flow:
 * require_auth → settings gate → POST บันทึก/ลบ → GET รายการ + ฟอร์ม ?edit=
 */

date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/includes/require_auth.php';
header('Content-type: text/html; charset=utf-8');
require_once __DIR__ . '/includes/bootstrap_maintenance_legacy.php';
require_once __DIR__ . '/includes/bootstrap_logistic_recorder.php';
require_once __DIR__ . '/includes/settings_lock_helpers.php';
mn_settings_gate($connect, 'page');
require_once __DIR__ . '/includes/activity_log_helpers.php';
require_once __DIR__ . '/includes/customer_blacklist_helpers.php';

$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$by = (string) $mn_logistic_recorder_value;

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cb_delete_id'])) {
    $del_id = (int) $_POST['cb_delete_id'];
    $res = mn_customer_blacklist_delete($connect, $del_id);
    if (!empty($res['ok']) && function_exists('maintenance_activity_log_write')) {
        maintenance_activity_log_write($connect, 'customer_blacklist_delete', array('cb_id' => $del_id));
    }
    maintenance_db_odbc_close($connect);
    $err = isset($res['error']) ? (string) $res['error'] : '';
    header('Location: customer_blacklist?' . (!empty($res['ok']) ? 'deleted=1' : 'err=' . rawurlencode($err)));
    exit;
}

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cb_company'])) {
    $cb_id = isset($_POST['cb_id']) ? (int) $_POST['cb_id'] : 0;
    $active = !empty($_POST['cb_active']);
    $res = mn_customer_blacklist_save($connect, $cb_id, $_POST['cb_company'], $_POST['cb_reason'], $active, $by);
    if (!empty($res['ok']) && function_exists('maintenance_activity_log_write')) {
        maintenance_activity_log_write($connect, 'customer_blacklist_save', array(
            'cb_id' => isset($res['id']) ? (int) $res['id'] : $cb_id,
            'company' => mn_customer_blacklist_txt($_POST['cb_company'], 200),
        ));
    }
    maintenance_db_odbc_close($connect);
    $err = isset($res['error']) ? (string) $res['error'] : '';
    header('Location: customer_blacklist?' . (!empty($res['ok']) ? 'saved=1' : 'edit=' . $cb_id . '&err=' . rawurlencode($err)));
    exit;
}

$edit_id = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$edit = $edit_id > 0 ? mn_customer_blacklist_get($connect, $edit_id) : null;
$rows = mn_customer_blacklist_list($connect);
maintenance_db_odbc_close($connect);

$flash_err = isset($_GET['err']) ? (string) $_GET['err'] : '';
$page = 'settings';
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<?php require_once __DIR__ . '/includes/mn_favicon.php'; ?>
<link rel="stylesheet" href="css/mn-theme.css" />
<link rel="stylesheet" href="css/mn-layout.css" />
<link rel="stylesheet" href="css/mn-nav.css?v=<?php echo filemtime(__DIR__ . '/css/mn-nav.css'); ?>" />
<link type="text/css" rel="stylesheet" href="css/site-legacy.css" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.6.3/css/font-awesome.min.css" />
<link rel="stylesheet" href="css/mn-page-addjob.css" />
<link rel="stylesheet" href="css/mn-page-settings.css?v=<?php echo filemtime(__DIR__ . '/css/mn-page-settings.css'); ?>" />
<link rel="stylesheet" href="css/mn-page-customer-blacklist.css?v=<?php echo filemtime(__DIR__ . '/css/mn-page-customer-blacklist.css'); ?>" />
<?php
$mnModalAssetPrefix = '';
require_once __DIR__ . '/includes/mn_modal_assets.php';
?>
<title>Blacklist ลูกค้า | ตั้งค่าระบบ</title>
</head>
<body class="mn-addjob-page mn-settings-page mn-cbl-page">
  <div class="header">
    <?php require_once __DIR__ . '/includes/title-h.php'; ?>
    <div class="progress-container"><div class="progress-bar" id="myBar"></div></div>
  </div>
  <div class="content mn-workspace">
    <div class="mn-set">
      <header class="mn-set__head">
        <a class="mn-set__back" href="settings"><i class="fa fa-angle-left" aria-hidden="true"></i> ตั้งค่าระบบ</a>
        <h1><i class="fa fa-ban" aria-hidden="true"></i> Blacklist ลูกค้า</h1>
        <p>จับคู่ตาม<strong>ชื่อบริษัท</strong>ในช่อง End user / รปภ. บนหน้าเปิดใบซ่อม (ต้องตรงกับชื่อในทะเบียน — ไม่สนตัวพิมพ์ใหญ่เล็ก)</p>
      </header>

      <?php if (isset($_GET['saved'])) { ?>
      <div class="mn-set__alert is-ok" role="status"><i class="fa fa-check-circle" aria-hidden="true"></i> บันทึกแล้ว</div>
      <?php } elseif (isset($_GET['deleted'])) { ?>
      <div class="mn-set__alert is-ok" role="status"><i class="fa fa-check-circle" aria-hidden="true"></i> ลบรายการแล้ว</div>
      <?php } elseif ($flash_err !== '') { ?>
      <div class="mn-set__alert is-bad" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i> <?php echo $h($flash_err); ?></div>
      <?php } ?>

      <section class="mn-set__card">
        <h2><i class="fa fa-<?php echo $edit ? 'edit' : 'plus'; ?>" aria-hidden="true"></i> <?php echo $edit ? 'แก้ไขรายการ' : 'เพิ่มรายการ'; ?></h2>
        <form method="post" action="customer_blacklist" class="mn-cbl-form" autocomplete="off">
          <?php if ($edit) { ?><input type="hidden" name="cb_id" value="<?php echo (int) $edit['id']; ?>" /><?php } ?>
          <div class="mn-cbl-form__grid">
            <label class="mn-cbl-form__f">
              <span>ชื่อบริษัท *</span>
              <input type="text" name="cb_company" id="cb_company" maxlength="200" required="required"
                placeholder="ตามที่กรอกในหน้าเปิดใบซ่อม"
                value="<?php echo $edit ? $h($edit['company']) : ''; ?>" />
            </label>
            <label class="mn-cbl-form__f mn-cbl-form__f--wide">
              <span>เหตุผล Blacklist *</span>
              <textarea name="cb_reason" id="cb_reason" rows="3" maxlength="500" required="required" placeholder="แจ้งเตือนนี้จะโชว์บนหน้าเปิดใบซ่อม"><?php echo $edit ? $h($edit['reason']) : ''; ?></textarea>
            </label>
            <label class="mn-cbl-form__check">
              <input type="checkbox" name="cb_active" value="1"<?php echo (!$edit || $edit['active']) ? ' checked' : ''; ?> />
              เปิดใช้งาน (ติ๊กออก = เก็บไว้แต่ไม่เตือน)
            </label>
          </div>
          <div class="mn-cbl-form__foot">
            <?php if ($edit) { ?><a class="mn-set__btn" href="customer_blacklist">ยกเลิกแก้ไข</a><?php } ?>
            <button type="submit" class="mn-set__btn is-primary"><i class="fa fa-save" aria-hidden="true"></i> บันทึก</button>
          </div>
        </form>
      </section>

      <section class="mn-set__card mn-cbl-list">
        <h2><i class="fa fa-list" aria-hidden="true"></i> รายการทั้งหมด (<?php echo count($rows); ?>)</h2>
        <?php if (!$rows) { ?>
        <p class="mn-set__muted">ยังไม่มีรายการ — เพิ่มชื่อบริษัทที่ต้องเตือนตอนเปิดใบซ่อม</p>
        <?php } else { ?>
        <div class="mn-cbl-rows-head" aria-hidden="true">
          <span>ชื่อบริษัท</span><span>เหตุผล</span><span>สถานะ</span><span></span>
        </div>
        <ul class="mn-cbl-rows" id="table1">
          <?php foreach ($rows as $r) {
              $meta = $r['updated_at'] !== ''
                  ? 'แก้ ' . $r['updated_at'] . ($r['updated_by'] !== '' ? ' · ' . $r['updated_by'] : '')
                  : '';
              ?>
          <li class="mn-cbl-row<?php echo $r['active'] ? '' : ' is-off'; ?>">
            <span class="mn-cbl-row__co">
              <b class="mn-cbl-ell" title="<?php echo $h($r['company']); ?>"><?php echo $h($r['company']); ?></b>
              <?php if ($meta !== '') { ?><small class="mn-cbl-ell mn-cbl-row__meta" title="<?php echo $h($meta); ?>"><?php echo $h($meta); ?></small><?php } ?>
            </span>
            <span class="mn-cbl-row__reason mn-cbl-ell" title="<?php echo $h($r['reason']); ?>"><?php echo $h($r['reason']); ?></span>
            <span class="mn-cbl-row__st"><?php echo $r['active'] ? '<span class="mn-cbl-badge is-on">ใช้งาน</span>' : '<span class="mn-cbl-badge">ปิด</span>'; ?></span>
            <span class="mn-cbl-row__acts">
              <a class="mn-set__btn" href="customer_blacklist?edit=<?php echo (int) $r['id']; ?>" title="แก้ไข"><i class="fa fa-edit" aria-hidden="true"></i></a>
              <form method="post" action="customer_blacklist" class="mn-cbl-del-form" data-company="<?php echo $h($r['company']); ?>">
                <input type="hidden" name="cb_delete_id" value="<?php echo (int) $r['id']; ?>" />
                <button type="submit" class="mn-set__btn is-quiet mn-cbl-del" title="ลบ"><i class="fa fa-trash-o" aria-hidden="true"></i></button>
              </form>
            </span>
          </li>
          <?php } ?>
        </ul>
        <?php } ?>
      </section>
    </div>
  </div>
  <script type="text/javascript" src="js/customer_blacklist-page.js?v=<?php echo filemtime(__DIR__ . '/js/customer_blacklist-page.js'); ?>"></script>
</body>
</html>