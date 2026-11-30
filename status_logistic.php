<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * หน้า «รอส่งพัสดุ» — 2 การ์ด: เครื่องซ่อม (ส่งคืนลูกค้า transac_repair) | เครื่องสำรอง (ส่งให้ลูกค้า transac_spare)
 * แต่ละแถวแสดง บริษัท / รุ่นสินค้า / หมายเลขสินค้า กดแถว = หน้าต่างบันทึกส่ง (js/status_logistic-page.js)
 *  - ค่ายขนส่ง (จำเจ้าที่ใช้ล่าสุด) + หมายเลขพัสดุ | วันที่ = วันนี้ ผู้บันทึก = คนที่ล็อกอิน (ไม่ต้องกรอก)
 *  - เครื่องซ่อมงานอนุมัติซ่อม: เลือกประกันงานซ่อมในหน้าต่าง (ค่าเริ่มจากหน้าตั้งค่า) บันทึกผ่าน repair_warranty ก่อนส่ง
 *  - เครื่องสำรอง: เปลี่ยนเครื่องที่จะส่งได้ในหน้าต่าง (update_change_spare)
 * ?view=history ประวัติการส่ง ค่าเริ่มต้นเดือนปัจจุบัน เลือกช่วงวันที่ได้ (from / to)
 *
 * Flow:
 * bootstrap DB + legacy helper → เตรียมข้อมูล → (history) ดึงประวัติ → ปิด connect → render
 * บันทึกผ่าน `update_logistic` / `update_logistic_repair` (GET) เหมือนเดิม
 */

date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/includes/require_auth.php';
header('Content-type: text/html; charset=utf-8');
require_once __DIR__ . '/includes/bootstrap_status_logistic_page.php';
require_once __DIR__ . '/includes/status_logistic_helpers.php';
require_once __DIR__ . '/includes/spare_flow_helpers.php';
require_once __DIR__ . '/includes/repair_warranty_helpers.php';

$rows_spare_pending = maintenance_status_logistic_fetch_spare_pending_rows($connect);
$rows_repair_return = maintenance_status_logistic_fetch_repair_return_rows($connect);
// ประกันงานซ่อมที่บันทึกแล้ว (งานอนุมัติซ่อมต้องบันทึกก่อนส่งคืน)
$rw_map = mn_rw_current_many($connect, array_map(function ($r) { return isset($r['trp_id']) ? $r['trp_id'] : 0; }, $rows_repair_return));
list($rw_choices, $rw_default) = mn_rw_choices($connect);
// เหตุผลที่ไม่อนุมัติซ่อม (บันทึกจากหน้ารออนุมัติ)
require_once __DIR__ . '/includes/firm_reason_helpers.php';
$fr_map = mn_fr_many($connect, array_map(function ($r) { return isset($r['trp_id']) ? $r['trp_id'] : 0; }, $rows_repair_return));

$h = 'maintenance_status_logistic_h';
$row = 'maintenance_status_logistic_row';

/** transac ของใบงาน → ข้อมูลที่การ์ดใช้ (ลูกค้า ผู้ติดต่อ ที่อยู่ ใบปะหน้า) */
$mn_sl_ts = function ($ts_id) use ($connect, $row) {
    $ts_id = (int) $ts_id;
    if ($ts_id < 1) { return null; }
    $exe = maintenance_db_odbc_exec($connect, 'SELECT * FROM transac WHERE ts_id = ' . $ts_id);
    $ts = $exe ? maintenance_db_odbc_fetch_array($exe) : null;
    if (!is_array($ts) || (int) $row($ts, 'ts_id', 0) < 1) { return null; }
    $eu = trim((string) $row($ts, 'ts_enduser_com'));
    $sec = trim((string) $row($ts, 'ts_security_com'));
    // ข้อมูลเก่าบางใบใส่ "-" แทนช่องว่าง
    $eu_show = preg_match('/^[-\s]*$/u', $eu) ? '' : $eu;
    $sec_show = preg_match('/^[-\s]*$/u', $sec) ? '' : $sec;
    return array(
        'ts_id' => (int) $row($ts, 'ts_id', 0),
        'mtn' => trim((string) $row($ts, 'ts_mtn_number')),
        'customer' => $eu_show !== '' ? $eu_show : $sec_show,
        'security' => $eu_show !== '' ? $sec_show : '',
        'contact' => trim($row($ts, 'ts_report_name') . ' ' . $row($ts, 'ts_report_tel')),
        'report_name' => trim((string) $row($ts, 'ts_report_name')),
        'report_tel' => trim((string) $row($ts, 'ts_report_tel')),
        'address' => trim((string) $row($ts, 'ts_address')),
        'address_raw' => (string) $row($ts, 'ts_address'),
        'receiver' => (string) $row($ts, 'ts_user_recive'),
    );
};

$cards = array();
foreach ($rows_spare_pending as $r) {
    $ts_id = (int) $row($r, 'trp_ts_id', 0);
    if ($ts_id < 1) { $ts_id = (int) $row($r, 'tsp_ts_id', 0); }
    $ts = $mn_sl_ts($ts_id);
    if (!$ts) { continue; }
    $product = (string) $row($r, 'tsp_product');
    $cards[] = array('kind' => 'spare', 'id' => (int) $row($r, 'tsp_id', 0), 'trp_id' => (int) $row($r, 'tsp_trp_id', 0),
        'tsp_ts_id' => (int) $row($r, 'tsp_ts_id', 0), 'product' => $product, 'sn' => (string) $row($r, 'tsp_sn'),
        'tracking' => (string) $row($r, 'tsp_tracking'), 'note' => trim((string) $row($r, 'trp_row_comment')),
        'badge' => mn_spare_resend_badge($connect, (int) $row($r, 'tsp_id', 0)),
        'spare_opts' => maintenance_status_logistic_spare_blank_options($connect, $product), 'ts' => $ts);
}
foreach ($rows_repair_return as $r) {
    $ts = $mn_sl_ts((int) $row($r, 'trp_ts_id', 0));
    if (!$ts) { continue; }
    $trp_id = (int) $row($r, 'trp_id', 0);
    $need = mn_rw_required(maintenance_flow_db_text_to_utf8((string) $row($r, 'trp_status_firmma')));
    $cur = isset($rw_map[$trp_id]) ? $rw_map[$trp_id] : null;
    $parts = array();
    if ($need && !$cur) {
        $job = mn_rw_job($connect, $trp_id);
        foreach ($job ? $job['items'] : array() as $it) { if (trim((string) $it['name']) !== '') { $parts[] = (string) $it['name']; } }
    }
    // อนุมัติซ่อมไหม + สรุปบรรทัดเดียว (แบบ 1): อนุมัติ = ซ่อมอะไร ราคา วันที่ | ไม่อนุมัติ = เหตุผล ราคาที่เสนอ ส่งคืนสภาพเดิม
    $u8 = function ($k) use ($row, $r) { return trim(maintenance_flow_db_text_to_utf8((string) $row($r, $k))); };
    $firm = $u8('trp_status_firmma');
    $fixed = array();
    for ($pi = 1; $pi <= 10; $pi++) { $pv = $u8('trp_repair_no' . $pi); if ($pv !== '' && $pv !== '-') { $fixed[] = $pv; } }
    $price = $u8('trp_qv_price');
    $price = preg_match('/[1-9]/', $price) ? $price . ' บาท' : '';
    $fdate = substr($u8('trp_firm_qv_date'), 0, 10);
    $fdate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fdate) && $fdate !== '0000-00-00' ? date('d/m/Y', strtotime($fdate)) : '';
    $firm_sum = '';
    if ($firm === 'อนุมัติซ่อม') {
        $firm_sum = implode(' | ', array_filter(array($fixed ? 'ซ่อมแล้ว: ' . implode(', ', $fixed) : 'ซ่อมแล้ว', $price, $fdate !== '' ? 'อนุมัติ ' . $fdate : '')));
    } elseif ($firm === 'ไม่อนุมัติซ่อม') {
        $why = isset($fr_map[$trp_id]) ? $fr_map[$trp_id] : $u8('trp_backup');
        $firm_sum = implode(' | ', array_filter(array('เหตุผล: ' . ($why !== '' ? $why : 'ไม่ได้บันทึก'),
            $price !== '' ? 'เสนอ ' . $price . ($fixed ? ' (' . implode(', ', $fixed) . ')' : '') : '', 'ส่งคืนสภาพเดิม')));
    }
    $cards[] = array('kind' => 'repair', 'id' => $trp_id, 'product' => (string) $row($r, 'trp_product'), 'sn' => (string) $row($r, 'trp_sn'),
        'tracking' => (string) $row($r, 'trp_tracking'), 'note' => trim((string) $row($r, 'trp_other_comment')),
        'rw_need' => $need, 'rw_cur' => $cur, 'rw_parts' => $parts, 'ts' => $ts, 'firm' => $firm, 'firm_sum' => $firm_sum);
}
$n_spare = count(array_filter($cards, function ($c) { return $c['kind'] === 'spare'; }));
$n_repair = count($cards) - $n_spare;
$recorder = (string) $mn_logistic_recorder_value;

// ประวัติการส่ง (?view=history&from=&to=) — ค่าเริ่มต้นเดือนปัจจุบัน
$view = isset($_GET['view']) && $_GET['view'] === 'history' ? 'history' : 'queue';
$valid_d = function ($d) { return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4)); };
$hist_from = isset($_GET['from']) && $valid_d($_GET['from']) ? $_GET['from'] : date('Y-m-01');
$hist_to = isset($_GET['to']) && $valid_d($_GET['to']) ? $_GET['to'] : date('Y-m-t');
if ($hist_from > $hist_to) { list($hist_from, $hist_to) = array($hist_to, $hist_from); }
$history = array();
$track_urls = array();
if ($view === 'history') {
    $history = maintenance_status_logistic_fetch_sent_history($connect, $hist_from, $hist_to);
    require_once __DIR__ . '/includes/logistics_helpers.php';
    $track_urls = maintenance_logistics_safe_fetch_tracking_url_map($connect);
}
maintenance_db_odbc_close($connect);

// ข้อมูลที่หน้าต่างบันทึกใช้ (ต่อรายการ) — ส่งเป็น JSON ไม่ต้องฝังใน attribute
$sl_items = array();
foreach ($cards as $c) {
    $ts = $c['ts'];
    $dl = maintenance_status_logistic_card_delivery($ts);
    $it = array(
        'kind' => $c['kind'], 'id' => (int) $c['id'], 'ts_id' => (int) $ts['ts_id'], 'mtn' => $ts['mtn'],
        'customer' => $ts['customer'] !== '' ? $ts['customer'] : 'ไม่ระบุลูกค้า', 'security' => $ts['security'],
        'product' => $c['product'], 'sn' => $c['sn'], 'note' => $c['note'], 'tracking' => trim((string) $c['tracking']),
        'rname' => $dl['recipient_name'], 'rtel' => $dl['recipient_tel'], 'addr' => $dl['address'], 'addr_raw' => $ts['address_raw'],
    );
    if ($c['kind'] === 'spare') {
        $it['trp'] = (int) $c['trp_id'];
        $it['tsp_ts'] = (int) $c['tsp_ts_id'];
        $it['opts'] = array_values(array_map(function ($o) { return (string) $o['sn']; }, $c['spare_opts']));
        $it['badge'] = trim(strip_tags((string) $c['badge']));
    } else {
        $it['firm'] = $c['firm'];
        $it['firm_sum'] = $c['firm_sum'];
        // ประกันงานซ่อม: done = บันทึกแล้ว | pick = เลือกในหน้าต่าง | need = ต้องเปิดหน้าต่างประกันเอง (ไม่พบอะไหล่) | '' = ไม่ต้อง
        $it['rw'] = '';
        if ($c['rw_cur']) {
            $m = (int) $c['rw_cur']['rw_months'];
            $it['rw'] = 'done';
            $it['rw_label'] = $m > 0 ? 'ประกัน ' . mn_rw_months_label($m) : 'ไม่ให้ประกัน';
        } elseif ($c['rw_need']) {
            $it['rw'] = $c['rw_parts'] ? 'pick' : 'need';
            $it['rw_parts'] = $c['rw_parts'];
        }
    }
    $sl_items[] = $it;
}
$rw_opts = array();
foreach ($rw_choices as $m) { $rw_opts[] = array('m' => (int) $m, 'label' => 'ประกัน ' . mn_rw_months_label($m)); }
$sl_cfg = array('items' => $sl_items, 'carriers' => array_values($mn_status_logistics_list), 'rw' => $rw_opts, 'rwDefault' => (int) $rw_default,
    'recorder' => $recorder, 'today' => date('Y-m-d'), 'todayTh' => date('d/m/Y'));

$sections = array(
    'repair' => array('เครื่องซ่อม', 'ส่งคืนลูกค้า', 'fa-wrench'),
    'spare' => array('เครื่องสำรอง', 'ส่งให้ลูกค้าใช้ระหว่างซ่อม', 'fa-exchange'),
);
$dmy = function ($d) { $t = strtotime((string) $d); return $t ? date('d/m/Y', $t) : (string) $d; };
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
<link rel="stylesheet" href="css/mn-page-status-logistic.css?v=<?php echo filemtime(__DIR__ . '/css/mn-page-status-logistic.css'); ?>" />
<link rel="stylesheet" href="css/mn-repair-warranty.css?v=<?php echo filemtime(__DIR__ . '/css/mn-repair-warranty.css'); ?>" />
<?php
$mnModalAssetPrefix = '';
require_once __DIR__ . '/includes/mn_modal_assets.php';
?>
<title><?php echo $view === 'history' ? 'ประวัติการส่งพัสดุ' : 'รอส่งพัสดุ'; ?></title>
<script type="text/javascript" src="js/jquery-3.5.1.min.js"></script>
<script type="text/javascript" src="js/mn-transac-address.js"></script>
<script type="text/javascript" src="js/mn-repair-warranty.js?v=<?php echo filemtime(__DIR__ . '/js/mn-repair-warranty.js'); ?>"></script>
<script type="text/javascript">window.MN_SL = <?php echo json_encode($sl_cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
<script type="text/javascript" src="js/status_logistic-page.js?v=<?php echo filemtime(__DIR__ . '/js/status_logistic-page.js'); ?>" defer></script>
</head>
<body class="mn-addjob-page mn-status-logistic-page">
  <div class="header">
    <?php
    $page = 'status_logistic';
    require_once __DIR__ . '/includes/title-h.php';
    ?>
    <div class="progress-container">
      <div class="progress-bar" id="myBar"></div>
    </div>
  </div>
  <div class="content mn-workspace">
    <div class="mn-sl" id="mn_sl">
<?php if ($view === 'queue') { ?>
      <div class="mn-sl-top">
        <h1 class="mn-sl-h1"><i class="fa fa-truck" aria-hidden="true"></i> รอส่งพัสดุ <span><?php echo count($cards); ?></span></h1>
        <input type="search" class="mn-sl-search" id="mn_sl_q" placeholder="ค้นบริษัท รุ่น S/N เลขงาน" autocomplete="off" />
        <a class="mn-sl-histbtn" href="status_logistic?view=history"><i class="fa fa-history" aria-hidden="true"></i> ประวัติการส่ง</a>
      </div>

      <div class="mn-sl-cols">
        <?php foreach ($sections as $kind => $sec) {
            $list = array();
            foreach ($sl_items as $i => $it) { if ($it['kind'] === $kind) { $list[$i] = $it; } }
            ?>
        <section class="mn-sl-box is-<?php echo $kind; ?>" data-box="<?php echo $kind; ?>">
          <header class="mn-sl-box__head">
            <span class="mn-sl-box__ic"><i class="fa <?php echo $sec[2]; ?>" aria-hidden="true"></i></span>
            <span class="mn-sl-box__t"><b><?php echo $h($sec[0]); ?></b><small><?php echo $h($sec[1]); ?></small></span>
            <span class="mn-sl-box__n" data-count><?php echo count($list); ?></span>
          </header>
          <div class="mn-sl-row is-head" aria-hidden="true"><span>บริษัท</span><span>รุ่นสินค้า</span><span>หมายเลขสินค้า</span></div>
          <ul class="mn-sl-list">
            <?php foreach ($list as $i => $it) {
                $q = mb_strtolower(implode(' ', array($it['customer'], $it['security'], $it['mtn'], $it['product'], $it['sn'], $it['rname'])), 'UTF-8');
                ?>
            <li>
              <button type="button" class="mn-sl-row" data-sl-open="<?php echo (int) $i; ?>" data-q="<?php echo $h($q); ?>">
                <span class="mn-sl-co"><b><?php echo $h($it['customer']); ?></b><small><?php echo $h($it['mtn']); ?><?php
                    if ($kind === 'repair' && $it['firm'] !== '') { echo ' <em class="' . ($it['firm'] === 'อนุมัติซ่อม' ? 'is-yes' : 'is-no') . '">' . $h($it['firm'] === 'อนุมัติซ่อม' ? 'อนุมัติซ่อม' : 'ไม่อนุมัติ') . '</em>'; }
                    if ($kind === 'spare' && $it['badge'] !== '') { echo ' <em class="is-warn">' . $h($it['badge']) . '</em>'; }
                    if ($it['note'] !== '') { echo ' <i class="fa fa-comment-o" title="มีหมายเหตุ"></i>'; } ?></small></span>
                <span class="mn-sl-pd"><?php echo $h($it['product']); ?></span>
                <span class="mn-sl-sn"><?php echo $h($it['sn'] !== '' ? $it['sn'] : '-'); ?></span>
                <i class="fa fa-angle-right mn-sl-go" aria-hidden="true"></i>
              </button>
            </li>
            <?php } ?>
          </ul>
          <p class="mn-sl-empty"<?php echo $list ? ' hidden' : ''; ?> data-empty><i class="fa fa-check-circle" aria-hidden="true"></i> <?php echo $list ? 'ไม่พบรายการที่ค้น' : 'ไม่มี' . $h($sec[0]) . 'รอส่ง'; ?></p>
        </section>
        <?php } ?>
      </div>
<?php } else { ?>
      <div class="mn-sl-top">
        <a class="mn-sl-back" href="status_logistic"><i class="fa fa-angle-left" aria-hidden="true"></i> รอส่งพัสดุ</a>
        <h1 class="mn-sl-h1"><i class="fa fa-history" aria-hidden="true"></i> ประวัติการส่งพัสดุ <span><?php echo count($history); ?></span></h1>
      </div>
      <form class="mn-sl-range" method="get" action="status_logistic">
        <input type="hidden" name="view" value="history" />
        <label>ตั้งแต่ <input type="date" name="from" value="<?php echo $h($hist_from); ?>" /></label>
        <label>ถึง <input type="date" name="to" value="<?php echo $h($hist_to); ?>" /></label>
        <button type="submit" class="mn-sl-btn">ดู</button>
        <span class="mn-sl-quick">
          <?php
          $quick = array(
              'เดือนนี้' => array(date('Y-m-01'), date('Y-m-t')),
              'เดือนก่อน' => array(date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))),
              '7 วันล่าสุด' => array(date('Y-m-d', strtotime('-6 days')), date('Y-m-d')),
              '3 เดือน' => array(date('Y-m-01', strtotime('first day of -2 months')), date('Y-m-t')),
          );
          foreach ($quick as $ql => $qr) { ?>
          <a class="<?php echo $qr[0] === $hist_from && $qr[1] === $hist_to ? 'is-on' : ''; ?>" href="status_logistic?view=history&amp;from=<?php echo $qr[0]; ?>&amp;to=<?php echo $qr[1]; ?>"><?php echo $h($ql); ?></a>
          <?php } ?>
        </span>
        <input type="search" class="mn-sl-search" id="mn_sl_hq" placeholder="ค้นในรายการนี้" autocomplete="off" />
      </form>
      <section class="mn-sl-box mn-sl-hist">
        <?php if (!$history) { ?>
        <p class="mn-sl-empty"><i class="fa fa-inbox" aria-hidden="true"></i> ไม่มีการส่งพัสดุช่วง <?php echo $h($dmy($hist_from)); ?> ถึง <?php echo $h($dmy($hist_to)); ?></p>
        <?php } else { ?>
        <div class="mn-sl-hrow is-head"><span>วันที่ส่ง</span><span>ประเภท</span><span>บริษัท</span><span>รุ่นสินค้า / หมายเลขสินค้า</span><span>ขนส่ง / เลขพัสดุ</span><span>ผู้บันทึก</span></div>
        <?php foreach ($history as $r) {
            $q = mb_strtolower(implode(' ', array($r['customer'], $r['mtn'], $r['product'], $r['sn'], $r['logistics'], $r['tracking'], $r['sendby'])), 'UTF-8');
            $url = isset($track_urls[$r['logistics']]) ? (string) $track_urls[$r['logistics']] : '';
            ?>
        <div class="mn-sl-hrow" data-q="<?php echo $h($q); ?>">
          <span><?php echo $h($dmy($r['date'])); ?></span>
          <span><em class="mn-sl-kind is-<?php echo $r['kind']; ?>"><?php echo $r['kind'] === 'spare' ? 'สำรอง' : 'ซ่อมคืน'; ?></em></span>
          <span class="mn-sl-co"><a href="detail_job?ts_id=<?php echo (int) $r['ts_id']; ?>" target="_blank" rel="noopener"><b><?php echo $h($r['customer'] !== '' ? $r['customer'] : '-'); ?></b></a><small><?php echo $h($r['mtn']); ?></small></span>
          <span class="mn-sl-co"><span><?php echo $h($r['product']); ?></span><small class="mn-sl-mono"><?php echo $h($r['sn']); ?></small></span>
          <span class="mn-sl-co"><span><?php echo $h($r['logistics'] !== '' ? $r['logistics'] : '-'); ?></span><?php if ($r['tracking'] !== '') { ?><button type="button" class="mn-sl-trk" data-trk="<?php echo $h($r['tracking']); ?>" data-url="<?php echo $h($url); ?>" title="คัดลอกเลขพัสดุ<?php echo $url !== '' ? ' และเปิดหน้าตรวจสถานะ' : ''; ?>"><?php echo $h($r['tracking']); ?> <i class="fa fa-<?php echo $url !== '' ? 'external-link' : 'clipboard'; ?>" aria-hidden="true"></i></button><?php } ?></span>
          <span><?php echo $h($r['sendby']); ?></span>
        </div>
        <?php } ?>
        <p class="mn-sl-empty" id="mn_sl_hnone" hidden>ไม่พบรายการที่ค้น</p>
        <?php } ?>
      </section>
<?php } ?>
    </div>
  </div>
</body>
</html>
