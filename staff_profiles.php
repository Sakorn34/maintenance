<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * โปรไฟล์พนักงาน (ตั้งค่าระบบหลังบ้าน ต้องใส่รหัส) — ชื่อ-นามสกุล / ชื่อเล่น ไทย-อังกฤษ + รูปลายเซ็น
 * รายชื่อมาจากตาราง employee (emp_name = ชื่อที่ระบบบันทึกเป็นผู้ทำรายการ) ข้อมูลเพิ่มเก็บใน cl_staff_profile
 *
 * Flow:
 * require_auth → bootstrap → ด่านรหัส → ?sign=ID ส่งรูปลายเซ็น | POST บันทึก → redirect | GET รายชื่อ / ?emp=ID ฟอร์มแก้ไข
 * ลายเซ็น: หน้าเว็บแปลงเป็น PNG พื้นโปร่ง ครอปแล้ว (js/staff_profiles-page.js) ส่งมาเป็น data URL ใน sign_data
 */
date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/includes/require_auth.php';
header('Content-type: text/html; charset=utf-8');
require_once __DIR__ . '/includes/bootstrap_maintenance_legacy.php';
require_once __DIR__ . '/includes/bootstrap_logistic_recorder.php';
require_once __DIR__ . '/includes/settings_lock_helpers.php';
mn_settings_gate($connect, 'page'); // หน้าตั้งค่าหลังบ้าน — ต้องใส่รหัส
require_once __DIR__ . '/includes/activity_log_helpers.php';
require_once __DIR__ . '/includes/staff_profile_helpers.php';
require_once __DIR__ . '/includes/employee_sync_helpers.php';

$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };

// ซิงก์รายชื่อจาก tbl_employee (bitlogin / ฐานลูกค้า) → employee
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sync_employee'])) {
    list($syncOk, $syncMsg, $syncStat) = mn_employee_sync_pull($connect);
    maintenance_db_odbc_close($connect);
    if (function_exists('maintenance_activity_log_write')) {
        maintenance_activity_log_write($connect, 'staff_employee_sync', array(
            'message' => $syncMsg,
            'stats' => is_array($syncStat) ? $syncStat : array(),
        ));
    }
    header('Location: staff_profiles?' . ($syncOk ? 'synced=' . rawurlencode($syncMsg) : 'err=' . rawurlencode($syncMsg)));
    exit;
}

// รูปลายเซ็น (เฉพาะหลังปลดล็อก — ไม่ให้ cache ที่เครื่อง)
if (isset($_GET['sign'])) {
    $bin = mn_staff_sign($connect, (int) $_GET['sign']);
    maintenance_db_odbc_close($connect);
    while (ob_get_level() > 0) { ob_end_clean(); }
    if ($bin === '') { http_response_code(404); exit; }
    header('Content-Type: image/png');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . strlen($bin));
    echo $bin;
    exit;
}

// บันทึก
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['emp_id'])) {
    $emp_id = (int) $_POST['emp_id'];
    $sign = null;
    $err = '';
    if (!empty($_POST['sign_remove'])) {
        $sign = '';
    } elseif (isset($_POST['sign_data']) && trim((string) $_POST['sign_data']) !== '') {
        list($sign, $err) = mn_staff_parse_sign((string) $_POST['sign_data']);
    }
    if ($err === '') {
        list($ok, $err) = mn_staff_save($connect, $emp_id, $_POST, $sign, (string) $mn_logistic_recorder_value);
    }
    maintenance_db_odbc_close($connect);
    header('Location: staff_profiles?' . ($err === '' ? 'saved=' . $emp_id : 'emp=' . $emp_id . '&err=' . rawurlencode($err)));
    exit;
}

$edit_id = isset($_GET['emp']) ? (int) $_GET['emp'] : 0;
$edit = $edit_id > 0 ? mn_staff_get($connect, $edit_id) : null;
$emp_sync = mn_employee_sync_status($connect);
$rows = $edit ? array() : mn_staff_list($connect);
maintenance_db_odbc_close($connect);

$saved_id = isset($_GET['saved']) ? (int) $_GET['saved'] : 0;
$flash_err = isset($_GET['err']) ? (string) $_GET['err'] : '';
$flash_sync = isset($_GET['synced']) ? (string) $_GET['synced'] : '';
$complete = 0;
foreach ($rows as $r) { if ($r['missing'] === 0) { $complete++; } }
$dept_groups = $edit ? array() : mn_staff_list_grouped_by_department($rows);

// สีวงกลมเดียวกับปุ่มโปรไฟล์บนแถบเมนู (คนเดิมได้สีเดิม)
$color = function ($name) {
    $c = array('#db2777', '#7c3aed', '#0369a1', '#0f766e', '#c2410c', '#4f46e5', '#be123c', '#15803d');
    return $c[abs(crc32((string) $name)) % count($c)];
};
$initial = function ($name) {
    $i = mb_strtoupper(mb_substr(trim((string) $name), 0, 1, 'UTF-8'), 'UTF-8');
    return $i !== '' ? $i : '?';
};
$dmy = function ($dt) {
    $t = strtotime((string) $dt);
    return $t ? date('d/m/Y H:i', $t) : '';
};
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
<link rel="stylesheet" href="css/mn-page-staff-profiles.css?v=<?php echo filemtime(__DIR__ . '/css/mn-page-staff-profiles.css'); ?>" />
<?php
$mnModalAssetPrefix = '';
require_once __DIR__ . '/includes/mn_modal_assets.php';
?>
<title><?php echo $edit ? $h($edit['emp_name']) . ' | ' : ''; ?>โปรไฟล์พนักงาน | ตั้งค่าระบบ</title>
</head>
<body class="mn-addjob-page mn-settings-page mn-staff-page">
  <div class="header">
    <?php require_once __DIR__ . '/includes/title-h.php'; ?>
    <div class="progress-container"><div class="progress-bar" id="myBar"></div></div>
  </div>
  <div class="content mn-workspace">
    <div class="mn-set">
      <header class="mn-set__head">
        <?php if ($edit) { ?>
        <a class="mn-set__back" href="staff_profiles"><i class="fa fa-angle-left" aria-hidden="true"></i> โปรไฟล์พนักงาน</a>
        <h1><i class="fa fa-id-card-o" aria-hidden="true"></i> <?php echo $h($edit['emp_name']); ?></h1>
        <p>ชื่อที่ระบบบันทึกเป็นผู้ทำรายการ <b><?php echo $h($edit['emp_name']); ?></b><?php echo $edit['emp_position'] !== '' ? ' | ตำแหน่ง ' . $h($edit['emp_position']) : ''; ?></p>
        <?php } else { ?>
        <a class="mn-set__back" href="settings"><i class="fa fa-angle-left" aria-hidden="true"></i> ตั้งค่าระบบ</a>
        <h1><i class="fa fa-id-card-o" aria-hidden="true"></i> โปรไฟล์พนักงาน</h1>
        <p>ชื่อ-นามสกุล ชื่อเล่น ไทย/อังกฤษ แผนก/บทบาท และรูปลายเซ็น ใช้ในเอกสารที่ต้องมีชื่อจริงหรือลายเซ็น</p>
        <?php } ?>
      </header>

      <?php if ($flash_sync !== '') { ?>
      <div class="mn-set__alert is-ok" role="status"><i class="fa fa-check-circle" aria-hidden="true"></i> <?php echo $h($flash_sync); ?></div>
      <?php } elseif ($saved_id > 0) { ?>
      <div class="mn-set__alert is-ok" role="status"><i class="fa fa-check-circle" aria-hidden="true"></i> บันทึกโปรไฟล์แล้ว</div>
      <?php } elseif ($flash_err !== '') { ?>
      <div class="mn-set__alert is-bad" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i> <?php echo $h($flash_err); ?></div>
      <?php } ?>

      <?php if ($edit_id > 0 && !$edit) { ?>
      <div class="mn-set__alert is-bad" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i> ไม่พบพนักงานคนนี้ <a href="staff_profiles">กลับรายชื่อ</a></div>
      <?php } ?>

      <?php if ($edit) { ?>
      <form method="post" action="staff_profiles" class="mn-sf" id="mn_sf" autocomplete="off">
        <input type="hidden" name="emp_id" value="<?php echo (int) $edit['emp_id']; ?>" />
        <input type="hidden" name="sign_data" id="sf_sign_data" value="" />
        <input type="hidden" name="sign_remove" id="sf_sign_remove" value="" />

        <section class="mn-set__card">
          <h2><i class="fa fa-sitemap" aria-hidden="true"></i> แผนก / บทบาท</h2>
          <div class="mn-sf__duo">
            <label class="mn-sf__k" for="sf_department">แผนก</label>
            <select class="mn-sf__in mn-sf__sel" name="department" id="sf_department">
              <option value="">— เลือกแผนก —</option>
              <?php foreach (mn_staff_departments() as $dk => $dl) { ?>
              <option value="<?php echo $h($dk); ?>"<?php echo $edit['department'] === $dk ? ' selected' : ''; ?>><?php echo $h($dl); ?></option>
              <?php } ?>
            </select>
            <label class="mn-sf__k" for="sf_role">บทบาท</label>
            <select class="mn-sf__in mn-sf__sel" name="role" id="sf_role">
              <option value="">— เลือกบทบาท —</option>
              <?php foreach (mn_staff_roles() as $rk => $rl) { ?>
              <option value="<?php echo $h($rk); ?>"<?php echo $edit['role'] === $rk ? ' selected' : ''; ?>><?php echo $h($rl); ?></option>
              <?php } ?>
            </select>
          </div>
        </section>

        <section class="mn-set__card">
          <h2><i class="fa fa-user" aria-hidden="true"></i> ชื่อ</h2>
          <div class="mn-sf__grid">
            <span></span><span class="mn-sf__lang">ภาษาไทย</span><span class="mn-sf__lang">English</span>
            <label class="mn-sf__k" for="sf_name_th">ชื่อ-นามสกุล</label>
            <input class="mn-sf__in" type="text" name="name_th" id="sf_name_th" maxlength="150" value="<?php echo $h($edit['name_th']); ?>" placeholder="เช่น สมชาย ใจดี" />
            <input class="mn-sf__in" type="text" name="name_en" id="sf_name_en" maxlength="150" value="<?php echo $h($edit['name_en']); ?>" placeholder="e.g. Somchai Jaidee" lang="en" />
            <label class="mn-sf__k" for="sf_nick_th">ชื่อเล่น</label>
            <input class="mn-sf__in" type="text" name="nick_th" id="sf_nick_th" maxlength="50" value="<?php echo $h($edit['nick_th']); ?>" placeholder="เช่น แม็กซ์" />
            <input class="mn-sf__in" type="text" name="nick_en" id="sf_nick_en" maxlength="50" value="<?php echo $h($edit['nick_en']); ?>" placeholder="e.g. Max" lang="en" />
          </div>
        </section>

        <section class="mn-set__card">
          <h2><i class="fa fa-pencil" aria-hidden="true"></i> ลายเซ็น</h2>
          <div class="mn-sf__sign">
            <div class="mn-sf__pad" id="sf_preview" data-has="<?php echo $edit['has_sign'] ? '1' : '0'; ?>">
              <?php if ($edit['has_sign']) { ?>
              <img src="staff_profiles?sign=<?php echo (int) $edit['emp_id']; ?>&amp;t=<?php echo $h(strtotime($edit['sign_at'])); ?>" alt="ลายเซ็น <?php echo $h($edit['emp_name']); ?>" id="sf_preview_img" />
              <?php } else { ?>
              <img alt="" id="sf_preview_img" hidden />
              <?php } ?>
              <span class="mn-sf__empty" id="sf_empty"<?php echo $edit['has_sign'] ? ' hidden' : ''; ?>>ยังไม่มีลายเซ็น</span>
            </div>
            <div class="mn-sf__sign-acts">
              <label class="mn-set__btn" for="sf_file"><i class="fa fa-upload" aria-hidden="true"></i> อัปโหลดรูป</label>
              <input type="file" id="sf_file" accept="image/png,image/jpeg,image/webp" hidden />
              <button type="button" class="mn-set__btn" id="sf_draw_btn"><i class="fa fa-paint-brush" aria-hidden="true"></i> เซ็นบนจอ</button>
              <button type="button" class="mn-set__btn is-quiet" id="sf_remove_btn"<?php echo $edit['has_sign'] ? '' : ' hidden'; ?>><i class="fa fa-trash-o" aria-hidden="true"></i> ลบลายเซ็น</button>
            </div>
            <p class="mn-set__help">รูปถ่ายลายเซ็นบนกระดาษขาว ระบบตัดพื้นขาวออกและครอปให้เอง ใช้ปากกาสีเข้ม ถ่ายให้เห็นชัด</p>
            <p class="mn-sf__state" id="sf_state" hidden></p>

            <div class="mn-sf__draw" id="sf_draw" hidden>
              <canvas id="sf_canvas" width="640" height="220" aria-label="ช่องเซ็นชื่อ"></canvas>
              <div class="mn-sf__draw-acts">
                <span class="mn-set__muted">เซ็นด้วยเมาส์ นิ้ว หรือปากกาในกรอบ</span>
                <button type="button" class="mn-set__btn is-quiet" id="sf_draw_clear">ล้าง</button>
                <button type="button" class="mn-set__btn" id="sf_draw_cancel">ยกเลิก</button>
                <button type="button" class="mn-set__btn is-primary" id="sf_draw_use">ใช้ลายเซ็นนี้</button>
              </div>
            </div>
          </div>
        </section>

        <div class="mn-sf__foot">
          <span class="mn-set__muted"><?php echo $edit['updated_at'] !== '' ? 'แก้ล่าสุด ' . $h($dmy($edit['updated_at'])) . ($edit['updated_by'] !== '' ? ' โดย ' . $h($edit['updated_by']) : '') : 'ยังไม่เคยบันทึกโปรไฟล์'; ?></span>
          <a class="mn-set__btn" href="staff_profiles">ยกเลิก</a>
          <button type="submit" class="mn-set__btn is-primary" id="sf_save"><i class="fa fa-save" aria-hidden="true"></i> บันทึก</button>
        </div>
      </form>
      <?php } elseif ($edit_id === 0) { ?>
      <section class="mn-set__card mn-sl">
        <div class="mn-sl__bar">
          <span class="mn-sl__count"><b><?php echo (int) $complete; ?></b>/<?php echo count($rows); ?> คน กรอกครบ</span>
          <input type="search" class="mn-sl__search" id="sl_q" placeholder="ค้นชื่อ แผนก บทบาท ชื่อเล่น ไทย/อังกฤษ" />
          <?php if ($emp_sync['ok']) { ?>
          <form method="post" action="staff_profiles" class="mn-sl__sync" id="sl_sync_form">
            <input type="hidden" name="sync_employee" value="1" />
            <button type="submit" class="mn-set__btn" id="sl_sync_btn" title="ดึงจาก <?php echo $h($emp_sync['label']); ?>.<?php echo $h(isset($emp_sync['table']) ? $emp_sync['table'] : 'tbl_employee'); ?>">
              <i class="fa fa-refresh" aria-hidden="true"></i> ซิงก์รายชื่อพนักงาน
            </button>
          </form>
          <?php } ?>
        </div>
        <?php if (!$rows) { ?>
        <p class="mn-set__muted">ยังไม่มีรายชื่อพนักงานในตาราง employee</p>
        <?php } else { ?>
        <div class="mn-sl__board" id="sl_list">
          <?php foreach ($dept_groups as $grp) {
              $dept_key = (string) $grp['key'];
              $dept_mod = $dept_key !== '' ? ' is-dept-' . preg_replace('/[^a-z0-9_-]/', '', $dept_key) : ' is-dept-none';
              ?>
          <section class="mn-sl__col<?php echo $h($dept_mod); ?>" data-dept="<?php echo $h($dept_key); ?>" aria-label="<?php echo $h($grp['label']); ?>">
            <header class="mn-sl__col-head">
              <h2 class="mn-sl__col-title"><?php echo $h($grp['label']); ?></h2>
              <span class="mn-sl__col-count" data-col-count="<?php echo count($grp['rows']); ?>"><?php echo count($grp['rows']); ?></span>
            </header>
            <ul class="mn-sl__col-list">
              <?php if (!$grp['rows']) { ?>
              <li class="mn-sl__col-empty"><span class="mn-set__muted">ไม่มีพนักงานในแผนกนี้</span></li>
              <?php }
              foreach ($grp['rows'] as $r) {
                  $find = mb_strtolower(implode(' ', array(
                      $r['emp_name'], $r['name_th'], $r['name_en'], $r['nick_th'], $r['nick_en'],
                      $r['department_label'], $r['role_label'], $grp['label'],
                  )), 'UTF-8');
                  $role_mod = $r['role'] !== '' ? ' is-role-' . preg_replace('/[^a-z0-9_-]/', '', $r['role']) : '';
                  ?>
              <li class="mn-sl__card<?php echo $saved_id === $r['emp_id'] ? ' is-saved' : ''; ?><?php echo $h($role_mod); ?>" data-find="<?php echo $h($find); ?>">
                <a class="mn-sl__card-link" href="staff_profiles?emp=<?php echo (int) $r['emp_id']; ?>">
                  <div class="mn-sl__card-top">
                    <span class="mn-sl__av" style="background:<?php echo $h($color($r['emp_name'])); ?>" aria-hidden="true"><?php echo $h($initial($r['emp_name'])); ?></span>
                    <span class="mn-sl__card-who">
                      <b><?php echo $h($r['emp_name']); ?></b>
                      <small><?php echo $r['nick_th'] !== '' || $r['nick_en'] !== '' ? $h(trim($r['nick_th'] . ($r['nick_th'] !== '' && $r['nick_en'] !== '' ? ' / ' : '') . $r['nick_en'])) : '<i>ยังไม่มีชื่อเล่น</i>'; ?></small>
                    </span>
                    <span class="mn-sl__st <?php echo $r['missing'] === 0 ? 'is-ok' : 'is-miss'; ?>"><?php echo $r['missing'] === 0 ? 'ครบ' : 'ขาด ' . (int) $r['missing']; ?></span>
                  </div>
                  <span class="mn-sl__tag mn-sl__tag--role<?php echo $r['role_label'] !== '' ? '' : ' is-empty'; ?>"><?php echo $r['role_label'] !== '' ? $h($r['role_label']) : '<i>ยังไม่มีบทบาท</i>'; ?></span>
                  <span class="mn-sl__card-names">
                    <span><?php echo $r['name_th'] !== '' ? $h($r['name_th']) : '<i>ยังไม่มีชื่อไทย</i>'; ?></span>
                    <span lang="en"><?php echo $r['name_en'] !== '' ? $h($r['name_en']) : '<i>ยังไม่มีชื่ออังกฤษ</i>'; ?></span>
                  </span>
                  <span class="mn-sl__sign">
                    <?php if ($r['has_sign']) { ?><img src="staff_profiles?sign=<?php echo (int) $r['emp_id']; ?>&amp;t=<?php echo $h(strtotime($r['sign_at'])); ?>" alt="ลายเซ็น" loading="lazy" /><?php } else { ?><i>ยังไม่มีลายเซ็น</i><?php } ?>
                  </span>
                  <i class="fa fa-angle-right mn-sl__go" aria-hidden="true"></i>
                </a>
              </li>
              <?php } ?>
            </ul>
          </section>
          <?php } ?>
        </div>
        <?php } ?>
        <p class="mn-set__muted mn-sl__none" id="sl_none" hidden>ไม่พบชื่อที่ค้น</p>
      </section>
      <p class="mn-set__help">รายชื่อมาจากตารางพนักงาน (employee) ของระบบซ่อม ชื่อตัวหนาคือชื่อที่ระบบบันทึกเป็นผู้ทำรายการ<?php
      if ($emp_sync['ok']) {
          echo ' — กด「ซิงก์รายชื่อพนักงาน」เพื่อดึงคนใหม่จาก ' . $h($emp_sync['label']) . '.' . $h(isset($emp_sync['table']) ? $emp_sync['table'] : 'tbl_employee') . ' (bitlogin) เข้ามา ไม่ลบคนเก่า';
      } elseif ($emp_sync['note'] !== '') {
          echo ' — ซิงก์อัตโนมัติ: ' . $h($emp_sync['note']);
      }
      ?></p>
      <?php } ?>
    </div>
  </div>
  <script type="text/javascript" src="js/staff_profiles-page.js?v=<?php echo filemtime(__DIR__ . '/js/staff_profiles-page.js'); ?>"></script>
</body>
</html>
