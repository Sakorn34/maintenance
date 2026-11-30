/**
 * หน้า status_logistic (รอส่งพัสดุ) แบบ A1 การ์ดโล่ง
 *  - แท็บ ทั้งหมด/สำรอง/ซ่อมคืน + ค้นหา (กรองในหน้า)
 *  - ขนส่งตั้งค่าเจ้าที่ใช้ล่าสุดให้ (localStorage) | ลูกค้ารับเอง/พนักงานส่ง ไม่บังคับ Tracking
 *  - "ส่งแล้ว": ตรวจค่า → (ซ่อมคืนที่ต้องมีประกัน) บันทึกประกันผ่าน repair_warranty → ไป update_logistic / update_logistic_repair (หน้าผลแจ้งแล้วกลับมาหน้านี้)
 *  - เปลี่ยนเครื่องสำรอง → update_change_spare | แก้ที่อยู่ → editAddress (js/mn-transac-address.js)
 * ใช้ mnModalAlert / mnModalConfirm แทน alert / confirm; URL ปลายทางไม่มีนามสกุล .php
 */
(function () {
  'use strict';
  var doc = document;
  var LAST_KEY = 'mn_sl_last_carrier';
  var NO_TRACK = /^(customer|emp)$/i; // ลูกค้ารับเอง / พนักงานส่งเอง ไม่มีเลขพัสดุ

  function $(id) { return doc.getElementById(id); }
  function alertBox(msg, variant, onClose) {
    if (typeof window.mnModalAlert === 'function') { window.mnModalAlert(String(msg), { variant: variant || 'warning', onClose: onClose }); }
    else { window.alert(String(msg)); if (onClose) { onClose(); } }
  }

  // ─ แท็บ + ค้นหา ───────────────────────────────────────────────────────────
  var tab = 'all';
  function filter() {
    var q = String(($('mn_sl_q') || {}).value || '').trim().toLowerCase();
    var shown = 0;
    Array.prototype.forEach.call(doc.querySelectorAll('.mn-sl-card'), function (c) {
      var ok = (tab === 'all' || c.getAttribute('data-kind') === tab) && (!q || c.getAttribute('data-q').indexOf(q) >= 0);
      c.hidden = !ok;
      if (ok) { shown++; }
    });
    var none = $('mn_sl_none');
    if (none) { none.hidden = shown > 0 || !doc.querySelector('.mn-sl-card'); }
  }

  // ─ ขนส่งล่าสุด ────────────────────────────────────────────────────────────
  function lastCarrier() { try { return localStorage.getItem(LAST_KEY) || ''; } catch (e) { return ''; } }
  function presetCarriers() {
    var last = lastCarrier();
    if (!last) { return; }
    Array.prototype.forEach.call(doc.querySelectorAll('[data-sl-carrier]'), function (s) {
      if (s.value === '' && Array.prototype.some.call(s.options, function (o) { return o.value === last; })) { s.value = last; syncTrack(s); }
    });
  }
  function syncTrack(sel) {
    var card = sel.closest('.mn-sl-card');
    var t = card.querySelector('[data-sl-track]');
    t.placeholder = NO_TRACK.test(sel.value) ? 'ไม่ต้องมีเลขพัสดุ' : 'เลข Tracking';
  }

  // ─ ประกันงานซ่อม (ในการ์ด) ────────────────────────────────────────────────
  function rwSave(card, startDate) {
    var sel = card.querySelector('[data-sl-rw]');
    if (!sel) { return Promise.resolve(true); }
    var months = +sel.value;
    var fd = new FormData();
    fd.append('trp_id', card.getAttribute('data-id'));
    fd.append('months', months);
    fd.append('start', startDate);
    if (months > 0) {
      JSON.parse(sel.getAttribute('data-parts') || '[]').forEach(function (p) { fd.append('parts[]', p); });
    } else {
      fd.append('none_reason', card.querySelector('[data-sl-rw-why]').value.trim());
    }
    return fetch('repair_warranty', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j.ok) { throw new Error(j.error || 'บันทึกประกันไม่สำเร็จ'); }
        return true;
      });
  }

  // ─ ส่งแล้ว ─────────────────────────────────────────────────────────────────
  function send(card, btn) {
    var carrierEl = card.querySelector('[data-sl-carrier]');
    var trackEl = card.querySelector('[data-sl-track]');
    var date = card.querySelector('[data-sl-date]').value;
    var carrier = carrierEl.value;
    var track = trackEl.value.trim();
    var who = ($('mn_sl') || {}).getAttribute ? $('mn_sl').getAttribute('data-recorder') : '';
    if (!carrier) { alertBox('เลือกขนส่งก่อน', 'warning', function () { carrierEl.focus(); }); return; }
    if (!track && NO_TRACK.test(carrier)) { track = '-'; }
    if (!track) { alertBox('ใส่เลข Tracking', 'warning', function () { trackEl.focus(); }); return; }
    if (!date) { alertBox('ใส่วันที่ส่ง', 'warning'); return; }
    if (!who) { alertBox('ไม่พบชื่อผู้บันทึกจาก session ติดต่อผู้ดูแลระบบ', 'danger'); return; }
    var rwSel = card.querySelector('[data-sl-rw]');
    if (rwSel && +rwSel.value === 0 && !card.querySelector('[data-sl-rw-why]').value.trim()) {
      alertBox('ใส่เหตุผลที่ไม่ให้ประกัน', 'warning', function () { card.querySelector('[data-sl-rw-why]').focus(); });
      return;
    }
    if (card.querySelector('.mn-sl-rw.is-need')) {
      alertBox('งานอนุมัติซ่อม ต้องบันทึกประกันงานซ่อมก่อนส่งคืน กดปุ่ม "บันทึกประกัน" ในการ์ดนี้', 'warning');
      return;
    }
    try { localStorage.setItem(LAST_KEY, carrier); } catch (e) { /* ignore */ }
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-circle-o-notch fa-spin" aria-hidden="true"></i>';
    var id = card.getAttribute('data-id');
    var spare = card.getAttribute('data-kind') === 'spare';
    var go = spare ? Promise.resolve(true) : rwSave(card, date);
    go.then(function () {
      var q = spare
        ? 'update_logistic?id=' + encodeURIComponent(id) + '&logis_date=' + encodeURIComponent(date) + '&logis_logistics=' + encodeURIComponent(carrier)
          + '&logis_tracking=' + encodeURIComponent(track) + '&logis_sendby=' + encodeURIComponent(who)
        : 'update_logistic_repair?id=' + encodeURIComponent(id) + '&trp_send_date=' + encodeURIComponent(date) + '&trp_logistics=' + encodeURIComponent(carrier)
          + '&trp_tracking=' + encodeURIComponent(track) + '&trp_sendby=' + encodeURIComponent(who);
      window.location.href = q;
    }).catch(function (e) {
      btn.disabled = false;
      btn.textContent = 'ส่งแล้ว';
      alertBox(e && e.message ? e.message : 'บันทึกไม่สำเร็จ', 'danger');
    });
  }

  // ─ เปลี่ยนเครื่องสำรอง ─────────────────────────────────────────────────────
  function swapSave(card) {
    var sel = card.querySelector('[data-sl-swap]');
    var oldSn = card.getAttribute('data-sn');
    if (sel.value === oldSn) { card.querySelector('.mn-sl-swap').hidden = true; return; }
    window.location.href = 'update_change_spare?tsp_id=' + encodeURIComponent(card.getAttribute('data-id'))
      + '&trp_id=' + encodeURIComponent(card.getAttribute('data-trp') || 0)
      + '&tsp_ts_id=' + encodeURIComponent(card.getAttribute('data-ts') || 0)
      + '&tsp_product=' + encodeURIComponent(card.getAttribute('data-product') || '')
      + '&tsp_snNew=' + encodeURIComponent(sel.value)
      + '&tsp_snOld=' + encodeURIComponent(oldSn);
  }

  function init() {
    doc.addEventListener('click', function (ev) {
      var t = ev.target.closest('[data-sl-tab]');
      if (t) {
        tab = t.getAttribute('data-sl-tab');
        Array.prototype.forEach.call(doc.querySelectorAll('[data-sl-tab]'), function (b) { b.classList.toggle('is-on', b === t); });
        filter();
        return;
      }
      var b = ev.target.closest('[data-sl-act]');
      if (!b) { return; }
      var card = b.closest('.mn-sl-card');
      var act = b.getAttribute('data-sl-act');
      if (act === 'send') { send(card, b); }
      else if (act === 'note') { var n = card.querySelector('.mn-sl-note'); if (n) { n.hidden = !n.hidden; } }
      else if (act === 'addr' && typeof window.editAddress === 'function') { window.editAddress(+b.getAttribute('data-ts-id'), b.getAttribute('data-addr') || ''); }
      else if (act === 'swap') { var s = card.querySelector('.mn-sl-swap'); s.hidden = !s.hidden; }
      else if (act === 'swap-cancel') { card.querySelector('.mn-sl-swap').hidden = true; }
      else if (act === 'swap-save') { swapSave(card); }
    });
    doc.addEventListener('change', function (ev) {
      var t = ev.target;
      if (t.matches('[data-sl-carrier]')) { syncTrack(t); }
      if (t.matches('[data-sl-rw]')) {
        var why = t.closest('.mn-sl-card').querySelector('[data-sl-rw-why]');
        why.hidden = +t.value !== 0;
        if (!why.hidden) { why.focus(); }
      }
    });
    // Enter ในช่อง Tracking = ส่งแล้ว (ยิงเครื่องอ่านบาร์โค้ดแล้วจบเลย)
    doc.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter' && ev.target.matches && ev.target.matches('[data-sl-track]')) {
        ev.preventDefault();
        var card = ev.target.closest('.mn-sl-card');
        send(card, card.querySelector('[data-sl-act="send"]'));
      }
    });
    var q = $('mn_sl_q');
    if (q) { q.addEventListener('input', filter); }
    presetCarriers();
    // ระยะบนตามความสูงจริงของแถบเมนู (มือถือแถบเมนูสูงสองแถว บังแท็บ)
    var fitTop = function () {
      var h = doc.querySelector('.header');
      var c = doc.querySelector('.mn-status-logistic-page .content');
      if (h && c) { c.style.setProperty('padding-top', (h.offsetHeight + 16) + 'px', 'important'); }
    };
    fitTop();
    window.addEventListener('resize', fitTop);
  }

  if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
