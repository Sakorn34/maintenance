<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * หน้ารายการ «รอส่งพัสดุ» — เครื่องสำรองที่ต้องส่ง (transac_spare) + เครื่องซ่อมที่ต้องส่งคืน (transac_repair)
 * แบบ A1 การ์ดโล่ง: รายการละการ์ด กรอกขนส่ง/Tracking ได้ทันที (ไม่ต้องกดแก้ไขก่อน) กด "ส่งแล้ว" ครั้งเดียว
 *  - ขนส่งจำเจ้าที่ใช้ล่าสุด (localStorage) | ผู้บันทึก + วันที่ส่ง อยู่ข้างปุ่มส่งแล้ว
 *  - เครื่องซ่อมงานอนุมัติซ่อม: ช่องประกันงานซ่อม ค่าเริ่มจากหน้าตั้งค่า (3 เดือน) เลือกได้ถึง 2 ปี หรือไม่ให้ (ต้องมีเหตุผล)
 *    บันทึกประกันผ่าน repair_warranty (POST) ก่อน แล้วค่อยบันทึกการส่ง
 *
 * Flow:
 * bootstrap DB + legacy helper → เตรียมข้อมูลการ์ด → render
 * บันทึกผ่าน `update_logistic` / `update_logistic_repair` / `update_change_spare` (GET) เหมือนเดิม — js/status_logistic-page.js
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
    $send_address = (string) $row($ts, 'ts_address');
    if ($sec === '') { $send_address = strReplace($eu) . ' ' . $send_address; }
    $label = array('user_addr' => (string) $row($ts, 'ts_report_name'), 'tel_addr' => (string) $row($ts, 'ts_report_tel'),
        'send_address' => $send_address, 'site_addr' => $eu);
    return array(
        'ts_id' => (int) $row($ts, 'ts_id', 0),
        'mtn' => trim((string) $row($ts, 'ts_mtn_number')),
        'customer' => $eu_show !== '' ? $eu_show : $sec_show,
        'security' => $eu_show !== '' ? $sec_show : '',
        'contact' => trim($row($ts, 'ts_report_name') . ' ' . $row($ts, 'ts_report_tel')),
        'address' => trim((string) $row($ts, 'ts_address')),
        'address_raw' => (string) $row($ts, 'ts_address'),
        'receiver' => (string) $row($ts, 'ts_user_recive'),
        'print_q' => maintenance_status_logistic_print_label_query($label),
        'label' => $label,
    );
};

$cards = array();
$strLabel = '';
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
    $strLabel .= implode('$$', array($ts['label']['user_addr'], $ts['label']['tel_addr'], $ts['label']['send_address'], $ts['label']['site_addr'])) . '***';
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
    $strLabel .= implode('$$', array($ts['label']['user_addr'], $ts['label']['tel_addr'], $ts['label']['send_address'], $ts['label']['site_addr'])) . '***';
}
$n_spare = count(array_filter($cards, function ($c) { return $c['kind'] === 'spare'; }));
$n_repair = count($cards) - $n_spare;
$recorder = (string) $mn_logistic_recorder_value;
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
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
<title>รอส่งพัสดุ</title>
<script type="text/javascript" src="js/jquery-3.5.1.min.js"></script>
<script type="text/javascript" src="js/mn-transac-address.js"></script>
<script type="text/javascript" src="js/mn-repair-warranty.js?v=<?php echo filemtime(__DIR__ . '/js/mn-repair-warranty.js'); ?>"></script>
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
    <div class="mn-sl" id="mn_sl" data-recorder="<?php echo $h($recorder); ?>">
      <div class="mn-sl-top">
        <div class="mn-sl-tabs" role="tablist">
          <button type="button" class="mn-sl-tab is-on" data-sl-tab="all">ทั้งหมด <b><?php echo count($cards); ?></b></button>
          <button type="button" class="mn-sl-tab" data-sl-tab="spare"><span class="mn-sl-dot is-spare"></span>สำรอง <b><?php echo $n_spare; ?></b></button>
          <button type="button" class="mn-sl-tab" data-sl-tab="repair"><span class="mn-sl-dot is-repair"></span>ซ่อมคืน <b><?php echo $n_repair; ?></b></button>
        </div>
        <input type="search" class="mn-sl-search" id="mn_sl_q" placeholder="ค้นลูกค้า เลขงาน S/N" autocomplete="off" />
        <a class="mn-sl-ic" href="print_label_best?arrData=<?php echo rawurlencode($strLabel); ?>" target="_blank" title="ส่งออกข้อมูลเพื่อนำเข้าฟอร์มขนส่ง Best (Excel)"><i class="fa fa-file-excel-o" aria-hidden="true"></i></a>
      </div>

      <?php if (!$cards) { ?>
      <p class="mn-sl-empty"><i class="fa fa-check-circle" aria-hidden="true"></i> ไม่มีพัสดุรอส่ง</p>
      <?php } ?>
      <p class="mn-sl-empty" id="mn_sl_none" hidden>ไม่พบรายการที่ค้น</p>

      <?php foreach ($cards as $k => $c) {
          $ts = $c['ts'];
          $is_spare = $c['kind'] === 'spare';
          $search = mb_strtolower(implode(' ', array($ts['customer'], $ts['security'], $ts['mtn'], $c['product'], $c['sn'], $ts['contact'])), 'UTF-8');
          ?>
      <section class="mn-sl-card" data-kind="<?php echo $c['kind']; ?>" data-id="<?php echo (int) $c['id']; ?>" data-q="<?php echo $h($search); ?>"
        <?php if ($is_spare) { ?>data-trp="<?php echo (int) $c['trp_id']; ?>" data-ts="<?php echo (int) $c['tsp_ts_id']; ?>" data-product="<?php echo $h($c['product']); ?>" data-sn="<?php echo $h($c['sn']); ?>"<?php } ?>>
        <div class="mn-sl-card__head">
          <div class="mn-sl-card__info">
            <div class="mn-sl-card__title">
              <span class="mn-sl-dot <?php echo $is_spare ? 'is-spare' : 'is-repair'; ?>"></span>
              <a href="detail_job?ts_id=<?php echo (int) $ts['ts_id']; ?>" target="_blank" rel="noopener"><b><?php echo $h($ts['customer'] !== '' ? $ts['customer'] : 'ไม่ระบุลูกค้า'); ?></b></a>
              <span class="mn-sl-mu"><?php echo $is_spare ? 'สำรอง' : 'ซ่อมคืน'; ?><?php echo $ts['mtn'] !== '' ? ' | ' . $h($ts['mtn']) : ''; ?></span>
              <?php echo $is_spare ? $c['badge'] : ''; ?>
              <?php if (!$is_spare && $c['firm'] !== '') { ?><span class="mn-sl-ap <?php echo $c['firm'] === 'อนุมัติซ่อม' ? 'is-yes' : 'is-no'; ?>"><?php echo $h($c['firm']); ?></span><?php } ?>
            </div>
            <div class="mn-sl-line"><?php echo $h($c['product']); ?> <b class="mn-sl-sn"><?php echo $h($c['sn'] !== '' ? $c['sn'] : '-'); ?></b><?php if ($ts['security'] !== '') { ?> <span class="mn-sl-mu">| <?php echo $h($ts['security']); ?></span><?php } ?></div>
            <div class="mn-sl-line mn-sl-one" title="<?php echo $h($ts['address']); ?>"><?php echo $h($ts['address'] !== '' ? $ts['address'] : $ts['contact']); ?></div>
            <?php if (!$is_spare && $c['firm_sum'] !== '') { ?>
            <div class="mn-sl-firm <?php echo $c['firm'] === 'อนุมัติซ่อม' ? 'is-yes' : 'is-no'; ?>" title="<?php echo $h($c['firm_sum']); ?>"><i class="fa <?php echo $c['firm'] === 'อนุมัติซ่อม' ? 'fa-wrench' : 'fa-comment-o'; ?>" aria-hidden="true"></i> <?php echo $h($c['firm_sum']); ?></div>
            <?php } ?>
            <?php if ($c['note'] !== '') { ?><div class="mn-sl-note" hidden><i class="fa fa-comment-o" aria-hidden="true"></i> <?php echo $h($c['note']); ?></div><?php } ?>
            <?php if ($is_spare) { ?>
            <div class="mn-sl-swap" hidden>
              <select class="mn-sl-in" data-sl-swap>
                <option value="<?php echo $h($c['sn']); ?>"><?php echo $h($c['sn']); ?> (เดิม)</option>
                <?php foreach ($c['spare_opts'] as $opt) { ?><option value="<?php echo $h($opt['sn']); ?>"><?php echo $h($opt['sn']); ?></option><?php } ?>
              </select>
              <button type="button" class="mn-sl-btn is-sm" data-sl-act="swap-save">เปลี่ยน</button>
              <button type="button" class="mn-sl-btn is-sm is-ghost" data-sl-act="swap-cancel">ยกเลิก</button>
            </div>
            <?php } ?>
          </div>
          <div class="mn-sl-icons">
            <?php if ($c['note'] !== '') { ?><button type="button" class="mn-sl-ic has-dot" data-sl-act="note" title="หมายเหตุ: <?php echo $h($c['note']); ?>"><i class="fa fa-comment-o" aria-hidden="true"></i></button><?php } ?>
            <a class="mn-sl-ic" href="print_label_logistic?<?php echo $c['ts']['print_q']; ?>" target="_blank" title="พิมพ์ใบปะหน้า"><i class="fa fa-print" aria-hidden="true"></i></a>
            <button type="button" class="mn-sl-ic" data-sl-act="addr" data-ts-id="<?php echo (int) $ts['ts_id']; ?>" data-addr="<?php echo $h($ts['address_raw']); ?>" title="แก้ที่อยู่ส่ง"><i class="fa fa-map-marker" aria-hidden="true"></i></button>
            <?php if ($is_spare) { ?><button type="button" class="mn-sl-ic" data-sl-act="swap" title="เปลี่ยนเครื่องสำรองที่จะส่ง"><i class="fa fa-exchange" aria-hidden="true"></i></button><?php } ?>
          </div>
        </div>

        <div class="mn-sl-send">
          <?php if (!$is_spare && ($c['rw_need'] || $c['rw_cur'])) {
              $cur = $c['rw_cur'];
              if ($cur) { ?>
          <button type="button" class="mn-sl-rw is-done<?php echo $cur['rw_months'] < 1 ? ' is-none' : ''; ?>" data-rw-open="<?php echo (int) $c['id']; ?>" title="<?php echo $h(mn_rw_summary($cur)); ?> | กดเพื่อแก้"><i class="fa fa-shield" aria-hidden="true"></i> <?php echo $h($cur['rw_months'] > 0 ? 'ประกัน ' . mn_rw_months_label($cur['rw_months']) : 'ไม่ให้ประกัน'); ?></button>
          <?php } elseif ($c['rw_parts']) { ?>
          <label class="mn-sl-rw" title="ประกันงานซ่อม เฉพาะ: <?php echo $h(implode(', ', $c['rw_parts'])); ?>">
            <i class="fa fa-shield" aria-hidden="true"></i>
            <select data-sl-rw data-parts="<?php echo $h(json_encode($c['rw_parts'], JSON_UNESCAPED_UNICODE)); ?>">
              <?php foreach ($rw_choices as $m) { ?><option value="<?php echo (int) $m; ?>"<?php echo (int) $m === (int) $rw_default ? ' selected' : ''; ?>>ประกัน <?php echo $h(mn_rw_months_label($m)); ?></option><?php } ?>
              <option value="0">ไม่ให้ประกัน</option>
            </select>
          </label>
          <input type="text" class="mn-sl-in mn-sl-rw-why" data-sl-rw-why placeholder="เหตุผลที่ไม่ให้ประกัน" hidden />
          <?php } else { ?>
          <button type="button" class="mn-sl-rw is-need" data-rw-open="<?php echo (int) $c['id']; ?>" title="ไม่พบรายการอะไหล่ที่เปลี่ยน กดเพื่อบันทึกประกันเอง"><i class="fa fa-shield" aria-hidden="true"></i> บันทึกประกัน</button>
          <?php } } ?>
          <select class="mn-sl-in mn-sl-carrier" data-sl-carrier aria-label="ขนส่ง">
            <option value="">ขนส่ง</option>
            <?php foreach ($mn_status_logistics_list as $lg) { ?><option value="<?php echo $h($lg); ?>"><?php echo $h($lg); ?></option><?php } ?>
          </select>
          <input type="text" class="mn-sl-in mn-sl-track" data-sl-track placeholder="เลข Tracking" value="<?php echo $h($c['tracking']); ?>" autocomplete="off" />
          <span class="mn-sl-who"><i class="fa fa-user" aria-hidden="true"></i> <?php echo $h($recorder !== '' ? $recorder : '-'); ?>
            <input type="date" class="mn-sl-date" data-sl-date value="<?php echo date('Y-m-d'); ?>" aria-label="วันที่ส่ง" /></span>
          <button type="button" class="mn-sl-ok" data-sl-act="send">ส่งแล้ว</button>
        </div>
      </section>
      <?php } ?>
    </div>
  </div>
</body>
</html>
