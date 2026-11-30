<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * ฟอร์มบันทึกรับเครื่องซ่อมตาม `trp_id` — refactor จาก `old_system/update_wait_hardware.php`
 * แสดงผลแบบ card + grid (ไม่ใช้ตารางจัดเลย์เอาต์แบบ legacy) ใช้ธีม mn-* ตามกฎโปรเจกต์
 *
 * Flow:
 * require_auth → bootstrap → ดึงแถว repair+transac → ประกอบบล็อกติดต่อ (`maintenance_wait_hardware_contact_html`) → แสดงฟอร์ม
 * ฝั่งเบราว์เซอร์: `mn_modal_assets.php` → `js/mn-maintenance-flow-modals.js` → `js/update_wait_hardware-page.js` — แจ้งเตือน/ยืนยันด้วย modal กลาง → บันทึกผ่าน `save_wait_hardware`; ชื่อผู้รับเครื่องจาก `bootstrap_logistic_recorder`
 */

date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/includes/require_auth.php';
header('Content-type: text/html; charset=utf-8');
require_once __DIR__ . '/includes/bootstrap_maintenance_legacy.php';
require_once __DIR__ . '/includes/maintenance_flow_sql_helpers.php';
require_once __DIR__ . '/includes/status_wait_hardware_helpers.php';
require_once __DIR__ . '/includes/status_logistic_helpers.php';
require_once __DIR__ . '/includes/bootstrap_logistic_recorder.php';
require_once __DIR__ . '/includes/warranty_settings_helpers.php';

$trp_id = maintenance_flow_get_int($_GET, 'trp_id', 0);
if ($trp_id < 1) {
    $trp_id = maintenance_flow_get_int($_GET, 'id_trp', 0);
}
$row = maintenance_flow_fetch_repair_with_transac($connect, $trp_id);
if ($row === null) {
    maintenance_db_odbc_close($connect);
    exit('ไม่พบข้อมูลงานซ่อม (trp_id ไม่ถูกต้อง)');
}

$detail = maintenance_wait_hardware_contact_html($row);
$trp_product = maintenance_flow_db_text_to_utf8(isset($row['trp_product']) ? $row['trp_product'] : '');
$trp_repair_inform = maintenance_flow_db_text_to_utf8(isset($row['trp_repair_inform']) ? $row['trp_repair_inform'] : '');
$trp_sn = maintenance_flow_db_text_to_utf8(isset($row['trp_sn']) ? $row['trp_sn'] : '');
$trp_repair_age = maintenance_flow_db_text_to_utf8(isset($row['trp_repair_age']) ? $row['trp_repair_age'] : '');
$trp_insurance = maintenance_flow_db_text_to_utf8(isset($row['trp_insurance']) ? $row['trp_insurance'] : '');
$trp_insurance_selected = trim($trp_insurance);
$trp_insurance_valid = maintenance_wait_hardware_is_valid_insurance($trp_insurance_selected);
$trp_insurance_saved = $trp_insurance_valid; // ค่าประกันที่บันทึกไว้แล้ว — หน้าไม่เปลี่ยนให้เองตอนโหลด
$trp_insurance_options = maintenance_wait_hardware_allowed_insurance_values();
$trp_backup = maintenance_flow_db_text_to_utf8(isset($row['trp_backup']) ? $row['trp_backup'] : '');
$trp_buy_date = maintenance_flow_db_text_to_utf8(isset($row['trp_buy_date']) ? $row['trp_buy_date'] : '');
// วันที่รับเครื่อง: ใช้ค่าที่บันทึกไว้ ถ้ายังไม่มีใส่วันนี้ให้ก่อน (แก้ได้)
$trp_receive_date = trim((string) maintenance_flow_db_text_to_utf8(isset($row['trp_receive_date']) ? $row['trp_receive_date'] : ''));
$w_date_receive_value = preg_match('/^\d{4}-\d{2}-\d{2}$/', $trp_receive_date) && $trp_receive_date !== '0000-00-00' ? $trp_receive_date : date('Y-m-d');
$w_date_buy_display = maintenance_flow_format_date_th($trp_buy_date);

$warranty_suggestion = maintenance_warranty_suggest_insurance($connect, $trp_product, $trp_buy_date, $trp_sn, $trp_id);
if (!$trp_insurance_valid && $warranty_suggestion['value'] !== null) {
    $trp_insurance_selected = $warranty_suggestion['value'];
    $trp_insurance_valid    = true;
}

// แผงซ้าย (แบบ 2A): ข้อมูลจากตอนเปิดใบ — อ่านอย่างเดียว
require_once __DIR__ . '/includes/job_reported_symptom_helpers.php';
require_once __DIR__ . '/includes/job_media_helpers.php';
require_once __DIR__ . '/includes/spare_flow_helpers.php';
$u8 = function ($k) use ($row) { return trim((string) maintenance_flow_db_text_to_utf8(isset($row[$k]) ? $row[$k] : '')); };
$rh_mtn = $u8('ts_mtn_number');
$rh_ts_id = (int) (isset($row['trp_ts_id']) ? $row['trp_ts_id'] : 0);
$rh_eu = preg_match('/^[-\s]*$/u', $u8('ts_enduser_com')) ? '' : $u8('ts_enduser_com');
$rh_sec = preg_match('/^[-\s]*$/u', $u8('ts_security_com')) ? '' : $u8('ts_security_com');
$rh_customer = $rh_eu !== '' ? $rh_eu : $rh_sec;
$rh_contact = trim($u8('ts_report_name') . ' ' . $u8('ts_report_tel'));
$rh_status = $u8('trp_status_job');
$rh_symptoms = mn_jrs_fetch_names($connect, $trp_id);
$rh_media = mn_jm_by_trps($connect, array($trp_id));
$rh_media = isset($rh_media[$trp_id]) ? $rh_media[$trp_id] : array();
// เครื่องสำรองของเครื่องนี้ที่ยังไม่จบ (ส่งแล้วยังไม่คืน / รอส่ง)
$rh_spares = array();
$rh_ev = mn_spare_events_by_trp($connect, $trp_id);
$rh_sp = mysqli_prepare($connect, 'SELECT tsp_id, tsp_sn, tsp_datesend, tsp_datereturn, tsp_logistics FROM transac_spare WHERE tsp_trp_id = ? ORDER BY tsp_id');
if ($rh_sp) {
    mysqli_stmt_bind_param($rh_sp, 'i', $trp_id);
    mysqli_stmt_execute($rh_sp);
    $rh_res = mysqli_stmt_get_result($rh_sp);
    while ($rh_res && ($sp = mysqli_fetch_assoc($rh_res))) {
        $st = mn_spare_state($sp, isset($rh_ev[(int) $sp['tsp_id']]) ? $rh_ev[(int) $sp['tsp_id']] : array(), $rh_status);
        if (in_array($st, array('back', 'cancel', 'lost'), true)) { continue; }
        $sn = trim((string) $sp['tsp_sn']);
        if ($sn === '' || stripos($sn, 'Waiting') === 0) { $sn = 'รอระบุ S/N'; }
        $rh_spares[] = array('sn' => $sn, 'state' => mn_spare_state_meta($st)[0], 'sent' => mn_spare_dmy(mn_spare_ymd($sp['tsp_datesend'])));
    }
    mysqli_stmt_close($rh_sp);
}

$mn_wh_sheet_embed = maintenance_flow_get_int($_GET, 'embed', 0) === 1;

maintenance_db_odbc_close($connect);
$h = 'maintenance_status_logistic_h';
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<link rel="stylesheet" href="css/mn-theme.css" />
<link rel="stylesheet" href="css/mn-layout.css" />
<link rel="stylesheet" href="css/mn-nav.css?v=<?php echo filemtime(__DIR__ . '/css/mn-nav.css'); ?>" />
<link type="text/css" rel="stylesheet" href="css/site-legacy.css" />
<link rel="stylesheet" type="text/css" href="css/smoothness/jquery-ui-1.7.2.custom.css" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.6.3/css/font-awesome.min.css" />
<link rel="stylesheet" href="css/mn-page-addjob.css" />
<link rel="stylesheet" href="css/mn-page-wait-hardware-flow.css?v=<?php echo filemtime(__DIR__ . '/css/mn-page-wait-hardware-flow.css'); ?>" />
<link rel="stylesheet" href="css/mn-page-receive-hw.css?v=<?php echo filemtime(__DIR__ . '/css/mn-page-receive-hw.css'); ?>" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<?php
$mnModalAssetPrefix = '';
require_once __DIR__ . '/includes/mn_modal_assets.php';
?>
<title>รอ รับเครื่องซ่อม</title>
<script type="text/javascript" src="js/jquery-1.3.2.min.js"></script>
<script type="text/javascript" src="js/jquery-ui-1.7.2.custom.min.js"></script>
<script type="text/javascript" src="js/jquery.maskedinput-1.2.1.js"></script>
<script type="text/javascript" src="js/jquery-3.5.1.min.js"></script>
<script type="text/javascript" src="js/jquery-add_object.min.js"></script>
<script type="text/javascript" src="js/jquery-scroll.js"></script>
<script type="text/javascript" src="js/mn-maintenance-flow-modals.js"></script>
<script type="text/javascript" src="js/update_wait_hardware-page.js?v=<?php echo filemtime(__DIR__ . '/js/update_wait_hardware-page.js'); ?>"></script>
<script type="text/javascript" src="js/warranty-timeline.js?v=<?php echo filemtime(__DIR__ . '/js/warranty-timeline.js'); ?>"></script>
<script type="text/javascript" src="js/buy-date-suggest.js?v=<?php echo filemtime(__DIR__ . '/js/buy-date-suggest.js'); ?>"></script>
<script type="text/javascript" src="js/update_wait_hw-sn-suggest.js?v=<?php echo filemtime(__DIR__ . '/js/update_wait_hw-sn-suggest.js'); ?>"></script>
<script type="text/javascript">
window.mnWarrantyMonths = <?php echo json_encode($warranty_suggestion['product_months']); ?>;
window.mnRepairWarrantyActive = <?php echo ($warranty_suggestion['repair_warranty'] !== null) ? 'true' : 'false'; ?>;
</script>
</head>
<body class="mn-addjob-page mn-wait-hardware-flow-page mn-update-wait-hardware-page mn-rh-page<?php echo $mn_wh_sheet_embed ? ' mn-wh-sheet-embed' : ''; ?>">
  <?php if (!$mn_wh_sheet_embed) { ?>
  <div class="header">
    <?php
    $page = 'status_wait_hardware';
    require_once __DIR__ . '/includes/title-h.php';
    ?>
    <div class="progress-container"><div class="progress-bar" id="myBar"></div></div>
  </div>
  <?php } ?>
  <div class="content mn-workspace">
    <div class="mn-rh">
      <!-- หัวงาน: เลขใบงาน ลูกค้า สถานะ -->
      <header class="mn-rh-head">
        <div class="mn-rh-head__no"><span>ใบงาน</span><a href="detail_job?ts_id=<?php echo $rh_ts_id; ?>" target="_blank" rel="noopener"><?php echo $h($rh_mtn !== '' ? $rh_mtn : '-'); ?></a></div>
        <div class="mn-rh-head__who">
          <b><?php echo $h($rh_customer !== '' ? $rh_customer : 'ไม่ระบุลูกค้า'); ?></b>
          <?php if ($rh_eu !== '' && $rh_sec !== '') { ?><span><?php echo $h($rh_sec); ?></span><?php } ?>
        </div>
        <div class="mn-rh-head__tags">
          <?php if ($rh_status !== '') { ?><span class="mn-rh-tag is-blue"><?php echo $h($rh_status); ?></span><?php } ?>
          <?php if ($rh_spares) { ?><span class="mn-rh-tag is-amber">สำรอง<?php echo count($rh_spares) > 1 ? ' ' . count($rh_spares) . ' เครื่อง' : ''; ?> <?php echo $h($rh_spares[0]['state']); ?></span><?php } ?>
        </div>
      </header>

      <div class="mn-rh-cols">
        <!-- ซ้าย: ข้อมูลจากตอนเปิดใบ (อ่านอย่างเดียว) -->
        <section class="mn-rh-panel">
          <h2 class="mn-rh-panel__head"><i class="fa fa-file-text-o" aria-hidden="true"></i> ข้อมูลจากตอนเปิดใบ</h2>
          <div class="mn-rh-panel__body">
            <div class="mn-rh-kv"><span class="mn-rh-k">ผู้ติดต่อ</span><span class="mn-rh-v"><?php echo $h($rh_contact !== '' ? $rh_contact : '-'); ?></span></div>
            <div class="mn-rh-kv"><span class="mn-rh-k">รุ่น</span><span class="mn-rh-v"><?php echo $h($trp_product !== '' ? $trp_product : '-'); ?></span></div>
            <div class="mn-rh-kv"><span class="mn-rh-k">อาการที่แจ้ง</span><span class="mn-rh-v">
              <span class="mn-rh-pre" id="rh_inform_view"><?php echo $h($trp_repair_inform !== '' ? $trp_repair_inform : '-'); ?></span>
              <button type="button" class="mn-rh-link" id="rh_inform_edit"><i class="fa fa-pencil" aria-hidden="true"></i> แก้</button>
              <textarea class="mn-rh-in" name="w_repair_inform" id="w_repair_inform" rows="3" autocomplete="off" hidden><?php echo $h($trp_repair_inform); ?></textarea>
            </span></div>
            <?php if ($rh_symptoms) { ?>
            <div class="mn-rh-kv"><span class="mn-rh-k">อาการที่เลือก</span><span class="mn-rh-v"><?php foreach ($rh_symptoms as $s) { ?><span class="mn-rh-chip"><?php echo $h($s); ?></span><?php } ?></span></div>
            <?php } ?>
            <?php if ($rh_media) { ?>
            <div class="mn-rh-kv"><span class="mn-rh-k">ไฟล์แนบ</span><span class="mn-rh-v mn-rh-media">
              <?php foreach ($rh_media as $m) {
                  $is_img = $m['kind'] === 'image';
                  ?><a class="mn-rh-thumb<?php echo $is_img ? '' : ' is-vid'; ?>" href="<?php echo $h($m['url']); ?>" target="_blank" rel="noopener" title="<?php echo $h($m['name']); ?>"><?php if ($is_img) { ?><img src="<?php echo $h($m['thumb']); ?>" alt="" loading="lazy" /><?php } else { ?><i class="fa fa-play" aria-hidden="true"></i><?php } ?></a><?php } ?>
            </span></div>
            <?php } ?>
            <div class="mn-rh-kv"><span class="mn-rh-k">เครื่องสำรอง</span><span class="mn-rh-v">
              <?php if (!$rh_spares) { ?><span class="mn-rh-mu">ไม่มี</span><?php } ?>
              <?php foreach ($rh_spares as $sp) { ?><div><?php echo $h($sp['sn']); ?> <span class="mn-rh-mu"><?php echo $h($sp['state']); ?><?php echo $sp['sent'] !== '' ? ' | ส่ง ' . $h($sp['sent']) : ''; ?></span></div><?php } ?>
            </span></div>
          </div>
        </section>

        <!-- ขวา: บันทึกรับเครื่อง (ช่องที่ต้องกรอกตอนรับ) -->
        <section class="mn-rh-panel">
          <h2 class="mn-rh-panel__head"><i class="fa fa-check-square-o" aria-hidden="true"></i> บันทึกรับเครื่อง</h2>
          <div class="mn-rh-panel__body">
            <div class="mn-rh-kv"><label class="mn-rh-k" for="w_sn">S/N</label><span class="mn-rh-v mn-rh-sn-field">
              <input type="text" class="mn-rh-in" name="w_sn" id="w_sn" value="<?php echo $h($trp_sn); ?>" data-product="<?php echo $h($trp_product); ?>" placeholder="ยิงบาร์โค้ดหรือพิมพ์ S/N" autocomplete="off" spellcheck="false" autocapitalize="characters" />
              <div id="w_sn_suggest" class="mn-rh-sn-suggest" role="listbox" aria-label="S/N ที่แนะนำ" hidden></div>
            </span></div>
            <div class="mn-rh-kv"><label class="mn-rh-k" for="w_date_buy">วันที่ซื้อ</label><span class="mn-rh-v">
              <input type="text" class="mn-rh-in mn-rh-date" name="w_date_buy" id="w_date_buy" onchange="mnUpdateWaitHwCalAgeUse();" value="<?php echo $h($w_date_buy_display); ?>" placeholder="วว/ดด/ปปปป" inputmode="numeric" autocomplete="off" maxlength="10" />
              <div class="mn-bds" id="w_buy_suggest" aria-live="polite" data-trp="<?php echo (int) $trp_id; ?>"></div>
            </span></div>
            <div class="mn-rh-kv"><label class="mn-rh-k" for="w_repair_age">อายุเครื่อง</label><span class="mn-rh-v">
              <input type="text" class="mn-rh-in mn-rh-ro" name="w_repair_age" id="w_repair_age" disabled="disabled" value="<?php echo $h($trp_repair_age); ?>" placeholder="คำนวณจากวันที่ซื้อ" />
            </span></div>
            <div class="mn-rh-kv"><label class="mn-rh-k" for="w_insurance">ประกัน</label><span class="mn-rh-v">
              <select class="mn-rh-in" name="w_insurance" id="w_insurance" required="required">
                <option value=""<?php echo $trp_insurance_valid ? '' : ' selected="selected"'; ?>>เลือกสถานะประกัน</option>
                <?php foreach ($trp_insurance_options as $insurance_option) { ?>
                <option value="<?php echo $h($insurance_option); ?>"<?php echo ($trp_insurance_valid && $trp_insurance_selected === $insurance_option) ? ' selected="selected"' : ''; ?>><?php echo $h(maintenance_wait_hardware_insurance_option_label($insurance_option)); ?></option>
                <?php } ?>
              </select>
              <div class="mn-rh-hint" id="mn_insurance_hint"<?php echo $warranty_suggestion['hint'] !== '' ? '' : ' style="display:none;"'; ?>><?php echo $h($warranty_suggestion['hint']); ?></div>
              <div class="mn-wr" id="mn_wr_box" aria-live="polite" data-trp="<?php echo (int) $trp_id; ?>" data-product="<?php echo $h($trp_product); ?>" data-saved="<?php echo $trp_insurance_saved ? '1' : '0'; ?>"></div>
              <div class="mn-rh-links">
                <a id="mn_wr_reg_link" href="warranty_registry?sn=<?php echo rawurlencode($trp_sn); ?>" target="_blank" rel="noopener" title="เปิดแท็บใหม่ (ข้อมูลที่กรอกในหน้านี้ไม่หาย)">ทะเบียนประกันเครื่องนี้</a>
                <a href="warranty_settings" target="_blank" rel="noopener" title="เปิดแท็บใหม่">ระยะเวลาประกันรายรุ่น</a>
              </div>
            </span></div>
            <div class="mn-rh-kv"><label class="mn-rh-k" for="w_backup">หมายเหตุ</label><span class="mn-rh-v">
              <input type="text" class="mn-rh-in" name="w_backup" id="w_backup" value="<?php echo $h($trp_backup); ?>" placeholder="ไม่บังคับ" />
            </span></div>
          </div>
          <footer class="mn-rh-foot">
            <input type="hidden" id="trp_user_recive_ma" name="trp_user_recive_ma" value="<?php echo $h($mn_logistic_recorder_value); ?>" />
            <span class="mn-rh-who"><i class="fa fa-user" aria-hidden="true"></i> <?php echo $h($mn_logistic_recorder_value !== '' ? $mn_logistic_recorder_value : '-'); ?></span>
            <label class="mn-rh-who" for="w_date_receive">รับวันที่ <input type="date" class="mn-rh-in mn-rh-date" name="w_date_receive" id="w_date_receive" value="<?php echo $h($w_date_receive_value); ?>" /></label>
            <span class="mn-rh-actions">
              <a class="mn-rh-btn is-ghost" href="status_wait_hardware"<?php echo $mn_wh_sheet_embed ? ' id="mn_uwh_sheet_back"' : ''; ?>>กลับ</a>
              <a class="mn-rh-btn" href="javascript:void(0);" onclick="mnUpdateWaitHwSaveStatus(<?php echo (int) $trp_id; ?>);">บันทึกรับเครื่อง</a>
            </span>
          </footer>
        </section>
      </div>
    </div>
  </div>
  <script type="text/javascript">
  // แก้อาการที่แจ้ง: กดแก้แล้วค่อยแสดงช่องพิมพ์ (ปกติอ่านอย่างเดียว ไม่ต้องกรอกซ้ำ)
  (function () {
    var b = document.getElementById('rh_inform_edit');
    if (!b) { return; }
    b.addEventListener('click', function () {
      var t = document.getElementById('w_repair_inform');
      t.hidden = false;
      document.getElementById('rh_inform_view').hidden = true;
      b.hidden = true;
      t.focus();
    });
  })();
  <?php if ($mn_wh_sheet_embed) { ?>
  (function () {
    var b = document.getElementById('mn_uwh_sheet_back');
    if (!b) { return; }
    b.addEventListener('click', function (ev) {
      ev.preventDefault();
      try {
        if (window.parent && window.parent !== window && typeof window.parent.mnWhSheetClose === 'function') {
          window.parent.mnWhSheetClose();
        }
      } catch (e) { /* cross-frame */ }
    });
  })();
  <?php } ?>
  </script>
</body>
</html>
