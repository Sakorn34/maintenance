<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * หน้าเปิดใบซ่อม (คัดลอกจาก add_job.php รากโปรเจกต์) ใช้ mysqli ผ่าน includes/bootstrap_add_job_page.php
 * และ includes/title-h.php (แถบเมนู) แทน connect.php / title-h.php ราก
 *
 * สไตล์หน้าเว็บแยกไปที่โฟลเดอร์ `css/` (mn-theme, mn-layout, mn-nav, mn-page-addjob + mn-page-addjob-form = แบบ B แถบสรุป + สองคอลัมน์)
 *
 * Flow:
 * require `includes/require_auth.php` ก่อน (production จะตรวจ `$_SESSION['profile']`; development ข้ามการเช็คสิทธิ์)
 * โหลด employee + รายการ Product จาก MySQL (`pn_name`; ตาราง product_name หรือ product_name) แล้ว render ฟอร์ม; ผู้รับเรื่องเป็นชื่อเดียวตามผู้ login (hidden); logic ฝั่งเบราว์เซอร์อยู่ที่ `js/add_job-form.js`
 * การบันทึก: ส่ง POST ไป `insert_job` (ไม่ใช้ query string — รองรับ `&` ในชื่อ/ที่อยู่) ที่รากโปรเจกต์
 * ไล่ปัญหา insert ได้จาก debug ใน `includes/add_job_insert_debug.php` + log ที่ `storage/logs/` เมื่อเปิดใน env.local
 * อ่าน URL ปลายทางรวมอยู่ที่ includes/add_job_endpoints.php (ไม่มีนามสกุล .php) → ส่งเป็น window.MN_ADDJOB
 */

date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/includes/require_auth.php';
header('Content-type: text/html; charset=utf-8');
require_once __DIR__ . '/includes/add_job_endpoints.php';
require_once __DIR__ . '/includes/bootstrap_add_job_page.php';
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
<link rel="stylesheet" type="text/css" href="css/smoothness/jquery-ui-1.7.2.custom.css" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.6.3/css/font-awesome.min.css" />
<link rel="stylesheet" href="css/mn-page-addjob.css" />
<link rel="stylesheet" href="css/mn-page-addjob-form.css?v=<?php echo filemtime(__DIR__ . '/css/mn-page-addjob-form.css'); ?>" />
<link rel="stylesheet" href="css/mn-page-addjob-steps.css?v=<?php echo filemtime(__DIR__ . '/css/mn-page-addjob-steps.css'); ?>" />
<link rel="stylesheet" href="css/mn-addjob-assist.css?v=<?php echo filemtime(__DIR__ . '/css/mn-addjob-assist.css'); ?>" />
<?php
$mnModalAssetPrefix = '';
require_once __DIR__ . '/includes/mn_modal_assets.php';
?>
<title>เปิดใบซ่อม</title>
<script type="text/javascript" src="js/jquery-1.3.2.min.js"></script>
<script type="text/javascript" src="js/jquery-ui-1.7.2.custom.min.js"></script>
<script type="text/javascript" src="js/jquery.maskedinput-1.2.1.js"></script>
<script type="text/javascript" src="js/jquery-3.5.1.min.js"></script>
<script type="text/javascript" src="js/jquery-add_object.min.js"></script>
<script type="text/javascript" src="js/jquery-scroll.js"></script>
<script type="text/javascript">
window.MN_ADDJOB = <?php echo json_encode(maintenance_new_add_job_client_config(), JSON_UNESCAPED_UNICODE); ?>;
</script>
<script type="text/javascript" src="js/add_job-form.js?v=<?php echo filemtime(__DIR__ . '/js/add_job-form.js'); ?>"></script>
<script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js" integrity="sha384-mZT2gIty7ZDdOGkxfP6joZcYdMW1Jvj9dRlfpTmaJAKKXTqzygtB22k7FLe+KZC1" crossorigin="anonymous" defer></script>
<script type="text/javascript" src="js/add_job-assist.js?v=<?php echo filemtime(__DIR__ . '/js/add_job-assist.js'); ?>" defer></script>
<script type="text/javascript" src="js/add_job-steps.js?v=<?php echo filemtime(__DIR__ . '/js/add_job-steps.js'); ?>" defer></script>
</head>
<body class="mn-addjob-page mn-addjob-form-page mn-ajf-workflow-on" data-aj-step="1">
  <div class="header">
    <?php
    $page = 'add_job';
    require_once __DIR__ . '/includes/title-h.php';
    ?>
    <div class="progress-container">
      <div class="progress-bar" id="myBar"></div>
    </div>
  </div>
  <div class="content mn-workspace">
    <form id="form1" name="form1" method="get" action="">
    <div class="mn-form-centered mn-ajf">
      <?php
      // ผู้รับเรื่อง = ผู้ที่ล็อกอิน (bootstrap → maintenance_new_current_receiver_name)
      $ts_user_recive_value = (count($employeeNames) > 0) ? (string) $employeeNames[0] : '';
      $mn_ajf_h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
      ?>
      <!-- แถบสรุปด้านบน: โหมด วันที่ ผู้รับเรื่อง สถานะที่กรอกแล้ว ปุ่มบันทึก -->
      <div class="mn-ajf-bar mn-ajf-bar--job mn-ajf-bar--ribbon" id="aj_bar">
        <input type="hidden" name="add_job_mode" id="add_job_mode" value="new" />
        <input type="hidden" name="existing_ts_id" id="existing_ts_id" value="" />
        <input type="hidden" name="attach_token" id="attach_token" value="<?php echo bin2hex(random_bytes(16)); ?>" />
        <input type="hidden" name="ts_user_recive" id="ts_user_recive" value="<?php echo $mn_ajf_h($ts_user_recive_value); ?>" />
        <div class="mn-ajf-bar__ribbon">
          <span class="mn-ajf-bar__ribbon-title"><i class="fa fa-file-text-o" aria-hidden="true"></i> เปิดใบซ่อม</span>
          <div class="mn-ajf-seg mn-ajf-seg--compact mn-ajf-seg--mode mn-ajf-seg--ribbon" role="radiogroup" aria-label="ประเภทการเปิดงาน">
            <label><input type="radio" name="add_job_mode_radio" id="add_job_mode_new" value="new" checked="checked" onclick="mnAddJobOnModeChange('new');" /><span>งานใหม่</span></label>
            <label><input type="radio" name="add_job_mode_radio" id="add_job_mode_existing" value="existing" onclick="mnAddJobOnModeChange('existing');" /><span>เพิ่มเครื่อง</span></label>
          </div>
          <div class="mn-ajf-bar__pills mn-ajf-bar__meta" id="aj_bar_meta">
            <span class="mn-ajf-bar__pill mn-ajf-bar__no" title="เลขจริงออกตอนกดบันทึก ถ้ามีคนบันทึกก่อน เลขจะเลื่อน">เลข <b><?php echo $mn_ajf_h($nextMtnNumber); ?></b></span>
            <label class="mn-ajf-bar__pill mn-ajf-bar__date">วันที่ <input type="date" name="ts_date" id="ts_date" value="<?php echo date('Y-m-d'); ?>" /></label>
            <span class="mn-ajf-bar__pill mn-ajf-bar__who"><i class="fa fa-user" aria-hidden="true"></i> <b class="mn-user-receive-display"><?php echo $ts_user_recive_value !== '' ? $mn_ajf_h($ts_user_recive_value) : '—'; ?></b></span>
            <a href="javascript: save_job();" class="mn-ajf-save mn-ajf-bar__save" id="mn_aj_bar_save" style="display:none;"><i class="fa fa-floppy-o" aria-hidden="true"></i> บันทึก</a>
          </div>
        </div>
        <div id="mn-addjob-existing-summary" class="mn-addjob-existing-summary mn-ajf-bar__existing" style="display:none;">
          <span class="mn-ajf-bar__pill mn-ajf-bar__existing-pill">
            <b>งานที่เลือก</b> <span id="mn-addjob-existing-summary-text"></span>
            <a href="javascript:void(0);" id="mn-addjob-change-existing">เปลี่ยนงาน</a>
          </span>
        </div>
        <nav class="mn-ajf-stepnav mn-ajf-stepnav--inbar" id="mn_aj_stepnav" aria-label="ขั้นตอนเปิดใบซ่อม">
          <button type="button" class="mn-ajf-stepnav__item" data-aj-step-id="1"><span class="mn-ajf-stepnav__num">1</span><span class="mn-ajf-stepnav__lbl">ข้อมูลลูกค้า</span></button>
          <span class="mn-ajf-stepnav__line" aria-hidden="true"></span>
          <button type="button" class="mn-ajf-stepnav__item" data-aj-step-id="2"><span class="mn-ajf-stepnav__num">2</span><span class="mn-ajf-stepnav__lbl">ข้อมูลเครื่องซ่อม</span></button>
          <span class="mn-ajf-stepnav__line" aria-hidden="true"></span>
          <button type="button" class="mn-ajf-stepnav__item" data-aj-step-id="3"><span class="mn-ajf-stepnav__num">3</span><span class="mn-ajf-stepnav__lbl">เครื่องสำรอง</span></button>
          <span class="mn-ajf-stepnav__line" aria-hidden="true"></span>
          <button type="button" class="mn-ajf-stepnav__item" data-aj-step-id="4"><span class="mn-ajf-stepnav__num">4</span><span class="mn-ajf-stepnav__lbl">ตรวจสอบข้อมูล</span></button>
        </nav>
      </div>
      <div class="mn-ajf-stepprog" id="mn_aj_stepprog" aria-live="polite"></div>

      <div class="mn-ajf-workflow">
        <div class="mn-aj-step-pane" data-aj-step-panel="1" id="mn-addjob-transac-block">
          <section class="mn-ajf-card mn-ajf-pane">
            <h3 class="mn-ajf-pane__title"><i class="fa fa-building-o" aria-hidden="true"></i> ข้อมูลลูกค้า</h3>
            <div class="mn-ajf-pane__body">
              <div class="mn-ajf-seg mn-ajf-seg--compact mn-ajf-seg--customer-type" role="radiogroup" aria-label="ประเภทลูกค้า">
                <label><input name="ts_customer_group" id="ts_customer_group1" type="radio" value="" onclick="javascript: add_hideCustomer('enduser');" /><span>End user</span></label>
                <label><input name="ts_customer_group" id="ts_customer_group2" type="radio" value="" onclick="javascript: add_hideCustomer('security');" /><span>มีบริษัท รปภ.</span></label>
              </div>
              <p class="mn-ajf-hint" id="aj_cus_hint">เลือกประเภทลูกค้าก่อน แล้วค้นชื่อบริษัท</p>
            </div>
            <div class="mn-ajf-gated" id="mn_aj_customer_gated">
            <div class="mn-ajf-pane__body">
              <div class="mn-ajf-f search-box-user mn-ajf-f--company">
                <label for="ts_enduser_com"><span id="lb_enduser1" style="display:none;">บริษัท End user *</span><span id="lb_enduser2" style="display:none;">ผู้ว่าจ้าง (หน้างาน) *</span></label>
                <input type="text" autocomplete="off" placeholder="พิมพ์เพื่อค้นชื่อบริษัท" name="ts_enduser_com" id="ts_enduser_com" style="display:none;" />
                <div class="result"></div>
              </div>
              <div class="mn-ajf-f search-box-sec">
                <label for="ts_security_com"><span id="lb_security" style="display:none;">บริษัท รปภ. *</span></label>
                <input type="text" autocomplete="off" placeholder="พิมพ์เพื่อค้นบริษัท รปภ." name="ts_security_com" id="ts_security_com" style="display:none;" />
                <div class="result_sec"></div>
              </div>
              <div id="aj_co_suggest" class="mn-aj-co-suggest" hidden aria-live="polite">
                <div id="aj_co_blacklist" class="mn-aj-co-blacklist" hidden></div>
                <div class="mn-aj-co-suggest__head"><i class="fa fa-history" aria-hidden="true"></i> แนะนำจากประวัติบริษัทนี้</div>
                <div id="aj_co_actions" class="mn-aj-co-actions" hidden></div>
                <div id="aj_company" class="mn-aj-box" hidden></div>
                <div id="aj_contacts" class="mn-aj-pick" hidden></div>
              </div>
              <hr class="mn-ajf-divider" />
              <p class="mn-ajf-pane__group-label"><i class="fa fa-user" aria-hidden="true"></i> ข้อมูลผู้แจ้ง</p>
              <div class="mn-ajf-form-grid mn-ajf-form-grid--reporter">
                <div class="mn-ajf-f mn-ajf-f--name">
                  <label for="ts_report_name">ชื่อผู้แจ้ง *</label>
                  <input type="text" name="ts_report_name" id="ts_report_name" placeholder="คุณสมชาย" onchange="javascript: autochangeAdd_name(this.value);" />
                </div>
                <div class="mn-ajf-f mn-ajf-f--tel">
                  <label for="ts_report_tel">เบอร์</label>
                  <input type="text" name="ts_report_tel" id="ts_report_tel" placeholder="081-234-5678" maxlength="12" autocomplete="tel" onchange="javascript: autochangeAdd_tel(this.value);" />
                </div>
                <div class="mn-ajf-f mn-ajf-f--line">
                  <label for="ts_report_line">ชื่อใน Line</label>
                  <input type="text" name="ts_report_line" id="ts_report_line" placeholder="ชื่อที่ลูกค้าใช้ในแชท" autocomplete="off" />
                </div>
                <div class="mn-ajf-f mn-ajf-f--email">
                  <label for="ts_report_email">อีเมล</label>
                  <input type="text" name="ts_report_email" id="ts_report_email" />
                </div>
                <div class="mn-ajf-f mn-ajf-f--line-url mn-ajf-f--line-link">
                  <label for="ts_report_line_url"><i class="fa fa-commenting-o" aria-hidden="true"></i> ลิงก์เปิดแชท Line OA</label>
                  <input type="text" id="ts_report_line_url" placeholder="https://line.me/R/ti/p/..." autocomplete="off" inputmode="url" spellcheck="false" />
                  <p class="mn-ajf-hint mn-ajf-hint--tight">ลิงก์จาก Line Official Account สำหรับเปิดแชทกับลูกค้ารายนี้</p>
                </div>
              </div>
              <!-- ผู้อนุมัติ: ไม่ได้ใช้แล้ว เก็บช่องไว้ให้ insert_job ได้ค่าว่างเหมือนเดิม -->
              <input type="hidden" name="ts_approve_name" id="ts_approve_name" value="" />
              <input type="hidden" name="ts_approve_tel" id="ts_approve_tel" value="" />
              <input type="hidden" name="ts_approve_line" id="ts_approve_line" value="" />
              <input type="hidden" name="ts_approve_email" id="ts_approve_email" value="" />
            </div>
            </div>
          </section>
        </div>

        <div class="mn-aj-step-pane" data-aj-step-panel="2" id="mn_aj_machine_section">
          <section class="mn-ajf-card mn-ajf-pane">
            <h3 class="mn-ajf-pane__title"><i class="fa fa-wrench" aria-hidden="true"></i> ข้อมูลเครื่องซ่อม</h3>
            <p class="mn-ajf-hint mn-ajf-hint--lead">กรอกรุ่น อาการ และแนบรูป/วิดีโอ (ถ้ามี) — สูงสุด 8 เครื่อง</p>
            <?php require_once __DIR__ . '/includes/job_media_helpers.php'; $mn_jm_lim = mn_jm_limits(); ?>
            <?php for ($i = 1; $i <= 8; $i++) { ?>
            <div class="mn-ajf-item" id="r_mt<?php echo $i; ?>"<?php echo $i > 1 ? ' style="display:none"' : ''; ?>>
              <div class="mn-ajf-item__head">เครื่องที่ <?php echo $i; ?></div>
              <div class="mn-ajf-grid2 mn-ajf-grid2--model-sn">
                <div class="mn-ajf-f"><label for="pd_mtn<?php echo $i; ?>">รุ่นเครื่อง *</label>
                  <select class="custom-select" id="pd_mtn<?php echo $i; ?>" name="pd_mtn<?php echo $i; ?>">
                    <option value="">เลือกรุ่น</option>
                    <?php foreach ($productNames as $pn) { ?><option value="<?php echo $mn_ajf_h($pn); ?>"><?php echo $mn_ajf_h($pn); ?></option><?php } ?>
                  </select></div>
                <div class="mn-ajf-f"><label for="sn_mtn<?php echo $i; ?>">Serial Number</label>
                  <input type="text" name="sn_mtn<?php echo $i; ?>" id="sn_mtn<?php echo $i; ?>" placeholder="ระบุภายหลังได้" onkeypress="checkInputFirst_Vowel(event);" /></div>
              </div>
              <div id="aj_sn<?php echo $i; ?>" class="mn-aj-sn" hidden></div>
              <div class="mn-ajf-f"<?php echo $i > 1 ? ' id="r_mt2' . $i . '"' : ''; ?>><label for="cause_mtn<?php echo $i; ?>">อาการที่แจ้ง *</label>
                <textarea name="cause_mtn<?php echo $i; ?>" id="cause_mtn<?php echo $i; ?>" rows="2" placeholder="อาการที่ลูกค้าแจ้ง"></textarea>
                <div id="aj_sym<?php echo $i; ?>" class="mn-aj-chips mn-aj-sym" hidden></div>
                <input type="hidden" name="sym_mtn<?php echo $i; ?>" id="sym_mtn<?php echo $i; ?>" value="" /></div>
              <div class="mn-ajf-f"><label>รูป/วิดีโออาการ <span class="mn-ajf-card__opt">ไม่บังคับ</span></label>
                <div class="mn-ajm">
                  <span class="mn-ajm__tiles" id="ajm_tiles<?php echo $i; ?>"></span>
                  <label class="mn-ajm__add" title="แนบรูปหรือวิดีโอ (ถ่ายหรือเลือกจากเครื่อง) วิดีโอไม่เกิน <?php echo (int) $mn_jm_lim['video_mb']; ?> MB"><input type="file" accept="image/*,video/*" multiple hidden data-ajm-input="<?php echo $i; ?>" /><i class="fa fa-camera" aria-hidden="true"></i><span>แนบรูป/วิดีโอ</span></label>
                  <button type="button" class="mn-ajm__qr" data-ajm-qr="<?php echo $i; ?>" title="ถ่ายด้วยมือถือ (สแกน QR ไฟล์เข้าเครื่องนี้ทันที)"><i class="fa fa-qrcode" aria-hidden="true"></i><span>มือถือ</span></button>
                </div></div>
              <div class="mn-ajf-grid2 mn-ajf-sparewrap" id="aj_spwrap<?php echo $i; ?>" hidden>
                <div class="mn-ajf-f"><label for="sn_sp<?php echo $i; ?>">เครื่องสำรอง</label>
                  <select class="custom-select" name="sn_sp<?php echo $i; ?>" id="sn_sp<?php echo $i; ?>"><option value="">เลือกรุ่นก่อน</option></select>
                  <div id="aj_sp<?php echo $i; ?>" class="mn-aj-spare" hidden></div></div>
                <div class="mn-ajf-f" id="p_spAT<?php echo $i; ?>" style="display:none;"><label for="sn_spAT<?php echo $i; ?>">สำรองชุดที่ 2 (Adapter)</label>
                  <select class="custom-select" name="sn_spAT<?php echo $i; ?>" id="sn_spAT<?php echo $i; ?>"><option value="">S/N</option></select></div>
              </div>
            </div>
            <?php } ?>
            <div class="mn-ajf-items__bar">
              <a href='javascript:addListMaintenance("add");' class="mn-ajf-add"><i class="fa fa-plus" aria-hidden="true"></i> เพิ่มเครื่อง</a>
              <a href='javascript:addListMaintenance("del");' class="mn-ajf-del"><i class="fa fa-minus" aria-hidden="true"></i> ลบเครื่องสุดท้าย</a>
            </div>
          </section>

          <span id="aj_media" hidden data-video-mb="<?php echo (int) $mn_jm_lim['video_mb']; ?>" data-chunk="<?php echo (int) $mn_jm_lim['chunk']; ?>"></span>
        </div>

        <div class="mn-aj-step-pane" data-aj-step-panel="3" id="mn-addjob-spare-block">
          <section class="mn-ajf-card mn-ajf-pane">
            <h3 class="mn-ajf-pane__title"><i class="fa fa-truck" aria-hidden="true"></i> เครื่องสำรองและที่จัดส่ง</h3>
            <div class="mn-ajf-pane__body">
            <div class="mn-ajf-seg mn-ajf-seg--compact mn-ajf-seg--spare-want" role="radiogroup" aria-label="ต้องการเครื่องสำรอง">
              <label><input type="radio" name="mn_aj_spare_want" value="yes" checked="checked" /><span>เตรียมส่งเครื่องสำรอง</span></label>
              <label><input type="radio" name="mn_aj_spare_want" value="no" /><span>ไม่เตรียมเครื่องสำรอง</span></label>
            </div>
            <p class="mn-ajf-hint mn-ajf-hint--lead">เลือก S/N สำรองในแต่ละรายการเครื่อง — ที่อยู่จัดส่งกรอกด้านล่าง</p>
            <hr class="mn-ajf-divider" />
            <p class="mn-ajf-pane__group-label">ที่อยู่จัดส่งเครื่องสำรอง</p>
            <div class="mn-ajf-pane__body" id="mn-addjob-spare-fields">
              <div id="aj_addr" class="mn-aj-pick mn-aj-pick--addr" hidden></div>
              <div class="mn-ajf-seg mn-ajf-seg--compact" role="radiogroup" aria-label="ส่งสำรองไปที่">
                <label id="at_site" style="display:none;"><input name="ts_radio_address" id="ts_radio_address1" type="radio" value="" onclick="javascript: radio_address('enduser');" /><span>หน้างาน</span></label>
                <label id="at_security" style="display:none;"><input name="ts_radio_address" id="ts_radio_address2" type="radio" value="" onclick="javascript: radio_address('security');" /><span>บริษัท รปภ.</span></label>
              </div>
              <div class="mn-ajf-form-grid mn-ajf-form-grid--contact">
                <div class="mn-ajf-f"><label for="ts_address_name">ผู้รับ <span class="mn-ajf-tag mn-ajf-tag--req">จำเป็น</span></label><input type="text" name="ts_address_name" id="ts_address_name" /></div>
                <div class="mn-ajf-f"><label for="ts_address_tel">เบอร์ <span class="mn-ajf-tag mn-ajf-tag--req">จำเป็น</span></label><input type="text" name="ts_address_tel" id="ts_address_tel" placeholder="081-234-5678" maxlength="12" autocomplete="tel" /></div>
              </div>
              <div class="mn-ajf-f mn-ajf-f--full"><label for="ts_address1">ที่อยู่ (เลขที่ ถนน) <span class="mn-ajf-tag mn-ajf-tag--req">จำเป็น</span></label><input type="text" name="ts_address1" id="ts_address1" /></div>
              <div class="mn-ajf-f mn-ajf-f--full search-box-tambon">
                <label for="ts_address2">ตำบล อำเภอ จังหวัด <span class="mn-ajf-tag mn-ajf-tag--req">จำเป็น</span></label>
                <input type="text" name="ts_address2" id="ts_address2" placeholder="พิมพ์ชื่อตำบลเพื่อค้นหา" autocomplete="off" />
                <div class="result_tambon"></div>
              </div>
            </div>
            <hr class="mn-ajf-divider" />
            <div id="mn-addjob-remarks-block" class="mn-ajf-remarks">
              <p class="mn-ajf-pane__group-label"><i class="fa fa-sticky-note-o" aria-hidden="true"></i> หมายเหตุ <span class="mn-ajf-tag mn-ajf-tag--opt">ไม่บังคับ</span></p>
              <textarea name="ts_remarks" id="ts_remarks" rows="3" placeholder="รายละเอียดเพิ่มเติม"></textarea>
            </div>
            </div>
            <p class="mn-ajf-hint mn-ajf-hint--spare-sn">S/N เครื่องสำรอง — กรอกในขั้นเครื่องซ่อม / แถวแสดงเมื่อเลือกรุ่นที่รองรับ</p>
          </section>
        </div>

        <div class="mn-aj-step-pane" data-aj-step-panel="4">
          <section class="mn-ajf-card mn-ajf-pane mn-ajf-pane--review">
            <h3 class="mn-ajf-pane__title"><i class="fa fa-check-square-o" aria-hidden="true"></i> ตรวจสอบก่อนบันทึก</h3>
            <p class="mn-ajf-hint mn-ajf-hint--lead">ตรวจสอบความถูกต้องก่อนบันทึก — กดแก้ไขในแต่ละหมวดได้</p>
            <div id="mn_aj_review" class="mn-aj-review"></div>
            <p class="mn-ajf-side__note" id="mn_aj_review_warn"></p>
            <a href="javascript: save_job();" class="mn-ajf-save mn-ajf-save--main" id="mn_aj_step_save" style="display:none;"><i class="fa fa-floppy-o" aria-hidden="true"></i> บันทึกใบซ่อม</a>
          </section>
        </div>
      </div>

      <div class="mn-ajf-step-foot">
        <button type="button" class="mn-ajf-step-btn is-ghost" id="mn_aj_step_back">ย้อนกลับ</button>
        <button type="button" class="mn-ajf-step-btn is-primary" id="mn_aj_step_next">ถัดไป</button>
      </div>

        <aside class="mn-ajf-side mn-ajf-side--legacy" aria-hidden="true" hidden>
          <div class="mn-ajf-steps" id="aj_status" aria-live="polite"></div>
          <p class="mn-ajf-side__note" id="aj_status_note"></p>
        </aside>
    </div>
    </form>
  </div>
  <div id="mn-addjob-pick-transac" class="mn-addjob-pick-overlay" style="display:none;" aria-hidden="true">
    <div class="mn-addjob-pick-dialog" role="dialog" aria-labelledby="mn-addjob-pick-title">
      <div class="mn-addjob-pick-head">
        <strong id="mn-addjob-pick-title">เลือกงานซ่อมเดิม</strong>
        <button type="button" class="mn-addjob-pick-close-btn" id="mn-addjob-pick-close" title="ปิด">&times;</button>
      </div>
      <div class="mn-addjob-pick-search">
        <input type="text" id="mn-addjob-pick-term" placeholder="ค้นหาเลขที่ซ่อม / บริษัท End user / บริษัท รปภ." />
        <button type="button" id="mn-addjob-pick-search-btn" class="mn-addjob-pick-search-btn">ค้นหา</button>
      </div>
      <div class="mn-addjob-pick-body">
        <table class="mn-addjob-pick-table" id="table1">
          <thead>
            <tr>
              <th>เลขที่ซ่อม</th>
              <th>บริษัท End user</th>
              <th>บริษัท รปภ.</th>
              <th>สถานะงาน</th>
              <th>วันที่รับเรื่อง</th>
            </tr>
          </thead>
          <tbody id="mn-addjob-pick-tbody"></tbody>
        </table>
        <p id="mn-addjob-pick-empty" class="mn-addjob-pick-empty" style="display:none;">ไม่พบรายการงานที่เพิ่มเครื่องได้</p>
      </div>
    </div>
  </div>
</body>
</html>
