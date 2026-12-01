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
$track_count_by_trp = maintenance_wait_hardware_prefetch_tracking_count_by_trp_ids($connect, $trp_ids);
require_once __DIR__ . '/includes/job_media_helpers.php';
$media_by_trp = mn_jm_by_trps($connect, $trp_ids);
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
<script type="text/javascript" src="js/status_wait_hardware-mascot.js"></script>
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
    if ($pick_contact === '' && $pick_date === '') {
        $pick = array('ยังไม่นัดเข้ารับ', 'is-none');
        $pick_key = 'nopick';
    } elseif ($pick_date !== '') {
        $pick_day = maintenance_flow_format_date_th($pick_date);
        $pick = array('นัดรับ' . ($pick_log !== '' ? ' ' . $pick_log : '') . ' วันที่ ' . $pick_day, 'is-blue');
        $pick_key = 'pick';
    } else {
        $pick_day = maintenance_wait_hardware_pickup_due_from_contact($pick_contact);
        if ($pick_day !== '') {
            $pick = array('แจ้งเข้ารับ วันที่ ' . $pick_day, 'is-blue');
        } else {
            $pick = array('แจ้งเข้ารับแล้ว รอวันนัด', 'is-blue');
        }
        $pick_key = 'pick';
    }
    // ติดตามลูกค้า — กล่อง rail + แท็บ「ต้องติดตาม」
    $th = isset($track_by_trp[$trp_id]) ? $track_by_trp[$trp_id] : array();
    $due = $wh_ymd(isset($th['th_date_nextdue']) ? $th['th_date_nextdue'] : '');
    $tracked = $wh_ymd(isset($th['th_date_tracking']) ? $th['th_date_tracking'] : '');
    $track_count = isset($track_count_by_trp[$trp_id]) ? (int) $track_count_by_trp[$trp_id] : 0;
    $rail_track = maintenance_wait_hardware_rail_track_parts($track_count, $age, $due, $wh_today);
    $follow = null;
    if ($tracked !== '') {
        $track_days = max(0, (int) floor((strtotime($wh_today) - strtotime($tracked)) / 86400));
        $follow_txt = $track_days === 0 ? 'ติดตามแล้ว วันนี้' : 'ติดตามแล้ว ' . $track_days . ' วัน';
        $follow = array($follow_txt, $rail_track['tone']);
    }
    $is_follow = $due !== '' && $due <= $wh_today;
    $urgent = maintenance_wait_hardware_urgent_flags($days, $is_follow);
    $product = $wh_u8($r, 'trp_product');
    $sn = $wh_u8($r, 'trp_sn');
    $mtn = $wh_u8($r, 'ts_mtn_number');
    $machine_age = maintenance_wait_hardware_machine_age_text($r, $wh_u8, $wh_ymd);
    $wh_cards[] = array('trp_id' => $trp_id, 'ts_id' => $ts_id, 'mtn' => $mtn, 'customer' => $eu !== '' ? $eu : $sec, 'security' => $eu !== '' ? $sec : '',
        'contact' => trim($wh_u8($r, 'ts_report_name') . ' ' . $wh_u8($r, 'ts_report_tel')), 'product' => $product, 'sn' => $sn,
        'machine_age' => $machine_age,
        'inform' => $wh_u8($r, 'trp_repair_inform'), 'report_name' => $wh_u8($r, 'ts_report_name'), 'report_tel' => $wh_u8($r, 'ts_report_tel'), 'receiver' => $wh_u8($r, 'ts_user_recive'), 'days' => $days, 'age' => $age, 'tone' => $tone,
        'spare' => $sp ? trim(maintenance_flow_db_text_to_utf8(isset($sp['tsp_sn']) ? $sp['tsp_sn'] : '')) : '',
        'spare_product' => $sp ? trim(maintenance_flow_db_text_to_utf8(isset($sp['tsp_product']) ? $sp['tsp_product'] : '')) : '',
        'has_spare' => $sp ? true : false,
        'tsp_id' => isset($sp['tsp_id']) ? (int) $sp['tsp_id'] : 0,
        'pick' => $pick, 'pick_key' => $pick_key, 'follow' => $follow, 'is_follow' => $is_follow,
        'is_wait_long' => $urgent['is_wait_long'], 'is_urgent' => $urgent['is_urgent'],
        'rail_track' => $rail_track, 'track_count' => $track_count,
        'th_title' => maintenance_wait_hardware_tracking_title_attr($th),
        'q' => mb_strtolower(implode(' ', array($eu, $sec, $mtn, $product, $sn, $wh_u8($r, 'ts_report_name'))), 'UTF-8'));
    $wh_count['all']++;
    $wh_count[$pick_key]++;
    if ($urgent['is_urgent']) { $wh_count['follow']++; }
}
// รอนานสุดขึ้นก่อน
usort($wh_cards, function ($a, $b) { return $b['days'] - $a['days']; });
$wh_urgent_dock = array();
foreach ($wh_cards as $wc) {
    if (empty($wc['is_urgent'])) {
        continue;
    }
    $wh_urgent_dock[] = $wc;
}
$wh_urgent_dock_n = count($wh_urgent_dock);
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
          $wh_recv = $c['receiver'] !== '' && $c['receiver'] !== '-' ? $c['receiver'] : '';
          $wh_report = trim($c['report_name']);
          $wh_media = isset($media_by_trp[$c['trp_id']]) ? $media_by_trp[$c['trp_id']] : array();
          ?>
      <section class="mn-wh-card" id="wh-card-<?php echo (int) $c['trp_id']; ?>" data-pick="<?php echo $c['pick_key']; ?>" data-follow="<?php echo $c['is_follow'] ? '1' : '0'; ?>" data-urgent="<?php echo $c['is_urgent'] ? '1' : '0'; ?>" data-q="<?php echo $wh_h($c['q']); ?>" data-wh-href="update_wait_hardware?trp_id=<?php echo (int) $c['trp_id']; ?>" tabindex="0" role="link" title="กดเพื่อรับเครื่อง">
        <div class="mn-wh-rail">
          <div class="mn-wh-rail-track <?php echo $c['rail_track']['tone']; ?>" title="การติดตามและระยะรอเครื่อง">
            <span class="mn-wh-rail-track__l1"><?php echo $wh_h($c['rail_track']['line1']); ?></span>
            <span class="mn-wh-rail-track__l2">
              <span class="mn-wh-rail-track__l2-label"><?php echo $wh_h($c['rail_track']['line2_label']); ?></span>
              <?php if ($c['rail_track']['line2_age'] !== '') { ?>
              <span class="mn-wh-rail-track__l2-age"><?php echo $wh_h($c['rail_track']['line2_age']); ?></span>
              <?php } ?>
            </span>
          </div>
        </div>
        <div class="mn-wh-info">
          <div class="mn-wh-title">
            <?php echo maintenance_wait_hardware_card_media_slot_html($wh_media); ?>
            <div class="mn-wh-title-main">
              <a class="mn-wh-cust" href="detail_job?ts_id=<?php echo $c['ts_id']; ?>" target="_blank" rel="noopener"><b><?php echo $wh_h($c['customer'] !== '' ? $c['customer'] : 'ไม่ระบุลูกค้า'); ?></b></a>
              <?php if ($c['product'] !== '' && $c['product'] !== '-') { ?>
              <div class="mn-wh-spec mn-wh-spec--prod"><span class="mn-wh-spec__lbl">รุ่นสินค้า :</span> <span class="mn-wh-spec__val"><?php echo $wh_h($c['product']); ?></span></div>
              <?php } ?>
              <?php if ($c['sn'] !== '' && $c['sn'] !== '-') { ?>
              <div class="mn-wh-spec mn-wh-spec--sn"><span class="mn-wh-spec__lbl">หมายเลขเครื่อง :</span> <span class="mn-wh-spec__val mn-wh-sn"><?php echo $wh_h($c['sn']); ?></span></div>
              <?php } ?>
              <div class="mn-wh-line" title="<?php echo $wh_h($c['inform']); ?>"><span class="mn-wh-line__lbl">อาการที่แจ้ง :</span> <span class="mn-wh-line__txt"><?php echo $wh_h($c['inform'] !== '' ? $c['inform'] : '-'); ?></span></div>
              <div class="mn-wh-line mn-wh-line--report" title="<?php echo $wh_h($wh_report); ?>"><span class="mn-wh-line__lbl">ผู้แจ้งส่งซ่อม :</span> <span class="mn-wh-line__txt"><?php echo $wh_h($wh_report !== '' ? $wh_report : '-'); ?></span></div>
            </div>
            <span class="mn-wh-head-right">
              <?php if ($wh_recv !== '') { ?>
              <span class="mn-wh-recv-badge" title="ผู้รับเรื่อง"><span class="mn-wh-recv-badge__lbl">ผู้รับเรื่อง :</span> <span class="mn-wh-recv-badge__name"><?php echo $wh_h($wh_recv); ?></span></span>
              <?php } ?>
              <?php if ($c['has_spare']) {
                  $wh_spare_tip = 'เครื่องสำรอง';
                  if ($c['spare_product'] !== '') {
                      $wh_spare_tip .= ' · ' . $c['spare_product'];
                  }
                  $wh_spare_sn = $c['spare'] !== '' ? $c['spare'] : '—';
                  ?>
              <span class="mn-wh-spare-row" title="<?php echo $wh_h($wh_spare_tip); ?>"><span class="mn-wh-spare-row__lbl">เครื่องสำรอง :</span> <span class="mn-wh-chip is-spare"><span class="mn-wh-chip__spare"><?php echo $wh_h($wh_spare_sn); ?></span></span></span>
              <?php } ?>
              <?php if ($c['pick_key'] !== 'nopick') { ?>
              <span class="mn-wh-pick-tag"><span class="mn-wh-tag <?php echo $c['pick'][1]; ?>"><?php echo $wh_h($c['pick'][0]); ?></span></span>
              <?php } ?>
              <?php if ($c['machine_age'] !== '') { ?>
              <span class="mn-wh-mach-age" title="อายุเครื่อง">อายุเครื่อง <?php echo $wh_h($c['machine_age']); ?></span>
              <?php } ?>
            </span>
          </div>
        </div>
        <div class="mn-wh-acts">
          <a class="mn-wh-ic mn-wh-ic--solid mn-wh-act-pickup" href="pickup_wait_hardware?trp_id=<?php echo $c['trp_id']; ?>" data-wh-pop title="นัดเข้ารับพัสดุ"><i class="fa fa-truck" aria-hidden="true"></i></a>
          <a class="mn-wh-ic mn-wh-ic--solid mn-wh-act-track" href="<?php echo $wh_h($track_url); ?>" data-wh-pop title="<?php echo $c['follow'] ? $wh_h($c['th_title']) : 'บันทึกติดตามลูกค้า'; ?>"><i class="fa fa-phone" aria-hidden="true"></i></a>
        </div>
      </section>
      <?php } ?>
    </div>
  </div>
  <?php if ($wh_urgent_dock_n > 0) { ?>
  <aside class="mn-wh-dock" id="mn_wh_urgent_dock" role="complementary" aria-labelledby="mn_wh_dock_title">
    <div class="mn-wh-dock__mascot-rail" aria-hidden="true">
      <span class="mn-wh-dock__mascot">
        <svg class="mn-wh-dock__mascot-svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 56 62" width="56" height="62" role="presentation" focusable="false">
          <g class="mn-wh-dock__mascot-root">
            <ellipse class="mn-wh-dock__mascot-shadow" cx="28" cy="59.5" rx="13" ry="2.4" fill="rgba(0,0,0,0.16)"/>
            <g class="mn-wh-dock__mascot-pose">
              <g class="mn-wh-dock__mascot-leg mn-wh-dock__mascot-leg--l">
                <rect fill="#1e3a5f" x="20.5" y="43" width="6" height="13" rx="3"/>
                <ellipse fill="#0f172a" cx="22.6" cy="57" rx="4.4" ry="2.3"/>
              </g>
              <g class="mn-wh-dock__mascot-leg mn-wh-dock__mascot-leg--r">
                <rect fill="#1e3a5f" x="29.5" y="43" width="6" height="13" rx="3"/>
                <ellipse fill="#0f172a" cx="33.4" cy="57" rx="4.4" ry="2.3"/>
              </g>
              <g class="mn-wh-dock__mascot-torso">
                <path fill="#2563eb" d="M16 31h24v15c0 4-2.5 7-12 7s-12-3-12-7V31z"/>
                <path fill="#1d4ed8" d="M16 31h24v5H16z"/>
                <rect fill="#fff" opacity="0.35" x="22" y="35" width="12" height="2" rx="1"/>
              </g>
              <g class="mn-wh-dock__mascot-head">
                <circle fill="#ffedd5" cx="28" cy="22" r="11"/>
                <path fill="none" stroke="#0f172a" stroke-width="2.2" stroke-linecap="round" d="M14 20c2-6 10-9 14-9s12 3 14 9"/>
                <ellipse fill="#334155" cx="18" cy="24" rx="3.2" ry="4"/>
                <ellipse fill="#334155" cx="38" cy="24" rx="3.2" ry="4"/>
                <path fill="#475569" d="M35 25c3 2 4 5 2 7l-2-1c1-1 0-2-1-3"/>
                <circle class="mn-wh-dock__mascot-eye mn-wh-dock__mascot-eye--l" fill="#1e293b" cx="24" cy="21" r="1.5"/>
                <circle class="mn-wh-dock__mascot-eye mn-wh-dock__mascot-eye--r" fill="#1e293b" cx="32" cy="21" r="1.5"/>
                <path class="mn-wh-dock__mascot-mouth" fill="#c2410c" d="M25 26.5h6v1.4c0 1.2-1.2 2.2-3 2.2s-3-1-3-2.2z"/>
                <g class="mn-wh-dock__mascot-bubble">
                  <ellipse fill="#fff" cx="12" cy="14" rx="9" ry="7"/>
                  <ellipse fill="none" stroke="#94a3b8" stroke-width="1" cx="12" cy="14" rx="9" ry="7"/>
                  <circle fill="#64748b" cx="9" cy="14" r="1.2"/>
                  <circle fill="#64748b" cx="12" cy="14" r="1.2"/>
                  <circle fill="#64748b" cx="15" cy="14" r="1.2"/>
                </g>
              </g>
              <g class="mn-wh-dock__mascot-arm mn-wh-dock__mascot-arm--l">
                <line stroke="#1d4ed8" stroke-width="5.6" stroke-linecap="round" x1="19" y1="34" x2="14.6" y2="42.4"/>
                <circle fill="#ffedd5" cx="14.2" cy="43.4" r="2.7"/>
              </g>
              <g class="mn-wh-dock__mascot-arm mn-wh-dock__mascot-arm--r">
                <line stroke="#1d4ed8" stroke-width="5.6" stroke-linecap="round" x1="37" y1="34" x2="42.6" y2="30.4"/>
                <rect class="mn-wh-dock__mascot-phone" fill="#0f172a" x="41.2" y="19" width="6.6" height="11" rx="1.6"/>
                <rect fill="#38bdf8" x="42.4" y="20.4" width="4.2" height="7" rx="0.8"/>
                <circle fill="#ffedd5" cx="43.6" cy="29.6" r="2.7"/>
              </g>
            </g>
          </g>
        </svg>
      </span>
    </div>
    <button type="button" class="mn-wh-dock__mini" id="mn_wh_dock_mini" aria-controls="mn_wh_dock_body" aria-expanded="false" title="เร่งติดตาม — รอรับเครื่อง (<?php echo (int) $wh_urgent_dock_n; ?> รายการ)" aria-label="เปิดการ์ดเร่งติดตาม — รอรับเครื่อง <?php echo (int) $wh_urgent_dock_n; ?> รายการ">
      <span class="mn-wh-dock__bubble"><span class="mn-wh-dock__bubble-num" data-wh-dock-count><?php echo (int) $wh_urgent_dock_n; ?></span></span>
    </button>
    <div class="mn-wh-dock__bar" id="mn_wh_dock_title" aria-controls="mn_wh_dock_body">
      <i class="fa fa-bell" aria-hidden="true"></i>
      <span class="mn-wh-dock__title">เร่งติดตาม — รอรับเครื่อง</span>
      <span class="mn-wh-dock__count" data-wh-dock-count><?php echo (int) $wh_urgent_dock_n; ?></span>
      <button type="button" class="mn-wh-dock__toggle" id="mn_wh_dock_chevron" aria-expanded="true" aria-controls="mn_wh_dock_body" aria-label="ยุบหรือขยายรายการ"><i class="fa fa-chevron-down" aria-hidden="true"></i></button>
    </div>
    <div class="mn-wh-dock__body" id="mn_wh_dock_body">
      <p class="mn-wh-dock__hint">กดชื่อรายการเพื่อเลื่อนไปที่การ์ดในรายการด้านบน</p>
      <ul class="mn-wh-dock__list">
        <?php foreach ($wh_urgent_dock as $uc) {
            $uc_cust = $uc['customer'] !== '' ? $uc['customer'] : 'ไม่ระบุลูกค้า';
            $uc_rep = trim($uc['report_name']);
            $uc_tel = trim(isset($uc['report_tel']) ? $uc['report_tel'] : '');
            if ($uc_rep !== '' && $uc_tel !== '' && !preg_match('/^[-\s]*$/u', $uc_tel)) {
                $uc_rep .= ' (' . $uc_tel . ')';
            }
            $uc_prod = trim($uc['product']);
            ?>
        <li class="mn-wh-dock__card">
          <button type="button" class="mn-wh-dock__item" data-wh-dock-goto="<?php echo (int) $uc['trp_id']; ?>">
            <span class="mn-wh-dock__row mn-wh-dock__row--co">
              <i class="fa fa-building" aria-hidden="true"></i>
              <span class="mn-wh-dock__txt"><?php echo $wh_h($uc_cust); ?></span>
            </span>
            <?php if ($uc_rep !== '' && $uc_rep !== '-') { ?>
            <span class="mn-wh-dock__row mn-wh-dock__row--rep">
              <i class="fa fa-user" aria-hidden="true"></i>
              <span class="mn-wh-dock__txt mn-wh-dock__txt--rep"><?php echo $wh_h($uc_rep); ?></span>
            </span>
            <?php } ?>
            <?php if ($uc_prod !== '' && $uc_prod !== '-') { ?>
            <span class="mn-wh-dock__row mn-wh-dock__row--prod">
              <i class="fa fa-cube" aria-hidden="true"></i>
              <span class="mn-wh-dock__txt mn-wh-dock__txt--prod"><?php echo $wh_h($uc_prod); ?></span>
            </span>
            <?php } ?>
            <div class="mn-wh-dock__meta">
              <?php if (!empty($uc['is_wait_long'])) { ?>
              <span class="mn-wh-dock__tag mn-wh-dock__tag--wait">รอส่งเครื่อง <?php echo (int) $uc['days']; ?> วัน</span>
              <?php } ?>
              <?php if (!empty($uc['is_follow'])) { ?>
              <span class="mn-wh-dock__tag mn-wh-dock__tag--due<?php echo $uc['rail_track']['tone'] === 'is-warn' ? ' is-today' : ''; ?>">ถึงกำหนดติดตาม</span>
              <?php } ?>
            </div>
          </button>
        </li>
        <?php } ?>
      </ul>
    </div>
    <footer class="mn-wh-dock__foot">
      <span class="mn-wh-dock__updated"><?php echo $wh_h(date('j/n/Y H:i')); ?></span>
      <button type="button" class="mn-wh-dock__foot-btn" id="mn_wh_dock_tab_follow">แท็บต้องติดตาม</button>
    </footer>
  </aside>
  <?php } ?>
  <div id="mn_wh_sheet_overlay" class="mn-wh-sheet-overlay" hidden aria-hidden="true">
    <div class="mn-wh-sheet-frost" role="dialog" aria-modal="true" aria-labelledby="mn_wh_sheet_title">
      <button type="button" class="mn-wh-sheet-frost__close" id="mn_wh_sheet_close" aria-label="ปิด"><i class="fa fa-times" aria-hidden="true"></i></button>
      <p id="mn_wh_sheet_title" class="mn-wh-sheet-frost__sr">ฟอร์ม</p>
      <iframe id="mn_wh_sheet_iframe" class="mn-wh-sheet-frost__frame" title="ฟอร์มบันทึก" src="about:blank"></iframe>
    </div>
  </div>
  <script type="text/javascript">
  // แท็บ + ค้นหา (กรองในหน้า) | ไอคอนนัดรับ/ติดตาม เปิด sheet P1 แทน window.open
  (function () {
    var tab = 'all';
    function filter() {
      var q = String(document.getElementById('mn_wh_q').value || '').trim().toLowerCase();
      var n = 0;
      Array.prototype.forEach.call(document.querySelectorAll('.mn-wh-card'), function (c) {
        var ok = tab === 'all' || (tab === 'follow' ? c.getAttribute('data-urgent') === '1' : c.getAttribute('data-pick') === tab);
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
        ev.stopPropagation();
        if (typeof window.mnWhSheetOpen === 'function') {
          window.mnWhSheetOpen(p.href, p.getAttribute('title') || '');
        } else {
          window.open(p.href, 'targetWindow', 'toolbar=no, location=no, status=no, menubar=no, scrollbars=yes, resizable=yes, width=800, height=550');
        }
        return;
      }
      var card = ev.target.closest('.mn-wh-card[data-wh-href]');
      if (card && !ev.target.closest('a, button, input, select, textarea')) {
        ev.preventDefault();
        var href = card.getAttribute('data-wh-href');
        if (typeof window.mnWhSheetOpen === 'function') {
          window.mnWhSheetOpen(href, card.getAttribute('title') || 'บันทึกรับเครื่อง');
        } else {
          window.location = href;
        }
      }
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key !== 'Enter' && ev.key !== ' ') { return; }
      var card = ev.target.closest('.mn-wh-card[data-wh-href]');
      if (!card || card !== document.activeElement) { return; }
      ev.preventDefault();
      var href = card.getAttribute('data-wh-href');
      if (typeof window.mnWhSheetOpen === 'function') {
        window.mnWhSheetOpen(href, card.getAttribute('title') || 'บันทึกรับเครื่อง');
      } else {
        window.location = href;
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
