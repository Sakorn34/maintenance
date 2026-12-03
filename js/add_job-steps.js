/**
 * วัตถุประสงค์: ควบคุม Step Workflow หน้าเปิดใบซ่อม (4 ขั้นตอน) โดยไม่เปลี่ยน field หรือ logic บันทึกเดิม
 * ใช้ร่วมกับ add_job-form.js และ add_job-assist.js
 */
(function () {
  'use strict';

  var doc = document;
  var STEP_MAX = 4;
  var state = { step: 1 };

  function $(id) { return doc.getElementById(id); }
  function val(id) { var el = $(id); return el ? String(el.value).trim() : ''; }
  function isNewMode() { return val('add_job_mode') !== 'existing'; }
  function rowCount() { return typeof window.mnAddJobRowCount === 'function' ? window.mnAddJobRowCount() : 1; }

  function alertBox(msg) {
    if (typeof window.mnModalAlert === 'function') { window.mnModalAlert(msg, { variant: 'warning' }); }
    else { window.alert(msg); }
  }

  function scrollFirst(el) {
    if (!el || !el.scrollIntoView) { return; }
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    if (el.focus && el.offsetParent && /^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName)) {
      try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); }
    }
  }

  function clearMiss() {
    doc.querySelectorAll('.mn-aj-miss').forEach(function (el) { el.classList.remove('mn-aj-miss'); });
  }

  function markMiss(el) {
    if (el) { el.classList.add('mn-aj-miss'); }
    return el;
  }

  /** ตรวจขั้น 1: ข้อมูลลูกค้า + ผู้แจ้ง (โหมดงานใหม่เท่านั้น) */
  function validateStep1(silent) {
    if (!isNewMode()) { return true; }
    if (!silent) { clearMiss(); }
    var first = null;
    var miss = [];
    var g1 = $('ts_customer_group1') && $('ts_customer_group1').checked;
    var g2 = $('ts_customer_group2') && $('ts_customer_group2').checked;
    function hit(el, msg) {
      if (!el) { return; }
      if (!silent) { markMiss(el); }
      if (!first) { first = el; }
      miss.push(msg);
    }
    if (!g1 && !g2) { hit($('ts_customer_group1'), 'ประเภทลูกค้า'); }
    if (g1 || g2) {
      if (val('ts_enduser_com') === '') { hit($('ts_enduser_com'), g2 ? 'บริษัทผู้ว่าจ้าง (หน้างาน)' : 'บริษัท End user'); }
      if (g2 && val('ts_security_com') === '') { hit($('ts_security_com'), 'บริษัท รปภ.'); }
    }
    if (val('ts_report_name') === '') { hit($('ts_report_name'), 'ชื่อผู้แจ้ง'); }
    var assist = window.mnAddJobAssist || {};
    if (val('ts_report_tel') !== '' && typeof assist.phoneMobile10Ok === 'function' && !assist.phoneMobile10Ok(val('ts_report_tel'))) {
      hit($('ts_report_tel'), 'เบอร์ผู้แจ้ง (ตัวเลข 10 หลัก)');
    }
    if (val('ts_report_line_url') !== '' && typeof assist.lineUrlOk === 'function' && !assist.lineUrlOk(val('ts_report_line_url'))) {
      hit($('ts_report_line_url'), 'ลิงก์ Line');
    }
    if (miss.length) {
      if (!silent) {
        scrollFirst(first);
        alertBox('กรุณากรอกข้อมูลให้ครบ:\n- ' + miss.join('\n- '));
      }
      return false;
    }
    return true;
  }

  /** ตรวจขั้น 2: เครื่องซ่อม (รุ่น + อาการ ต่อเครื่องที่เปิดอยู่) */
  function validateStep2(silent) {
    if (!silent) { clearMiss(); }
    var first = null;
    var miss = [];
    var n = rowCount();
    for (var i = 1; i <= n; i++) {
      if (val('pd_mtn' + i) === '') {
        var pd = $('pd_mtn' + i);
        if (!silent && pd) { markMiss(pd); }
        if (!first) { first = pd; }
        miss.push('รุ่นสินค้า เครื่องที่ ' + i);
      }
      if (val('cause_mtn' + i) === '') {
        var ca = $('cause_mtn' + i);
        if (!silent && ca) { markMiss(ca); }
        if (!first) { first = ca; }
        miss.push('อาการที่แจ้ง เครื่องที่ ' + i);
      }
    }
    if (miss.length) {
      if (!silent) {
        scrollFirst(first);
        alertBox('กรุณากรอกข้อมูลเครื่องซ่อม:\n- ' + miss.join('\n- '));
      }
      return false;
    }
    return true;
  }

  /** ตรวจขั้น 3: ที่อยู่ส่งสำรอง (สอดคล้อง sparePrepareWanted / spareShipComplete ใน assist) */
  function spareWanted() {
    if (window.mnAddJobAssist && typeof window.mnAddJobAssist.sparePrepareWanted === 'function') {
      return window.mnAddJobAssist.sparePrepareWanted();
    }
    var no = doc.querySelector('input[name="mn_aj_spare_want"][value="no"]');
    return !(no && no.checked);
  }

  /** เลือกประเภทลูกค้าแล้วหรือไม่ — ใช้กับบล็อกที่อยู่ส่งสำรองในหน้าตรวจสอบ */
  function customerGroupSelected() {
    var g1 = $('ts_customer_group1') && $('ts_customer_group1').checked;
    var g2 = $('ts_customer_group2') && $('ts_customer_group2').checked;
    return !!(g1 || g2);
  }

  function validateStep3(silent) {
    if (!isNewMode()) { return true; }
    if (!spareWanted()) { return true; }
    if (!silent) { clearMiss(); }
    var first = null;
    var miss = [];
    var g1 = $('ts_customer_group1') && $('ts_customer_group1').checked;
    var g2 = $('ts_customer_group2') && $('ts_customer_group2').checked;
    if (!g1 && !g2) { return true; }
    var atSite = $('at_site');
    var atSec = $('at_security');
    var radioVisible = (atSite && atSite.style.display !== 'none') || (atSec && atSec.style.display !== 'none');
    if (radioVisible) {
      var r1 = $('ts_radio_address1');
      var r2 = $('ts_radio_address2');
      if (r1 && r2 && !r1.checked && !r2.checked) {
        if (!silent) { markMiss(r1); }
        if (!first) { first = r1; }
        miss.push('เลือกส่งเครื่องสำรองไปที่ (หน้างาน/บริษัท รปภ.)');
      }
    }
    ['ts_address_name', 'ts_address1', 'ts_address2'].forEach(function (id) {
      if (val(id) === '') {
        var ax = $(id);
        if (!silent && ax) { markMiss(ax); }
        if (!first) { first = ax; }
        miss.push('ที่อยู่จัดส่งสำรองยังไม่ครบ');
      }
    });
    if (val('ts_address_tel') === '') {
      if (!silent) { markMiss($('ts_address_tel')); }
      if (!first) { first = $('ts_address_tel'); }
      miss.push('เบอร์ผู้รับสำรอง');
    } else if (window.mnAddJobAssist && typeof window.mnAddJobAssist.phoneMobile10Ok === 'function'
      && !window.mnAddJobAssist.phoneMobile10Ok(val('ts_address_tel'))) {
      if (!silent) { markMiss($('ts_address_tel')); }
      if (!first) { first = $('ts_address_tel'); }
      miss.push('เบอร์ผู้รับ (ตัวเลข 10 หลัก)');
    }
    if (miss.length) {
      if (!silent) {
        scrollFirst(first);
        alertBox('กรุณากรอกที่อยู่จัดส่งเครื่องสำรองให้ครบ:\n- ' + miss.join('\n- '));
      }
      return false;
    }
    return true;
  }

  function stepValidators() {
    return { 1: validateStep1, 2: validateStep2, 3: validateStep3, 4: function () { return true; } };
  }

  function minStep() { return isNewMode() ? 1 : 2; }

  function stepAfter(step) {
    if (!isNewMode() && step === 2) { return 4; }
    return Math.min(STEP_MAX, step + 1);
  }

  function stepBefore(step) {
    if (!isNewMode() && step === 4) { return 2; }
    return Math.max(minStep(), step - 1);
  }

  function applyStepBody(step) {
    var body = doc.body;
    for (var s = 1; s <= STEP_MAX; s++) {
      body.classList.remove('mn-ajf-step-' + s);
    }
    body.classList.add('mn-ajf-step-' + step);
    body.setAttribute('data-aj-step', String(step));
    var mach = $('mn_aj_machine_section');
    if (mach) { mach.classList.toggle('is-step-spare-only', step === 3); }
    var saveBar = doc.querySelector('.mn-ajf-bar .mn-ajf-save');
    var saveFoot = $('mn_aj_step_save');
    if (saveBar) { saveBar.style.display = step === STEP_MAX ? '' : 'none'; }
    if (saveFoot) { saveFoot.style.display = step === STEP_MAX ? '' : 'none'; }
    var back = $('mn_aj_step_back');
    var next = $('mn_aj_step_next');
    if (back) { back.disabled = step <= minStep(); }
    if (next) { next.style.display = step >= STEP_MAX ? 'none' : ''; }
    paintStepNav(step);
    paintStepProgress(step);
    if (step === STEP_MAX) { renderReview(); }
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function paintStepNav(step) {
    var nav = $('mn_aj_stepnav');
    if (!nav) { return; }
    var items = nav.querySelectorAll('[data-aj-step-id]');
    var min = minStep();
    items.forEach(function (el) {
      var n = parseInt(el.getAttribute('data-aj-step-id'), 10);
      if (n < min || (!isNewMode() && n === 3)) {
        el.hidden = true;
        return;
      }
      el.hidden = false;
      el.classList.remove('is-current', 'is-done', 'is-todo');
      if (n < step) { el.classList.add('is-done'); }
      else if (n === step) { el.classList.add('is-current'); }
      else { el.classList.add('is-todo'); }
    });
  }

  function paintStepProgress(step) {
    var box = $('mn_aj_stepprog');
    if (!box) { return; }
    var labels = { 1: 'ข้อมูลลูกค้า', 2: 'ข้อมูลเครื่องซ่อม', 3: 'เครื่องสำรอง', 4: 'ตรวจสอบข้อมูล' };
    var min = minStep();
    var html = [];
    for (var s = 1; s <= STEP_MAX; s++) {
      if (s < min || (!isNewMode() && s === 3)) { continue; }
      var st = 'todo';
      if (s < step) { st = 'ok'; }
      else if (s === step) {
        st = (s === 4) ? 'review' : 'current';
      }
      html.push('<div class="mn-ajf-prog__row is-' + st + '"><span>' + labels[s] + '</span><span class="mn-ajf-prog__badge">'
        + (st === 'ok' ? 'ครบถ้วน' : (s < step ? 'ครบถ้วน' : (s === step ? 'กำลังกรอก' : 'รอทำ'))) + '</span></div>');
    }
    box.innerHTML = html.join('');
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }

  function reviewDd(label, text) {
    var t = text ? String(text).trim() : '';
    if (t === '') { return ''; }
    return '<dt>' + esc(label) + '</dt><dd>' + esc(t) + '</dd>';
  }

  function mediaTileCount(idx) {
    var box = $('ajm_tiles' + idx);
    if (!box) { return 0; }
    return box.querySelectorAll('.mn-ajm__tile').length;
  }

  function renderReview() {
    var host = $('mn_aj_review');
    if (!host) { return; }
    var parts = [];
    if (isNewMode()) {
      parts.push('<section class="mn-aj-review-block"><div class="mn-aj-review-block__head">ข้อมูลลูกค้า <button type="button" class="mn-aj-review-edit" data-aj-goto="1">แก้ไข</button></div><dl class="mn-aj-review-dl">');
      var g2 = $('ts_customer_group2') && $('ts_customer_group2').checked;
      parts.push('<dt>ประเภท</dt><dd>' + esc(g2 ? 'มีบริษัท รปภ.' : 'End user') + '</dd>');
      parts.push(reviewDd('บริษัท', val('ts_enduser_com')));
      if (g2) { parts.push(reviewDd('บริษัท รปภ.', val('ts_security_com'))); }
      parts.push(reviewDd('ผู้แจ้ง', val('ts_report_name')));
      parts.push(reviewDd('เบอร์โทร', val('ts_report_tel')));
      parts.push(reviewDd('ชื่อใน LINE', val('ts_report_line')));
      parts.push(reviewDd('ลิงก์ LINE OA', val('ts_report_line_url')));
      parts.push(reviewDd('อีเมล', val('ts_report_email')));
      parts.push('</dl></section>');
    }
    parts.push('<section class="mn-aj-review-block"><div class="mn-aj-review-block__head">รายการเครื่องซ่อม <button type="button" class="mn-aj-review-edit" data-aj-goto="2">แก้ไข</button></div><ul class="mn-aj-review-list">');
    var n = rowCount();
    for (var i = 1; i <= n; i++) {
      var mc = mediaTileCount(i);
      var spare = val('sn_sp' + i);
      parts.push('<li><strong>เครื่องที่ ' + i + '</strong> — ' + esc(val('pd_mtn' + i) || '—')
        + (val('sn_mtn' + i) ? ' · S/N ' + esc(val('sn_mtn' + i)) : '')
        + (spareWanted() && spare ? ' · สำรอง ' + esc(spare) : '')
        + (mc ? ' · แนบไฟล์ ' + mc + ' รายการ' : '')
        + '<br><span class="mn-aj-review-cause">' + esc(val('cause_mtn' + i) || '—') + '</span></li>');
    }
    parts.push('</ul></section>');
    if (isNewMode()) {
      if (spareWanted() && customerGroupSelected()) {
        parts.push('<section class="mn-aj-review-block"><div class="mn-aj-review-block__head">จัดส่งเครื่องสำรอง <button type="button" class="mn-aj-review-edit" data-aj-goto="3">แก้ไข</button></div><dl class="mn-aj-review-dl">');
        var dest = '';
        var r1 = $('ts_radio_address1');
        var r2 = $('ts_radio_address2');
        if (r1 && r1.checked) { dest = 'หน้างาน'; }
        else if (r2 && r2.checked) { dest = 'บริษัท รปภ.'; }
        parts.push(reviewDd('ส่งไปที่', dest));
        parts.push(reviewDd('ผู้รับ', val('ts_address_name')));
        parts.push(reviewDd('เบอร์ผู้รับ', val('ts_address_tel')));
        parts.push(reviewDd('ที่อยู่', val('ts_address1')));
        parts.push(reviewDd('ตำบล อำเภอ จังหวัด', val('ts_address2')));
        parts.push('</dl></section>');
      } else if (!spareWanted()) {
        parts.push('<section class="mn-aj-review-block"><div class="mn-aj-review-block__head">เครื่องสำรอง <button type="button" class="mn-aj-review-edit" data-aj-goto="3">แก้ไข</button></div>'
          + '<p class="mn-aj-review-cause">ไม่ได้เตรียมเครื่องสำรอง — ไม่จัดส่งเครื่องสำรอง</p></section>');
      }
    }
    if (isNewMode() && val('ts_remarks')) {
      parts.push('<section class="mn-aj-review-block"><div class="mn-aj-review-block__head">หมายเหตุ</div><p class="mn-aj-review-cause">' + esc(val('ts_remarks')) + '</p></section>');
    }
    var missNote = $('mn_aj_review_warn');
    var canSave = validateStep1(true) && validateStep2(true) && validateStep3(true);
    if (missNote) {
      missNote.textContent = canSave ? 'ข้อมูลพร้อมบันทึก — กรุณาตรวจสอบอีกครั้งแล้วกดบันทึกใบซ่อม' : 'ยังมีข้อมูลไม่ครบ — กดแก้ไขในแต่ละหมวดหรือกดบันทึกเพื่อดูรายละเอียด';
      missNote.className = 'mn-ajf-side__note ' + (canSave ? 'is-ok' : 'is-need');
    }
    host.innerHTML = parts.join('');
  }

  function setStep(step, skipValidate) {
    step = Math.max(minStep(), Math.min(STEP_MAX, step));
    if (!skipValidate && step > state.step) {
      for (var s = state.step; s < step; s++) {
        var v = stepValidators()[s];
        if (v && !v()) { return false; }
      }
    }
    state.step = step;
    applyStepBody(step);
    return true;
  }

  function toggleSpareWant() {
    var wanted = spareWanted();
    var mach = $('mn_aj_machine_section');
    if (mach) { mach.classList.toggle('is-step-spare-skip', !wanted); }
    var sparePane = $('mn-addjob-spare-block');
    if (sparePane) { sparePane.classList.toggle('is-spare-ship-off', !wanted); }
    if (!wanted) {
      if (window.mnAddJobAssist && typeof window.mnAddJobAssist.clearSparePrepareData === 'function') {
        window.mnAddJobAssist.clearSparePrepareData();
      }
    }
    if (window.mnAddJobAssist && typeof window.mnAddJobAssist.bumpSummary === 'function') {
      window.mnAddJobAssist.bumpSummary();
    }
    if (state.step === STEP_MAX) { renderReview(); }
  }

  function hookModeChange() {
    if (typeof window.mnAddJobOnModeChange !== 'function') { return; }
    var orig = window.mnAddJobOnModeChange;
    window.mnAddJobOnModeChange = function (mode) {
      orig(mode);
      setStep(mode === 'existing' ? 2 : 1, true);
    };
  }

  function init() {
    doc.body.classList.add('mn-ajf-workflow-on');
    var back = $('mn_aj_step_back');
    var next = $('mn_aj_step_next');
    if (back) {
      back.addEventListener('click', function () { setStep(stepBefore(state.step), true); });
    }
    if (next) {
      next.addEventListener('click', function () { setStep(stepAfter(state.step), false); });
    }
    var nav = $('mn_aj_stepnav');
    if (nav) {
      nav.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-aj-step-id]');
        if (!b) { return; }
        var target = parseInt(b.getAttribute('data-aj-step-id'), 10);
        if (target <= state.step) { setStep(target, true); return; }
        setStep(target, false);
      });
    }
    doc.addEventListener('click', function (ev) {
      var edit = ev.target.closest('.mn-aj-review-edit');
      if (edit) {
        var g = parseInt(edit.getAttribute('data-aj-goto'), 10);
        if (g) { setStep(g, true); }
      }
    });
    doc.querySelectorAll('input[name="mn_aj_spare_want"]').forEach(function (el) {
      el.addEventListener('change', toggleSpareWant);
    });
    doc.addEventListener('input', function () { if (state.step === STEP_MAX) { renderReview(); } paintStepProgress(state.step); });
    doc.addEventListener('change', function () { if (state.step === STEP_MAX) { renderReview(); } paintStepProgress(state.step); });
    hookModeChange();
    toggleSpareWant();
    setStep(isNewMode() ? 1 : 2, true);
  }

  window.mnAddJobSteps = {
    setStep: setStep,
    getStep: function () { return state.step; },
    refreshReview: renderReview
  };

  if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', init); }
  else { init(); }
})();