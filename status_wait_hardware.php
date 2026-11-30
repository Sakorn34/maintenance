<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * หน้ารายการ «รอเครื่องซ่อม» — แสดง transac + transac_repair ที่ `trp_status_job = รอเครื่องซ่อม` พร้อม filter บริษัท/สินค้า
 * Refactor จาก `old_system/status_wait_hardware.php` ให้ใช้ `require_auth`, theme mn-*, mysqli + helper, URL ไม่มี .php
 * ฝั่งเบราว์เซอร์: `mn-maintenance-flow-modals.js` ก่อน `status_wait_hardware-page.js` สำหรับ modal แทน `alert`/`confirm` บนแถวบันทึกด่วน
 *
 * Flow:
 * require_auth → bootstrap → ดึงรายชื่อบริษัท/สินค้า → ประกอบ SQL + prefetch spare/tracking → render ตาราง
 *
 * Example:
 * เปิด `/maintenance/status_wait_hardware` หรือ `?company=...` / `?product=...`
 */

date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/includes/require_auth.php';
header('Content-type: text/html; charset=utf-8');
require_once __DIR__ . '/includes/bootstrap_status_wait_hardware_page.php';
require_once __DIR__ . '/includes/maintenance_flow_sql_helpers.php';
require_once __DIR__ . '/includes/status_wait_hardware_helpers.php';
require_once __DIR__ . '/includes/status_logistic_helpers.php';

$status_label = maintenance_wait_hardware_status_literal();
$filters = maintenance_wait_hardware_parse_get_filters($_GET);
$arr_com = request_company($status_label);
$arr_product = request_product($status_label);
$arr_length_com = count($arr_com);
$arr_length_product = count($arr_product);

$sql_join = maintenance_wait_hardware_build_list_sql($connect, $filters['company'], $filters['product']);
$join_rows = maintenance_wait_hardware_fetch_join_rows($connect, $sql_join);

$trp_ids = array();
foreach ($join_rows as $jr) {
    if (!empty($jr['trp_id'])) {
        $trp_ids[] = (int) $jr['trp_id'];
    }
}
$spare_by_trp = maintenance_wait_hardware_prefetch_spare_by_trp_ids($connect, $trp_ids);
$track_by_trp = maintenance_wait_hardware_prefetch_tracking_latest_by_trp_ids($connect, $trp_ids);
maintenance_db_odbc_close($connect);

$row_count = count($join_rows);
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<link rel="stylesheet" href="css/mn-theme.css" />
<link rel="stylesheet" href="css/mn-layout.css" />
<link rel="stylesheet" href="css/mn-nav.css?v=<?php echo filemtime(__DIR__ . '/css/mn-nav.css'); ?>" />
<link type="text/css" rel="stylesheet" href="css/site-legacy.css" />
<link rel="stylesheet" type="text/css" href="css/smoothness/jquery-ui-1.7.2.custom.css" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.6.3/css/font-awesome.min.css" />
<link rel="stylesheet" href="css/mn-page-addjob.css" />
<link rel="stylesheet" href="css/mn-page-status-wait-hardware.css?v=<?php echo filemtime(__DIR__ . '/css/mn-page-status-wait-hardware.css'); ?>" />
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
<script type="text/javascript" src="js/status_wait_hardware-page.js"></script>
</head>
<body class="mn-addjob-page mn-status-wait-hardware-page">
  <div class="header">
    <?php
    $color = 'orange';
    $page = 'status_wait_hardware';
    require_once __DIR__ . '/includes/title-h.php';
    ?>
    <div class="progress-container">
      <div class="progress-bar" id="myBar"></div>
    </div>
  </div>
<?php
// ─ แบบ 1 การ์ดรายการ: เตรียมข้อมูลการ์ด (ระยะเวลารอเป็นสี, ป้ายสำรอง / นัดเข้ารับ / ติดตาม) ─────────────────
$wh_h = 'maintenance_status_logistic_h';
$wh_u8 = function ($r, $k) { return trim((string) maintenance_flow_db_text_to_utf8(isset($r[$k]) ? $r[$k] : '')); };
$wh_today = date('Y-m-d');
/** วันที่ (หลายรูปแบบ) → Y-m-d หรือ '' */
$wh_ymd = function ($v) {
    $v = trim((string) $v);
    if ($v === '' || $v === '-' || strpos($v, '0000') === 0) { return ''; }
    $t = strtotime($v);
    return $t ? date('Y-m-d', $t) : '';
};
$wh_cards = array();
$wh_count = array('all' => 0, 'nopick' => 0, 'pick' => 0, 'follow' => 0);
foreach ($join_rows as $r) {
    $trp_id = (int) (isset($r['trp_id']) ? $r['trp_id'] : 0);
    $ts_id = (int) (isset($r['ts_id']) ? $r['ts_id'] : 0);
    $eu = $wh_u8($r, 'ts_enduser_com');
    $sec = $wh_u8($r, 'ts_security_com');
    $eu = preg_match('/^[-\s]*$/u', $eu) ? '' : $eu;
    $sec = preg_match('/^[-\s]*$/u', $sec) ? '' : $sec;
    // ระยะเวลารอ (นับจากวันรับเรื่อง)
    $d0 = $wh_ymd(isset($r['ts_date']) ? $r['ts_date'] : '');
    $days = $d0 !== '' ? max(0, (int) floor((strtotime($wh_today) - strtotime($d0)) / 86400)) : -1;
    if ($days < 0) { $age = '-'; } elseif ($days < 60) { $age = $days . ' วัน'; } elseif ($days < 365) { $age = floor($days / 30) . ' เดือน'; } else { $age = floor($days / 365) . ' ปี' . (floor(($days % 365) / 30) > 0 ? ' ' . floor(($days % 365) / 30) . ' เดือน' : ''); }
    $tone = $days < 0 ? 'is-none' : ($days <= 7 ? 'is-ok' : ($days <= 30 ? 'is-warn' : 'is-bad'));
    // เครื่องสำรอง
    $sp = isset($spare_by_trp[$trp_id]) ? $spare_by_trp[$trp_id] : array();
    // นัดเข้ารับพัสดุ
    $pick_contact = $wh_u8($r, 'trp_contact_pickup');
    $pick_date = $wh_ymd(isset($r['trp_date_pickup']) ? $r['trp_date_pickup'] : '');
    $pick_log = $wh_u8($r, 'trp_logistics_pickup');
    if ($pick_contact === '' && $pick_date === '') { $pick = array('ยังไม่นัดเข้ารับ', 'is-none'); $pick_key = 'nopick'; }
    elseif ($pick_date !== '') { $pick = array('นัดรับ' . ($pick_log !== '' ? ' ' . $pick_log : '') . ' ' . date('d/m', strtotime($pick_date)), 'is-blue'); $pick_key = 'pick'; }
    else { $pick = array('แจ้งเข้ารับแล้ว รอวันนัด', 'is-blue'); $pick_key = 'pick'; }
    // ติดตามลูกค้า
    $th = isset($track_by_trp[$trp_id]) ? $track_by_trp[$trp_id] : array();
    $due = $wh_ymd(isset($th['th_date_nextdue']) ? $th['th_date_nextdue'] : '');
    $follow = null;
    if ($due !== '' && $due < $wh_today) { $follow = array('ติดตามเกินกำหนด ' . date('d/m', strtotime($due)), 'is-bad'); }
    elseif ($due !== '') { $follow = array('นัดติดตาม ' . date('d/m', strtotime($due)), 'is-none'); }
    $is_follow = $due !== '' && $due <= $wh_today;
    $product = $wh_u8($r, 'trp_product');
    $sn = $wh_u8($r, 'trp_sn');
    $mtn = $wh_u8($r, 'ts_mtn_number');
    $wh_cards[] = array('trp_id' => $trp_id, 'ts_id' => $ts_id, 'mtn' => $mtn, 'customer' => $eu !== '' ? $eu : $sec, 'security' => $eu !== '' ? $sec : '',
        'contact' => trim($wh_u8($r, 'ts_report_name') . ' ' . $wh_u8($r, 'ts_report_tel')), 'product' => $product, 'sn' => $sn,
        'inform' => $wh_u8($r, 'trp_repair_inform'), 'receiver' => $wh_u8($r, 'ts_user_recive'), 'days' => $days, 'age' => $age, 'tone' => $tone,
        'spare' => $sp ? trim(maintenance_flow_db_text_to_utf8(isset($sp['tsp_sn']) ? $sp['tsp_sn'] : '')) : null, 'tsp_id' => isset($sp['tsp_id']) ? (int) $sp['tsp_id'] : 0,
        'pick' => $pick, 'pick_key' => $pick_key, 'follow' => $follow, 'is_follow' => $is_follow,
        'th_title' => maintenance_wait_hardware_tracking_title_attr($th),
        'q' => mb_strtolower(implode(' ', array($eu, $sec, $mtn, $product, $sn, $wh_u8($r, 'ts_report_name'))), 'UTF-8'));
    $wh_count['all']++;
    $wh_count[$pick_key]++;
    if ($is_follow) { $wh_count['follow']++; }
}
// รอนานสุดขึ้นก่อน
usort($wh_cards, function ($a, $b) { return $b['days'] - $a['days']; });
?>
  <div class="content mn-workspace">
    <div class="mn-wh" id="mn_wh">
      <div class="mn-wh-top">
        <div class="mn-wh-tabs">
          <button type="button" class="mn-wh-tab is-on" data-wh-tab="all">ทั้งหมด <b><?php echo $wh_count['all']; ?></b></button>
          <button type="button" class="mn-wh-tab" data-wh-tab="nopick">ยังไม่นัดรับ <b><?php echo $wh_count['nopick']; ?></b></button>
          <button type="button" class="mn-wh-tab" data-wh-tab="pick">นัดรับแล้ว <b><?php echo $wh_count['pick']; ?></b></button>
          <button type="button" class="mn-wh-tab" data-wh-tab="follow">ต้องติดตาม <b><?php echo $wh_count['follow']; ?></b></button>
        </div>
        <div class="mn-wh-filters">
          <select class="mn-wh-sel" id="head_company" onchange="mnWaitHwSortCompany(this.value);" aria-label="บริษัท">
            <option value="">บริษัท ทั้งหมด</option>
            <?php foreach ($arr_com as $com_opt) { $com_opt = (string) $com_opt; ?><option value="<?php echo $wh_h($com_opt); ?>"<?php echo $filters['company'] === $com_opt ? ' selected="selected"' : ''; ?>><?php echo $wh_h($com_opt); ?></option><?php } ?>
          </select>
          <select class="mn-wh-sel" id="head_product" onchange="mnWaitHwSortProduct(this.value);" aria-label="สินค้า">
            <option value="">สินค้า ทั้งหมด</option>
            <?php foreach ($arr_product as $prod_opt) { $prod_opt = (string) $prod_opt; ?><option value="<?php echo $wh_h($prod_opt); ?>"<?php echo $filters['product'] === $prod_opt ? ' selected="selected"' : ''; ?>><?php echo $wh_h($prod_opt); ?></option><?php } ?>
          </select>
          <input type="search" class="mn-wh-search" id="mn_wh_q" placeholder="ค้นลูกค้า เลขงาน S/N" autocomplete="off" />
        </div>
      </div>

      <?php if (!$wh_cards) { ?><p class="mn-wh-empty"><i class="fa fa-check-circle" aria-hidden="true"></i> ไม่มีเครื่องที่รอรับ</p><?php } ?>
      <p class="mn-wh-empty" id="mn_wh_none" hidden>ไม่พบรายการที่ค้น</p>

      <?php foreach ($wh_cards as $c) {
          $track_url = 'tracking_history?ts_id=' . $c['ts_id'] . '&trp_id=' . $c['trp_id'] . '&tsp_id=' . $c['tsp_id']
              . '&trp_product=' . rawurlencode($c['product'] . ' ' . $c['sn']) . '&th_status_job=' . rawurlencode('ติดตามเครื่องซ่อม');
          ?>
      <section class="mn-wh-card" data-pick="<?php echo $c['pick_key']; ?>" data-follow="<?php echo $c['is_follow'] ? '1' : '0'; ?>" data-q="<?php echo $wh_h($c['q']); ?>">
        <div class="mn-wh-age <?php echo $c['tone']; ?>" title="รอตั้งแต่วันรับเรื่อง"><?php echo $wh_h($c['age']); ?></div>
        <div class="mn-wh-info">
          <div class="mn-wh-title">
            <a href="detail_job?ts_id=<?php echo $c['ts_id']; ?>" target="_blank" rel="noopener"><b><?php echo $wh_h($c['customer'] !== '' ? $c['customer'] : 'ไม่ระบุลูกค้า'); ?></b></a>
            <span class="mn-wh-mu"><?php echo $wh_h($c['mtn']); ?> | <?php echo $wh_h($c['product']); ?><?php echo $c['sn'] !== '' && $c['sn'] !== '-' ? ' ' . $wh_h($c['sn']) : ''; ?></span>
          </div>
          <div class="mn-wh-line" title="<?php echo $wh_h($c['inform']); ?>"><?php echo $wh_h($c['inform'] !== '' ? $c['inform'] : '-'); ?></div>
          <div class="mn-wh-tags">
            <?php if ($c['spare'] !== null) { ?><span class="mn-wh-tag is-warn">มีสำรอง<?php echo $c['spare'] !== '' ? ' ' . $wh_h($c['spare']) : ''; ?></span><?php } else { ?><span class="mn-wh-tag is-ok">ไม่มีสำรอง</span><?php } ?>
            <span class="mn-wh-tag <?php echo $c['pick'][1]; ?>"><?php echo $wh_h($c['pick'][0]); ?></span>
            <?php if ($c['follow']) { ?><span class="mn-wh-tag <?php echo $c['follow'][1]; ?>" title="<?php echo $wh_h($c['th_title']); ?>"><?php echo $wh_h($c['follow'][0]); ?></span><?php } ?>
            <span class="mn-wh-mu mn-wh-recv">รับเรื่อง <?php echo $wh_h($c['receiver'] !== '' ? $c['receiver'] : '-'); ?></span>
          </div>
        </div>
        <div class="mn-wh-acts">
          <a class="mn-wh-ic" href="pickup_wait_hardware?trp_id=<?php echo $c['trp_id']; ?>" data-wh-pop title="นัดเข้ารับพัสดุ"><i class="fa fa-truck" aria-hidden="true"></i></a>
          <a class="mn-wh-ic" href="<?php echo $wh_h($track_url); ?>" data-wh-pop title="บันทึกติดตามลูกค้า"><i class="fa fa-phone" aria-hidden="true"></i></a>
          <a class="mn-wh-btn" href="update_wait_hardware?trp_id=<?php echo $c['trp_id']; ?>">รับเครื่อง</a>
        </div>
      </section>
      <?php } ?>
    </div>
  </div>
  <script type="text/javascript">
  // แท็บ + ค้นหา (กรองในหน้า) | ไอคอนนัดรับ/ติดตาม เปิดหน้าต่างเล็กแบบเดิม
  (function () {
    var tab = 'all';
    function filter() {
      var q = String(document.getElementById('mn_wh_q').value || '').trim().toLowerCase();
      var n = 0;
      Array.prototype.forEach.call(document.querySelectorAll('.mn-wh-card'), function (c) {
        var ok = tab === 'all' || (tab === 'follow' ? c.getAttribute('data-follow') === '1' : c.getAttribute('data-pick') === tab);
        ok = ok && (!q || c.getAttribute('data-q').indexOf(q) >= 0);
        c.hidden = !ok;
        if (ok) { n++; }
      });
      document.getElementById('mn_wh_none').hidden = n > 0 || !document.querySelector('.mn-wh-card');
    }
    document.addEventListener('click', function (ev) {
      var t = ev.target.closest('[data-wh-tab]');
      if (t) {
        tab = t.getAttribute('data-wh-tab');
        Array.prototype.forEach.call(document.querySelectorAll('[data-wh-tab]'), function (b) { b.classList.toggle('is-on', b === t); });
        filter();
        return;
      }
      var p = ev.target.closest('[data-wh-pop]');
      if (p) {
        ev.preventDefault();
        window.open(p.href, 'targetWindow', 'toolbar=no, location=no, status=no, menubar=no, scrollbars=yes, resizable=yes, width=800, height=550');
      }
    });
    document.getElementById('mn_wh_q').addEventListener('input', filter);
    var fitTop = function () {
      var h = document.querySelector('.header');
      var c = document.querySelector('.mn-status-wait-hardware-page .content');
      if (h && c) { c.style.setProperty('padding-top', (h.offsetHeight + 16) + 'px', 'important'); }
    };
    fitTop();
    window.addEventListener('resize', fitTop);
  })();
  </script>
</body>
</html>
