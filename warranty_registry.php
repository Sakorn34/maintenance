<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * ทะเบียนประกัน (ดูอย่างเดียว)
 * - ค้นหา S/N → ประวัติประกัน (เครื่องใหม่ / งานซ่อม / ซื้อเพิ่ม) ณ วันนี้
 * - ประกันงานซ่อมที่ Admin บันทึกล่าสุด (cl_repair_warranty) — บันทึก/แก้ที่หน้ารอส่งพัสดุ หรือหน้ารายละเอียดงาน
 * - ประกันซื้อเพิ่ม ฝ่ายขายลงทะเบียนที่ระบบขาย (setupsystem เมนูประกัน) ระบบนี้อ่านอย่างเดียว
 *
 * Flow: require_auth → bootstrap → GET sn → render
 */

date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/includes/require_auth.php';
header('Content-type: text/html; charset=utf-8');
require_once __DIR__ . '/includes/bootstrap_maintenance_legacy.php';
require_once __DIR__ . '/includes/maintenance_flow_sql_helpers.php';
require_once __DIR__ . '/includes/warranty_registry_helpers.php';

function mn_wrp_h($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

$sn = isset($_GET['sn']) ? trim((string) $_GET['sn']) : '';
$timeline = array();
$job = array('product' => '', 'buy_date' => '');
if ($sn !== '' && mn_wr_sn_usable($sn)) {
    $job = mn_wr_last_job($connect, $sn);
    $timeline = mn_wr_timeline($connect, $sn, $job['product'], $job['buy_date'], 0, date('Y-m-d'));
}
mn_rw_ensure_table($connect);
$recent = array();
$res = mysqli_query($connect, 'SELECT w.*, COALESCE(t.ts_mtn_number, \'\') AS mtn, t.ts_id FROM cl_repair_warranty w'
    . ' LEFT JOIN transac_repair r ON r.trp_id = w.rw_trp_id LEFT JOIN transac t ON t.ts_id = r.trp_ts_id ORDER BY w.rw_id DESC LIMIT 100');
while ($res && ($r = mysqli_fetch_assoc($res))) { $recent[] = mn_rw_norm_row($r); }
maintenance_db_odbc_close($connect);

$icon = array('new' => 'fa-certificate', 'extended' => 'fa-plus-circle', 'repair' => 'fa-wrench');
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
<title>ทะเบียนประกัน</title>
</head>
<body class="mn-addjob-page mn-settings-page mn-warranty-registry-page">
  <div class="header">
    <?php require_once __DIR__ . '/includes/title-h.php'; ?>
    <div class="progress-container"><div class="progress-bar" id="myBar"></div></div>
  </div>
  <div class="content mn-workspace">
    <div class="mn-set">
      <header class="mn-set__head">
        <h1><i class="fa fa-certificate" aria-hidden="true"></i> ทะเบียนประกัน</h1>
        <p><a href="settings"><i class="fa fa-angle-left" aria-hidden="true"></i> ตั้งค่าระบบ</a> | ประกันเครื่องใหม่ / งานซ่อม / ซื้อเพิ่ม ต่อ S/N (ดูอย่างเดียว)</p>
      </header>

      <section class="mn-set__card">
        <h2><i class="fa fa-search" aria-hidden="true"></i> ดูประวัติประกันของเครื่อง</h2>
        <form method="get" action="warranty_registry" class="mn-set__pinform">
          <label>S/N <input type="text" name="sn" value="<?php echo mn_wrp_h($sn); ?>" class="mn-wrp__sn" placeholder="BP22111240" /></label>
          <button type="submit" class="mn-set__btn"><i class="fa fa-search" aria-hidden="true"></i> ค้นหา</button>
        </form>
        <?php if ($sn !== '' && !mn_wr_sn_usable($sn)) { ?>
        <p class="mn-set__muted">"<?php echo mn_wrp_h($sn); ?>" ไม่ใช่ S/N จริง ใส่ S/N ของเครื่องเพื่อดูประวัติประกัน</p>
        <?php } elseif ($sn !== '') { ?>
        <p class="mn-set__help">รุ่น <?php echo mn_wrp_h($job['product'] !== '' ? $job['product'] : 'ไม่พบในใบงาน'); ?> | วันที่ซื้อ <?php echo mn_wrp_h($job['buy_date'] !== '' ? mn_wr_dmy($job['buy_date']) : 'ไม่พบในใบงาน'); ?> | สถานะ ณ วันนี้</p>
          <?php if (!$timeline) { ?>
        <p class="mn-set__muted">ยังไม่มีข้อมูลประกันของเครื่องนี้</p>
          <?php } else { ?>
        <ul class="mn-wrp__list">
            <?php foreach ($timeline as $it) { ?>
          <li class="<?php echo $it['active'] ? 'is-on' : ''; ?>"><i class="fa <?php echo mn_wrp_h($icon[$it['type']]); ?>" aria-hidden="true"></i>
            <span><b><?php echo mn_wrp_h($it['title']); ?></b><small><?php echo mn_wrp_h(mn_wr_dmy($it['start']) . ' – ' . mn_wr_dmy($it['end']) . ($it['ref'] !== '' ? ' | ' . $it['ref'] : '')); ?></small></span>
            <em><?php echo $it['active'] ? 'เหลือ ' . (int) $it['left'] . ' วัน' : ($it['future'] ? 'ยังไม่เริ่ม' : 'หมดแล้ว'); ?></em></li>
            <?php } ?>
        </ul>
          <?php } ?>
        <?php } ?>
      </section>

      <section class="mn-set__card">
        <h2><i class="fa fa-plus-circle" aria-hidden="true"></i> ประกันซื้อเพิ่ม</h2>
        <p class="mn-set__help">ฝ่ายขายลงทะเบียนที่ระบบขาย (setupsystem) เมนู "ประกัน" ระบบงานซ่อมดึงมาแสดงในประวัติประกันและหน้ารับเครื่องให้เอง</p>
      </section>

      <section class="mn-set__card">
        <h2><i class="fa fa-wrench" aria-hidden="true"></i> ประกันงานซ่อมล่าสุด</h2>
        <p class="mn-set__help">Admin บันทึกก่อนส่งเครื่องซ่อมคืน (หน้ารอส่งพัสดุ หรือการ์ดส่งคืนในหน้ารายละเอียดงาน) ครอบคลุมเฉพาะอะไหล่ที่เปลี่ยน</p>
        <?php if (!$recent) { ?>
        <p class="mn-set__muted">ยังไม่มีรายการ</p>
        <?php } else { ?>
        <div class="mn-wrp__tablewrap">
        <table class="mn-wrp__table">
          <thead><tr><th>S/N</th><th>งาน</th><th>ประกัน</th><th>อะไหล่ที่ครอบคลุม</th><th>บันทึก</th></tr></thead>
          <tbody>
          <?php foreach ($recent as $r) { ?>
            <tr class="<?php echo (int) $r['rw_void'] === 1 ? 'is-void' : ''; ?>">
              <td><a href="warranty_registry?sn=<?php echo rawurlencode($r['rw_sn']); ?>"><?php echo mn_wrp_h($r['rw_sn']); ?></a><small><?php echo mn_wrp_h($r['rw_product']); ?></small></td>
              <td><?php if ((int) $r['ts_id'] > 0) { ?><a href="detail_job?ts_id=<?php echo (int) $r['ts_id']; ?>" target="_blank" rel="noopener"><?php echo mn_wrp_h(maintenance_flow_db_text_to_utf8($r['mtn'])); ?></a><?php } ?></td>
              <td><?php if ($r['rw_months'] > 0) { ?><?php echo mn_wrp_h(mn_rw_months_label($r['rw_months'])); ?><small><?php echo mn_wrp_h(mn_wr_dmy($r['rw_start']) . ' – ' . mn_wr_dmy($r['rw_end'])); ?></small><?php } else { ?>ไม่ให้ประกัน<small><?php echo mn_wrp_h($r['rw_none_reason']); ?></small><?php } ?></td>
              <td><?php echo mn_wrp_h(implode(', ', $r['parts'])); ?></td>
              <td><?php echo mn_wrp_h($r['rw_by']); ?><small><?php echo mn_wrp_h(date('d/m/Y H:i', strtotime($r['rw_at']))); ?></small>
                <?php if ((int) $r['rw_void'] === 1) { ?><span class="mn-wrp__void">แก้แล้ว</span><small><?php echo mn_wrp_h($r['rw_void_reason']); ?></small><?php } ?></td>
            </tr>
          <?php } ?>
          </tbody>
        </table>
        </div>
        <?php } ?>
      </section>
    </div>
  </div>
</body>
</html>
