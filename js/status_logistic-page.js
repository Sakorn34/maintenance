/**
 * หน้า status_logistic (รอส่งพัสดุ) — 2 การ์ด เครื่องซ่อม / เครื่องสำรอง
 *  - กดแถว = หน้าต่างบันทึกส่ง: ค่ายขนส่ง → หมายเลขพัสดุ (วันที่ = วันนี้ ผู้บันทึก = คนที่ล็อกอิน แสดงอย่างเดียว)
 *  - ขนส่งตั้งเจ้าที่ใช้ล่าสุดให้ (localStorage) | ลูกค้ารับเอง/พนักงานส่ง ไม่ต้องมีเลขพัสดุ
 *  - เครื่องซ่อมงานอนุมัติซ่อม: เลือกประกันงานซ่อมในหน้าต่าง → บันทึกผ่าน repair_warranty ก่อน แล้วไป update_logistic_repair
 *  - เครื่องสำรอง: เปลี่ยนเครื่องที่จะส่ง → update_change_spare | แก้ที่อยู่ → editAddress (js/mn-transac-address.js)
 *  - หน้าประวัติ (?view=history): ค้นในรายการ + กดเลขพัสดุ = คัดลอกแล้วเปิดหน้าตรวจของขนส่ง
 * ข้อมูลรายการมาจาก window.MN_SL (status_logistic.php) | URL ปลายทางไม่มีนามสกุล .php
 */
(function () {
  'use strict';
  var doc = document;
  var CFG = window.MN_SL || { items: [], carriers: [], rw: [] };
  var LAST_KEY = 'mn_sl_last_carrier';
  var NO_TRACK = /^(customer|emp)$/i; // ลูกค้ารับเอง / พนักงานส่งเอง ไม่มีเลขพัสดุ

  function $(id) { return doc.getElementById(id); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function alertBox(msg, variant, onClose) {
    if (typeof window.mnModalAlert === 'function') { window.mnModalAlert(String(msg), { variant: variant || 'warning', onClose: onClose }); }
    else { window.alert(String(msg)); if (onClose) { onClose(); } }
  }
  function lastCarrier() { try { return localStorage.getItem(LAST_KEY) || ''; } catch (e) { return ''; } }
  function copy(text) {
    if (navigator.clipboard && window.isSecureContext) { return navigator.clipboard.writeText(text); }
    var t = doc.createElement('textarea');
    t.value = text; t.style.position = 'fixed'; t.style.opacity = '0';
    doc.body.appendChild(t); t.select();
    try { doc.execCommand('copy'); } catch (e) { /* ignore */ }
    doc.body.removeChild(t);
    return Promise.resolve();
  }

  // ─ ค้นหา (กรองทั้งสองการ์ด) ─────────────────────────────────────────────
  function filter() {
    var q = String(($('mn_sl_q') || {}).value || '').trim().toLowerCase();
    Array.prototype.forEach.call(doc.querySelectorAll('[data-box]'), function (box) {
      var shown = 0, total = 0;
      Array.prototype.forEach.call(box.querySelectorAll('[data-sl-open]'), function (r) {
        total++;
        var ok = !q || r.getAttribute('data-q').indexOf(q) >= 0;
        r.parentNode.hidden = !ok;
        if (ok) { shown++; }
      });
      var empty = box.querySelector('[data-empty]');
      if (total > 0) { empty.hidden = shown > 0; }
      box.querySelector('[data-count]').textContent = q ? shown + '/' + total : total;
    });
  }

  // ─ หน้าต่างบันทึกส่ง ─────────────────────────────────────────────────────
  var OV = null, cur = null;
  function overlay() {
    if (OV) { return OV; }
    OV = doc.createElement('div');
    OV.className = 'mn-modal-overlay mn-sl-ov';
    OV.setAttribute('role', 'dialog');
    OV.setAttribute('aria-modal', 'true');
    OV.innerHTML = '<div class="mn-modal-dialog mn-modal mn-sl-dlg">'
      + '<div class="mn-modal-header"><span class="mn-sl-dlg-ic"><i class="fa fa-truck" aria-hidden="true"></i></span><span class="mn-sl-dlg-t"></span>'
      + '<button type="button" class="mn-sl-x" data-sl-x aria-label="ปิด"><i class="fa fa-times" aria-hidden="true"></i></button></div>'
      + '<div class="mn-modal-body mn-sl-dlg-b"></div>'
      + '<div class="mn-modal-footer"><button type="button" class="mn-modal-btn mn-modal-btn--secondary" data-sl-x>ยกเลิก</button>'
      + '<button type="button" class="mn-modal-btn mn-modal-btn--primary" data-sl-save><i class="fa fa-check" aria-hidden="true"></i> บันทึกส่ง</button></div></div>';
    doc.body.appendChild(OV);
    OV.addEventListener('click', function (e) {
      if (e.target === OV || e.target.closest('[data-sl-x]')) { close(); }
    });
    doc.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && OV.classList.contains('mn-modal-overlay--open') && !doc.querySelector('.mn-modal-overlay--open:not(.mn-sl-ov)')) { close(); }
    });
    return OV;
  }
  function close() { if (OV) { OV.classList.remove('mn-modal-overlay--open'); } cur = null; }

  function open(idx) {
    var it = CFG.items[idx];
    if (!it) { return; }
    cur = it;
    var o = overlay();
    var spare = it.kind === 'spare';
    o.querySelector('.mn-sl-dlg-t').textContent = spare ? 'ส่งเครื่องสำรอง' : 'ส่งคืนเครื่องซ่อม';
    o.querySelector('.mn-sl-dlg-ic').className = 'mn-sl-dlg-ic is-' + it.kind;
    var h = '';
    // เครื่อง
    h += '<div class="mn-sl-dev"><div class="mn-sl-dev__co"><a href="detail_job?ts_id=' + it.ts_id + '" target="_blank" rel="noopener" title="เปิดใบงาน">' + esc(it.customer) + '</a>'
      + (it.mtn ? ' <span>' + esc(it.mtn) + '</span>' : '') + '</div>'
      + '<div class="mn-sl-dev__pd">' + esc(it.product) + ' <b>' + esc(it.sn || '-') + '</b></div>';
    if (!spare && it.firm_sum) {
      h += '<div class="mn-sl-dev__firm ' + (it.firm === 'อนุมัติซ่อม' ? 'is-yes' : 'is-no') + '"><i class="fa ' + (it.firm === 'อนุมัติซ่อม' ? 'fa-wrench' : 'fa-comment-o') + '" aria-hidden="true"></i> ' + esc(it.firm_sum) + '</div>';
    }
    if (spare && it.badge) { h += '<div class="mn-sl-dev__firm is-warn"><i class="fa fa-repeat" aria-hidden="true"></i> ' + esc(it.badge) + '</div>'; }
    if (it.note) { h += '<div class="mn-sl-dev__note"><i class="fa fa-comment-o" aria-hidden="true"></i> ' + esc(it.note) + '</div>'; }
    h += '</div>';
    // ผู้รับ
    var addrText = [[it.rname, it.rtel].filter(Boolean).join(' '), it.addr].filter(Boolean).join('\n');
    h += '<div class="mn-sl-to"><div class="mn-sl-to__h"><span>ผู้รับ</span>'
      + '<button type="button" class="mn-sl-link" data-sl-copy' + (addrText ? '' : ' hidden') + '><i class="fa fa-clipboard" aria-hidden="true"></i> คัดลอก</button>'
      + '<button type="button" class="mn-sl-link" data-sl-addr><i class="fa fa-map-marker" aria-hidden="true"></i> แก้ที่อยู่</button></div>'
      + (it.rname || it.rtel ? '<b>' + esc([it.rname, it.rtel].filter(Boolean).join('  ')) + '</b><br>' : '')
      + (it.addr ? esc(it.addr) : '<span class="mn-sl-mu">ไม่มีที่อยู่จัดส่ง กด "แก้ที่อยู่"</span>') + '</div>';
    // เปลี่ยนเครื่องสำรองที่จะส่ง
    if (spare && it.opts && it.opts.length) {
      h += '<div class="mn-sl-f"><label for="sl_swap">เครื่องที่จะส่ง</label><div class="mn-sl-inl"><select id="sl_swap" class="mn-sl-in">'
        + '<option value="' + esc(it.sn) + '">' + esc(it.sn) + ' (เดิม)</option>'
        + it.opts.map(function (s) { return '<option value="' + esc(s) + '">' + esc(s) + '</option>'; }).join('')
        + '</select><button type="button" class="mn-sl-btn is-ghost" data-sl-swap hidden>เปลี่ยนเครื่อง</button></div></div>';
    }
    // ประกันงานซ่อม
    if (!spare && it.rw === 'done') {
      h += '<div class="mn-sl-f"><label>ประกันงานซ่อม</label><div class="mn-sl-rwdone"><i class="fa fa-shield" aria-hidden="true"></i> ' + esc(it.rw_label)
        + ' <button type="button" class="mn-sl-link" data-rw-open="' + it.id + '">แก้</button></div></div>';
    } else if (!spare && it.rw === 'pick') {
      h += '<div class="mn-sl-f"><label for="sl_rw">ประกันงานซ่อม</label><div class="mn-sl-inl"><select id="sl_rw" class="mn-sl-in">'
        + CFG.rw.map(function (r) { return '<option value="' + r.m + '"' + (r.m === CFG.rwDefault ? ' selected' : '') + '>' + esc(r.label) + '</option>'; }).join('')
        + '<option value="0">ไม่ให้ประกัน</option></select></div>'
        + '<input type="text" id="sl_rw_why" class="mn-sl-in" placeholder="เหตุผลที่ไม่ให้ประกัน" hidden />'
        + '<small class="mn-sl-mu">ครอบคลุมเฉพาะ: ' + esc((it.rw_parts || []).join(', ')) + '</small></div>';
    } else if (!spare && it.rw === 'need') {
      h += '<div class="mn-sl-f"><label>ประกันงานซ่อม</label><div class="mn-sl-rwneed"><i class="fa fa-exclamation-circle" aria-hidden="true"></i> งานอนุมัติซ่อม ต้องบันทึกประกันก่อนส่งคืน'
        + ' <button type="button" class="mn-sl-btn is-ghost" data-rw-open="' + it.id + '"><i class="fa fa-shield" aria-hidden="true"></i> บันทึกประกัน</button></div></div>';
    }
    // ขนส่ง + เลขพัสดุ
    h += '<div class="mn-sl-f2">'
      + '<div class="mn-sl-f"><label for="sl_carrier">ค่ายขนส่ง</label><select id="sl_carrier" class="mn-sl-in"><option value="">เลือกขนส่ง</option>'
      + CFG.carriers.map(function (c) { return '<option value="' + esc(c) + '">' + esc(c) + '</option>'; }).join('') + '</select></div>'
      + '<div class="mn-sl-f"><label for="sl_track">หมายเลขพัสดุ</label><input type="text" id="sl_track" class="mn-sl-in" autocomplete="off" placeholder="ยิงบาร์โค้ดหรือพิมพ์" value="' + esc(it.tracking && it.tracking !== '0' ? it.tracking : '') + '" /></div>'
      + '</div>'
      + '<div class="mn-sl-meta"><span><i class="fa fa-calendar" aria-hidden="true"></i> วันที่ส่ง <b>' + esc(CFG.todayTh) + '</b></span>'
      + '<span><i class="fa fa-user" aria-hidden="true"></i> ผู้บันทึก <b>' + esc(CFG.recorder || '-') + '</b></span></div>';
    o.querySelector('.mn-sl-dlg-b').innerHTML = h;
    var save = o.querySelector('[data-sl-save]');
    save.disabled = false;
    save.innerHTML = '<i class="fa fa-check" aria-hidden="true"></i> ' + (spare ? 'บันทึกส่ง' : 'บันทึกส่งคืน');

    var car = $('sl_carrier');
    var last = lastCarrier();
    if (last && CFG.carriers.indexOf(last) >= 0) { car.value = last; }
    syncTrack();
    o.classList.add('mn-modal-overlay--open');
    (car.value ? $('sl_track') : car).focus();
  }

  function syncTrack() {
    var car = $('sl_carrier'), t = $('sl_track');
    if (!car || !t) { return; }
    var no = NO_TRACK.test(car.value);
    t.placeholder = no ? 'ไม่ต้องมีเลขพัสดุ' : 'ยิงบาร์โค้ดหรือพิมพ์';
    t.closest('.mn-sl-f').classList.toggle('is-off', no);
  }

  // ─ ประกันงานซ่อม → repair_warranty ─────────────────────────────────────
  function rwSave(it) {
    var sel = $('sl_rw');
    if (!sel) { return Promise.resolve(true); }
    var months = +sel.value;
    var fd = new FormData();
    fd.append('trp_id', it.id);
    fd.append('months', months);
    fd.append('start', CFG.today);
    if (months > 0) { (it.rw_parts || []).forEach(function (p) { fd.append('parts[]', p); }); }
    else { fd.append('none_reason', $('sl_rw_why').value.trim()); }
    return fetch('repair_warranty', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (j) { if (!j.ok) { throw new Error(j.error || 'บันทึกประกันไม่สำเร็จ'); } return true; });
  }

  // ─ บันทึกส่ง ────────────────────────────────────────────────────────────
  function send() {
    var it = cur;
    if (!it) { return; }
    var car = $('sl_carrier'), trk = $('sl_track');
    var carrier = car.value, track = trk.value.trim();
    var who = CFG.recorder || '';
    if (!carrier) { alertBox('เลือกค่ายขนส่งก่อน', 'warning', function () { car.focus(); }); return; }
    if (!track && NO_TRACK.test(carrier)) { track = '-'; }
    if (!track) { alertBox('ใส่หมายเลขพัสดุ', 'warning', function () { trk.focus(); }); return; }
    if (!who) { alertBox('ไม่พบชื่อผู้บันทึกจาก session ติดต่อผู้ดูแลระบบ', 'danger'); return; }
    if (it.kind === 'repair' && it.rw === 'need') {
      alertBox('งานอนุมัติซ่อม ต้องบันทึกประกันงานซ่อมก่อนส่งคืน กดปุ่ม "บันทึกประกัน"', 'warning'); return;
    }
    var rw = $('sl_rw');
    if (rw && +rw.value === 0 && !$('sl_rw_why').value.trim()) {
      alertBox('ใส่เหตุผลที่ไม่ให้ประกัน', 'warning', function () { $('sl_rw_why').focus(); }); return;
    }
    var swap = $('sl_swap');
    if (swap && swap.value !== it.sn) {
      alertBox('เลือกเครื่องสำรองใหม่ไว้ กด "เปลี่ยนเครื่อง" ก่อน แล้วค่อยบันทึกส่ง', 'warning'); return;
    }
    try { localStorage.setItem(LAST_KEY, carrier); } catch (e) { /* ignore */ }
    var btn = OV.querySelector('[data-sl-save]');
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-circle-o-notch fa-spin" aria-hidden="true"></i> กำลังบันทึก';
    var go = it.kind === 'spare' ? Promise.resolve(true) : rwSave(it);
    go.then(function () {
      var d = CFG.today;
      window.location.href = it.kind === 'spare'
        ? 'update_logistic?id=' + encodeURIComponent(it.id) + '&logis_date=' + encodeURIComponent(d) + '&logis_logistics=' + encodeURIComponent(carrier)
          + '&logis_tracking=' + encodeURIComponent(track) + '&logis_sendby=' + encodeURIComponent(who)
        : 'update_logistic_repair?id=' + encodeURIComponent(it.id) + '&trp_send_date=' + encodeURIComponent(d) + '&trp_logistics=' + encodeURIComponent(carrier)
          + '&trp_tracking=' + encodeURIComponent(track) + '&trp_sendby=' + encodeURIComponent(who);
    }).catch(function (e) {
      btn.disabled = false;
      btn.innerHTML = '<i class="fa fa-check" aria-hidden="true"></i> บันทึกส่ง';
      alertBox(e && e.message ? e.message : 'บันทึกไม่สำเร็จ', 'danger');
    });
  }

  function swapSave() {
    var it = cur, sel = $('sl_swap');
    if (!it || !sel || sel.value === it.sn) { return; }
    window.location.href = 'update_change_spare?tsp_id=' + encodeURIComponent(it.id)
      + '&trp_id=' + encodeURIComponent(it.trp || 0)
      + '&tsp_ts_id=' + encodeURIComponent(it.tsp_ts || 0)
      + '&tsp_product=' + encodeURIComponent(it.product || '')
      + '&tsp_snNew=' + encodeURIComponent(sel.value)
      + '&tsp_snOld=' + encodeURIComponent(it.sn);
  }

  function init() {
    doc.addEventListener('click', function (ev) {
      var r = ev.target.closest('[data-sl-open]');
      if (r) { open(+r.getAttribute('data-sl-open')); return; }
      if (ev.target.closest('[data-sl-save]')) { send(); return; }
      if (ev.target.closest('[data-sl-swap]')) { swapSave(); return; }
      if (ev.target.closest('[data-sl-copy]') && cur) {
        copy([[cur.rname, cur.rtel].filter(Boolean).join(' '), cur.customer, cur.addr].filter(Boolean).join('\n')).then(function () {
          var b = ev.target.closest('[data-sl-copy]');
          b.innerHTML = '<i class="fa fa-check" aria-hidden="true"></i> คัดลอกแล้ว';
          setTimeout(function () { b.innerHTML = '<i class="fa fa-clipboard" aria-hidden="true"></i> คัดลอก'; }, 1500);
        });
        return;
      }
      if (ev.target.closest('[data-sl-addr]') && cur && typeof window.editAddress === 'function') {
        window.editAddress(cur.ts_id, cur.addr_raw || '');
        return;
      }
      var trk = ev.target.closest('[data-trk]');
      if (trk) {
        copy(trk.getAttribute('data-trk'));
        var url = trk.getAttribute('data-url');
        if (url) { window.open(url, '_blank', 'noopener'); }
        trk.classList.add('is-copied');
        setTimeout(function () { trk.classList.remove('is-copied'); }, 1200);
      }
    });
    doc.addEventListener('change', function (ev) {
      var t = ev.target;
      if (t.id === 'sl_carrier') { syncTrack(); if (t.value) { $('sl_track').focus(); } }
      if (t.id === 'sl_rw') { var why = $('sl_rw_why'); why.hidden = +t.value !== 0; if (!why.hidden) { why.focus(); } }
      if (t.id === 'sl_swap') { OV.querySelector('[data-sl-swap]').hidden = t.value === (cur ? cur.sn : ''); }
    });
    // Enter ในช่องเลขพัสดุ = บันทึก (ยิงบาร์โค้ดแล้วจบเลย)
    doc.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter' && ev.target.id === 'sl_track') { ev.preventDefault(); send(); }
    });
    var q = $('mn_sl_q');
    if (q) { q.addEventListener('input', filter); }
    // ค้นในหน้าประวัติ
    var hq = $('mn_sl_hq');
    if (hq) {
      hq.addEventListener('input', function () {
        var v = hq.value.trim().toLowerCase(), shown = 0;
        Array.prototype.forEach.call(doc.querySelectorAll('.mn-sl-hrow[data-q]'), function (r) {
          var ok = !v || r.getAttribute('data-q').indexOf(v) >= 0;
          r.hidden = !ok;
          if (ok) { shown++; }
        });
        var none = $('mn_sl_hnone');
        if (none) { none.hidden = shown > 0; }
      });
    }
    // ระยะบนตามความสูงจริงของแถบเมนู (มือถือแถบเมนูสูงสองแถว)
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
