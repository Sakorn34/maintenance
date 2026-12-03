/**
 * วัตถุประสงค์และขอบเขต:
 * ตัวช่วยกรอกหน้าเปิดใบซ่อม (add_job) — ทำงานต่อจาก js/add_job-form.js ไม่แก้ flow บันทึกเดิม
 *  1. พิมพ์ S/N → เติมรุ่น/ลูกค้าให้ + ป้ายประกัน ประวัติซ่อม
 *  2. S/N มีงานที่ยังไม่ปิด → เตือน
 *  3. เลือกบริษัท → ผู้ติดต่อเดิม / ที่อยู่ส่งสำรองเดิม / งานที่เพิ่มเครื่องได้
 *  4. เลือกรุ่น → แนะนำเครื่องสำรองที่ว่าง + เตือนสำรองที่ยังค้างกับลูกค้า
 *  5. ปุ่มอาการของรุ่น (cl_symptom) กดเลือก/ยกเลิก → sym_mtnN ส่งไปเก็บกับใบงาน หน้าประเมินติ๊กให้ล่วงหน้า (ไม่แตะช่องอาการที่พิมพ์)
 *  8. จัดรูปแบบเบอร์โทร
 *  9. ตรวจก่อนบันทึกรวดเดียว (ช่องขาด, S/N ซ้ำ) — กันกดซ้ำอยู่ใน add_job-form.js
 * 10. เก็บร่างอัตโนมัติ (localStorage) กู้คืนได้
 * ข้อมูลจาก add_job_assist (JSON อ่านอย่างเดียว)
 */
(function () {
  'use strict';

  var ROWS = 8;
  var API = 'add_job_assist';
  var DRAFT_KEY = 'mn_addjob_draft_v1:' + ((document.getElementById('ts_user_recive') || {}).value || '');
  var DRAFT_MAX_AGE = 3 * 86400000;
  var doc = document;

  function $(id) { return doc.getElementById(id); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
  function val(id) { var el = $(id); return el ? String(el.value).trim() : ''; }
  function setVal(id, v, onlyEmpty) {
    var el = $(id);
    if (!el || (onlyEmpty && String(el.value).trim() !== '')) { return false; }
    el.value = v;
    return true;
  }
  function isNewMode() { return val('add_job_mode') !== 'existing'; }
  function rowCount() { return typeof window.mnAddJobRowCount === 'function' ? window.mnAddJobRowCount() : 1; }

  /**
   * ผู้ใช้เลือกเตรียมส่งเครื่องสำรองหรือไม่ (mn_aj_spare_want — ค่า no = ไม่เตรียมเลย)
   * Return: true = ต้องกรอกข้อมูลจัดส่ง / S/N สำรองตามเดิม
   */
  function sparePrepareWanted() {
    var no = doc.querySelector('input[name="mn_aj_spare_want"][value="no"]');
    return !(no && no.checked);
  }

  /**
   * ล้างเฉพาะข้อมูลจัดส่งเครื่องสำรองและ S/N สำรอง (ไม่แตะลูกค้า/เครื่องซ่อม)
   * ใช้เมื่อเลือกไม่เตรียมเครื่องสำรอง เพื่อไม่ให้ค่าเก่าติด POST
   */
  function clearSparePrepareData() {
    var r1 = $('ts_radio_address1');
    var r2 = $('ts_radio_address2');
    if (r1) { r1.checked = false; }
    if (r2) { r2.checked = false; }
    ['ts_address_name', 'ts_address_tel', 'ts_address1', 'ts_address2'].forEach(function (id) {
      var el = $(id);
      if (el) { el.value = ''; el.classList.remove('mn-aj-miss'); }
    });
    var i;
    for (i = 1; i <= ROWS; i++) {
      var sp = $('sn_sp' + i);
      var spAt = $('sn_spAT' + i);
      if (sp) {
        sp.value = '';
        if (sp.options && sp.options.length) { sp.selectedIndex = 0; }
      }
      if (spAt) {
        spAt.value = '';
        if (spAt.options && spAt.options.length) { spAt.selectedIndex = 0; }
      }
    }
  }
  function alertBox(msg, variant) {
    if (typeof window.mnModalAlert === 'function') { window.mnModalAlert(msg, { variant: variant || 'warning' }); } else { window.alert(msg); }
  }
  function getJson(params) {
    var q = [];
    for (var k in params) { if (Object.prototype.hasOwnProperty.call(params, k)) { q.push(encodeURIComponent(k) + '=' + encodeURIComponent(params[k])); } }
    return fetch(API + '?' + q.join('&'), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
      .then(function (j) { if (!j || !j.ok) { throw new Error('bad'); } return j.info; });
  }
  /** เปลี่ยนค่า select แล้วยิง change ให้ handler jQuery เดิม (โหลดรายการเครื่องสำรอง) ทำงาน */
  function fireChange(el) {
    if (window.jQuery) { window.jQuery(el).trigger('change'); } else { el.dispatchEvent(new Event('change', { bubbles: true })); }
  }
  function slot(afterEl, id, cls) {
    var box = $(id);
    if (!box && afterEl) {
      box = doc.createElement('div');
      box.id = id;
      box.className = cls;
      box.hidden = true;
      afterEl.parentNode.insertBefore(box, afterEl.nextSibling);
    }
    return box;
  }
  /** แถวเต็มความกว้างใต้รายการเครื่องที่ i (ข้อมูล S/N + เครื่องสำรองแนะนำ) — คอลัมน์ S/N แคบเกินจะใส่ในช่อง */
  function rowBox(i, kind) {
    var id = 'aj_' + kind + i;
    if ($(id)) { return $(id); }
    var tr = $('aj_row' + i);
    if (!tr) {
      var item = $('sn_mtn' + i);
      var itemTr = item ? item.closest('tr') : null;
      if (!itemTr) { return null; }
      tr = doc.createElement('tr');
      tr.id = 'aj_row' + i;
      tr.className = 'mn-aj-row';
      tr.innerHTML = '<td colspan="4"><div id="aj_sn' + i + '" class="mn-aj-sn" hidden></div><div id="aj_sp' + i + '" class="mn-aj-spare" hidden></div></td>';
      itemTr.parentNode.insertBefore(tr, itemTr.nextSibling);
    }
    return $(id);
  }

  /** แถวเต็มความกว้างใต้ช่องอาการที่ i (ปุ่มอาการที่พบบ่อย) */
  function symBox(i) {
    if ($('aj_sym' + i)) { return $('aj_sym' + i); }
    var ta = $('cause_mtn' + i);
    var taTr = ta ? ta.closest('tr') : null;
    if (!taTr) { return null; }
    var tr = doc.createElement('tr');
    tr.id = 'aj_symrow' + i;
    tr.className = 'mn-aj-row';
    tr.innerHTML = '<td colspan="4"><div id="aj_sym' + i + '" class="mn-aj-chips mn-aj-sym" hidden></div></td>';
    taTr.parentNode.insertBefore(tr, taTr.nextSibling);
    return $('aj_sym' + i);
  }

  /** แถวที่ถูกลบ (Del) ซ่อนกล่องช่วยของแถวนั้นด้วย */
  function syncRows() {
    for (var i = 1; i <= ROWS; i++) {
      var tr = $('aj_row' + i);
      if (tr) { tr.style.display = i <= rowCount() ? '' : 'none'; }
      var spw = $('aj_spwrap' + i);
      if (spw) { spw.hidden = val('pd_mtn' + i) === ''; }
      var symTr = $('aj_symrow' + i);
      if (symTr) { symTr.style.display = i <= rowCount() ? '' : 'none'; }
      if (i > rowCount()) {
        delete snInfo[i];
        if ($('sym_mtn' + i)) { $('sym_mtn' + i).value = ''; }
        ['aj_sn', 'aj_sp', 'aj_sym'].forEach(function (k) { var b = $(k + i); if (b) { b.hidden = true; b.innerHTML = ''; } });
      }
    }
  }

  function show(box, html) {
    if (!box) { return; }
    box.innerHTML = html || '';
    box.hidden = !html;
  }

  // ─ 1-2. S/N → รุ่น ลูกค้า ประวัติ งานค้าง ประกัน ─────────────────────────

  var snSeq = {};
  var SN_BAD = /^[-0.\/_\s]*$/;

  function productOption(sel, name) {
    var n = String(name || '').trim().toLowerCase();
    if (!n) { return null; }
    for (var i = 0; i < sel.options.length; i++) {
      if (String(sel.options[i].value).trim().toLowerCase() === n) { return sel.options[i].value; }
    }
    return null;
  }

  // ลูกค้าที่ระบบเติมให้เอง มาจากเครื่องแถวไหน (ผู้ใช้แก้เองแล้ว = ไม่ยุ่ง)
  var autoCo = { row: 0, key: '' };
  function coKeyNow() { return val('ts_enduser_com') + '|' + val('ts_security_com'); }

  /** เติมลูกค้าจาก S/N แถว i — ยึดเครื่องลำดับแรกสุด (หลายเครื่องตอบกลับไม่พร้อมกัน) */
  function fillCompany(info, i) {
    if (!isNewMode() || (!info.enduser && !info.security)) { return ''; }
    var key = (info.enduser || '') + '|' + (info.security || '');
    var empty = val('ts_enduser_com') === '' && val('ts_security_com') === '';
    var replace = !empty && autoCo.row > i && coKeyNow() === autoCo.key && key !== autoCo.key;
    if (!empty && !replace) { return ''; }
    var mode = info.security ? 'security' : 'enduser';
    var radio = $(mode === 'security' ? 'ts_customer_group2' : 'ts_customer_group1');
    if (!radio || typeof window.add_hideCustomer !== 'function') { return ''; }
    radio.checked = true;
    window.add_hideCustomer(mode);
    $('ts_enduser_com').value = info.enduser || '';
    $('ts_security_com').value = info.security || '';
    autoCo = { row: i, key: key };
    loadCompanySoon();
    // แถวอื่นที่แสดงไปแล้ว เช็กใหม่ว่าลูกค้าตรงไหม
    for (var k = 1; k <= ROWS; k++) { if (k !== i && snInfo[k]) { coMismatch(k); } }
    return 'ลูกค้า';
  }

  var snInfo = {};
  /** เครื่องแถว i เคยอยู่กับลูกค้าคนละรายกับใบนี้ → ข้อความเตือนใต้แถว */
  function coMismatch(i) {
    var info = snInfo[i];
    var box = $('aj_sn' + i);
    if (!box) { return; }
    var old = box.querySelector('.mn-aj-comis');
    if (old) { old.parentNode.removeChild(old); }
    if (!info || (!info.enduser && !info.security) || coKeyNow() === '|') { return; }
    if ((info.enduser || '') + '|' + (info.security || '') === coKeyNow()) { return; }
    var d = doc.createElement('div');
    d.className = 'mn-aj-line is-warn mn-aj-comis';
    d.innerHTML = '<i class="fa fa-exclamation-triangle" aria-hidden="true"></i> เครื่องนี้เคยอยู่กับ ' + esc([info.enduser, info.security].filter(Boolean).join(' / '))
      + ' (' + esc(info.customer_from) + ') ไม่ตรงกับลูกค้าในใบนี้';
    box.insertBefore(d, box.firstChild);
    box.hidden = false;
  }

  function snLookup(i) {
    var input = $('sn_mtn' + i);
    if (!input) { return; }
    var sn = String(input.value).trim().toUpperCase();
    var box = rowBox(i, 'sn');
    markDupSn();
    if (sn === '' || SN_BAD.test(sn) || sn.length < 4) { show(box, ''); return; }
    var my = snSeq[i] = (snSeq[i] || 0) + 1;
    show(box, '<span class="mn-aj-note"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i> กำลังหาข้อมูลเครื่อง</span>');
    getJson({ a: 'sn', sn: sn }).then(function (info) {
      if (my !== snSeq[i]) { return; }
      var filled = [];
      var sel = $('pd_mtn' + i);
      var html = '';
      if (info.product && sel) {
        var opt = productOption(sel, info.product);
        if (opt && sel.value === '') {
          sel.value = opt;
          fireChange(sel);
          filled.push('รุ่น');
        } else if (!opt) {
          html += '<div class="mn-aj-line is-warn"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> รุ่น "' + esc(info.product) + '" (' + esc(info.product_from) + ') ไม่มีในรายการ เลือกเอง</div>';
        }
      }
      snInfo[i] = info;
      if (filled.length) { filled[0] = 'รุ่นจาก' + info.product_from; }
      if (fillCompany(info, i)) { filled.push('ลูกค้าจาก' + info.customer_from); }
      if (filled.length) {
        html += '<div class="mn-aj-line is-ok"><i class="fa fa-check" aria-hidden="true"></i> เติม' + esc(filled.join(', ')) + ' ให้แล้ว</div>';
      }
      if (info.open && info.open.length) {
        html += info.open.map(function (o) {
          return '<div class="mn-aj-line is-bad"><i class="fa fa-exclamation-circle" aria-hidden="true"></i> เครื่องนี้มีงานค้างอยู่ <a href="detail_job?ts_id=' + o.ts_id
            + '" target="_blank" rel="noopener">' + esc(o.mtn) + '</a> (' + esc(o.status) + ' รับ ' + esc(o.date) + ') ตรวจก่อนเปิดใบใหม่</div>';
        }).join('');
      }
      var chips = [];
      if (info.warranty && info.warranty.value) {
        var wcls = info.warranty.value === 'หมดประกัน' ? 'is-off' : 'is-on';
        chips.push('<span class="mn-aj-badge ' + wcls + '" title="' + esc(info.warranty.hint) + '"><i class="fa fa-shield" aria-hidden="true"></i> ' + esc(info.warranty.value) + '</span>');
      }
      if (info.history && info.history.count) {
        chips.push('<span class="mn-aj-badge"><i class="fa fa-history" aria-hidden="true"></i> ซ่อมมาแล้ว ' + info.history.count + ' ครั้ง ล่าสุด <a href="detail_job?ts_id='
          + info.history.last_ts_id + '" target="_blank" rel="noopener">' + esc(info.history.last_mtn) + '</a> ' + esc(info.history.last_date) + '</span>');
      } else if (info.product || info.enduser) {
        chips.push('<span class="mn-aj-badge"><i class="fa fa-star-o" aria-hidden="true"></i> ไม่เคยส่งซ่อม</span>');
      } else {
        chips.push('<span class="mn-aj-badge"><i class="fa fa-question" aria-hidden="true"></i> ไม่พบ S/N นี้ในระบบ</span>');
      }
      if (info.warranty && info.warranty.hint) { chips.push('<span class="mn-aj-note">' + esc(info.warranty.hint) + '</span>'); }
      show(box, html + '<div class="mn-aj-chips">' + chips.join('') + '</div>');
      coMismatch(i);
      saveDraftSoon();
    }).catch(function () { if (my === snSeq[i]) { show(box, ''); } });
  }

  /** S/N ซ้ำในใบเดียวกัน → กรอบแดง */
  function markDupSn() {
    var seen = {};
    var dup = [];
    for (var i = 1; i <= ROWS; i++) {
      var el = $('sn_mtn' + i);
      if (!el) { continue; }
      el.classList.remove('mn-aj-dup');
      var v = String(el.value).trim().toUpperCase();
      if (i > rowCount() || v === '' || SN_BAD.test(v)) { continue; }
      if (seen[v]) { el.classList.add('mn-aj-dup'); $('sn_mtn' + seen[v]).classList.add('mn-aj-dup'); dup.push(v); } else { seen[v] = i; }
    }
    return dup;
  }

  // ─ 3-4. บริษัท → ผู้ติดต่อ ที่อยู่ งานที่เพิ่มเครื่องได้ สำรองค้าง ─────────

  var coSeq = 0;
  var coTimer = null;
  var coKey = '';
  var coInfo = null;
  var blKey = '';
  var blTimer = null;
  var blSeq = 0;

  function loadCompanySoon() { clearTimeout(coTimer); coTimer = setTimeout(loadCompany, 350); }

  function suggestHasContent() {
    if (coInfo && (coInfo.last_job || (coInfo.jobs && coInfo.jobs.length) || (coInfo.contacts && coInfo.contacts.length)
      || (coInfo.addresses && coInfo.addresses.length) || (coInfo.spares && coInfo.spares.length))) {
      return true;
    }
    var blEl = $('aj_co_blacklist');
    return blEl && !blEl.hidden && blEl.innerHTML !== '';
  }

  function syncCoSuggestPanel() {
    var pan = $('aj_co_suggest');
    if (pan) { pan.hidden = !suggestHasContent(); }
  }

  function showBlacklist(bl) {
    var el = $('aj_co_blacklist');
    if (!el) { return; }
    if (!bl || !bl.reason) {
      el.hidden = true;
      el.innerHTML = '';
      return;
    }
    var where = bl.matched === 'security' ? 'บริษัท รปภ.' : (bl.matched === 'enduser' ? 'End user / หน้างาน' : 'บริษัท');
    el.hidden = false;
    var partial = bl.partial ? ' <span class="mn-aj-bl-partial">(ชื่อตรงขึ้นต้นกับที่พิมพ์)</span>' : '';
    el.innerHTML = '<div class="mn-aj-line is-bad mn-aj-bl" role="alert">'
      + '<div class="mn-aj-bl__title"><i class="fa fa-ban" aria-hidden="true"></i><strong>Blacklist ลูกค้า</strong></div>'
      + '<div class="mn-aj-bl__company">' + esc(bl.company || '') + '</div>'
      + '<div class="mn-aj-bl__meta"><span class="mn-aj-bl-where">' + esc(where) + '</span>' + partial + '</div>'
      + '<p class="mn-aj-bl-reason">' + esc(bl.reason) + '</p></div>';
    syncCoSuggestPanel();
  }

  function loadBlacklistSoon() {
    clearTimeout(blTimer);
    blTimer = setTimeout(loadBlacklist, 320);
  }

  function loadBlacklist() {
    var e = val('ts_enduser_com');
    var s = val('ts_security_com');
    var key = e + '|' + s;
    if (key === blKey) { return; }
    if (!e && !s) {
      blKey = key;
      showBlacklist(null);
      syncCoSuggestPanel();
      return;
    }
    var eLen = e.replace(/\s/g, '').length;
    var sLen = s.replace(/\s/g, '').length;
    if (eLen < 3 && sLen < 3) {
      if (blKey !== '') {
        blKey = '';
        showBlacklist(null);
        syncCoSuggestPanel();
      }
      return;
    }
    var my = ++blSeq;
    getJson({ a: 'blacklist', enduser: e, security: s }).then(function (data) {
      if (my !== blSeq) { return; }
      blKey = key;
      showBlacklist(data.blacklist || null);
    }).catch(function () { /* ไม่รบกวนการพิมพ์ */ });
  }

  function loadCompany() {
    var e = val('ts_enduser_com');
    var s = val('ts_security_com');
    var key = e + '|' + s;
    if (key === coKey) { return; }
    coKey = key;
    for (var k = 1; k <= ROWS; k++) { if (snInfo[k]) { coMismatch(k); } }
    if (!e && !s) {
      coInfo = null;
      var pan = $('aj_co_suggest');
      if (pan) { pan.hidden = true; }
      showBlacklist(null);
      show($('aj_co_actions'), '');
      show($('aj_company'), '');
      show($('aj_contacts'), '');
      show($('aj_addr'), '');
      return;
    }
    var my = ++coSeq;
    getJson({ a: 'company', enduser: e, security: s }).then(function (info) {
      if (my !== coSeq) { return; }
      coInfo = info;
      var pan = $('aj_co_suggest');
      if (pan) { pan.hidden = false; }
      showBlacklist(info.blacklist || null);
      var act = '';
      if (info.last_job && info.last_job.name) {
        act = '<button type="button" class="mn-aj-btn is-sm" data-aj-last-job>'
          + '<i class="fa fa-magic" aria-hidden="true"></i> เติมจากใบงานล่าสุด '
          + esc(info.last_job.mtn) + ' (' + esc(info.last_job.date) + ')</button>';
      }
      show($('aj_co_actions'), act);
      var html = '';
      if (info.jobs && info.jobs.length) {
        html += info.jobs.map(function (j, n) {
          return '<div class="mn-aj-line is-info mn-aj-line--stack">'
            + '<div class="mn-aj-line__body"><i class="fa fa-folder-open-o" aria-hidden="true"></i> '
            + 'ลูกค้ารายนี้มีงานที่ยังเพิ่มเครื่องได้ '
            + '<a href="detail_job?ts_id=' + j.ts_id + '" target="_blank" rel="noopener">' + esc(j.mtn) + '</a> (รับ ' + esc(j.date) + ')</div>'
            + '<div class="mn-aj-line__foot"><button type="button" class="mn-aj-btn is-sm" data-aj-job="' + n + '">เพิ่มเครื่องเข้างานนี้</button></div></div>';
        }).join('');
      }
      if (info.spares && info.spares.length) {
        html += '<div class="mn-aj-line is-warn"><i class="fa fa-cube" aria-hidden="true"></i> เครื่องสำรองที่ยังอยู่กับลูกค้า: '
          + info.spares.map(function (sp) { return '<b>' + esc(sp.sn) + '</b> (งาน ' + esc(sp.mtn) + ' ส่ง ' + esc(sp.sent) + ' ' + esc(sp.state) + ')'; }).join(', ') + '</div>';
      }
      if (!act && !(info.contacts && info.contacts.length) && !html && !(info.spares && info.spares.length)) {
        html = '<p class="mn-aj-note">ยังไม่มีประวัติใบงานของบริษัทนี้ — กรอกข้อมูลผู้แจ้งและที่อยู่เอง</p>';
      }
      show($('aj_company'), html);
      var ch = (info.contacts || []).map(function (c, n) {
        var meta = [c.tel, c.email, c.line].filter(Boolean).join(' · ');
        return '<button type="button" class="mn-aj-chip" data-aj-contact="' + n + '" title="งาน ' + esc(c.mtn) + ' · ' + esc(c.last) + (meta ? ' · ' + meta : '') + '">'
          + '<i class="fa fa-user" aria-hidden="true"></i> ' + esc(c.name) + (c.tel ? ' <small>' + esc(c.tel) + '</small>' : '') + '</button>';
      }).join('');
      show($('aj_contacts'), ch ? '<span class="mn-aj-note">ผู้แจ้งเคยใช้กับบริษัทนี้ — กดเพื่อเติมชื่อ เบอร์ Line อีเมล:</span>' + ch : '');
      var ad = (info.addresses || []).map(function (a, n) {
        return '<button type="button" class="mn-aj-chip is-addr" data-aj-addr="' + n + '" title="ใบงานล่าสุด ' + esc(a.last) + '">'
          + '<i class="fa fa-map-marker" aria-hidden="true"></i> ' + esc(a.name) + (a.tel ? ' ' + esc(a.tel) + ' · ' : ' ') + '<small>' + esc(a.address) + '</small></button>';
      }).join('');
      show($('aj_addr'), ad ? '<span class="mn-aj-note">ที่อยู่ส่งสำรองเคยใช้ — กดเพื่อเติมผู้รับ เบอร์ ที่อยู่:</span>' + ad : '');
      syncCoSuggestPanel();
    }).catch(function () {
      coKey = '';
      blKey = '';
      showBlacklist(null);
      syncCoSuggestPanel();
    });
  }

  function useLastJob(j) {
    if (!j || !j.name) { return; }
    useContact({ name: j.name, tel: j.tel, line: j.line, email: j.email });
    if (j.address) { useAddress(j.address); }
  }

  function useContact(c) {
    var line = unpackReportLine(c.line);
    setVal('ts_report_name', c.name);
    setVal('ts_report_tel', fmtMobile10(c.tel));
    setVal('ts_report_line', line.name);
    setVal('ts_report_line_url', line.url);
    setVal('ts_report_email', c.email);
    setVal('ts_address_name', c.name, true);
    setVal('ts_address_tel', fmtMobile10(c.tel), true);
    saveDraftSoon();
  }

  function useAddress(a) {
    setVal('ts_address_name', a.name);
    setVal('ts_address_tel', fmtMobile10(a.tel));
    setVal('ts_address1', a.address);
    setVal('ts_address2', '');
    saveDraftSoon();
  }

  // ─ 4-5. รุ่น → อาการที่พบบ่อย + เครื่องสำรองแนะนำ ─────────────────────────

  var pdCache = {};

  function productLookup(i) {
    var sel = $('pd_mtn' + i);
    if (!sel) { return; }
    var p = String(sel.value).trim();
    var symEl = symBox(i);
    var spBox = rowBox(i, 'sp');
    var hid = $('sym_mtn' + i);
    // เปลี่ยนรุ่น = อาการชุดเดิมใช้ไม่ได้ ล้างที่เลือกไว้
    if (hid && hid.hasAttribute('data-product') && hid.getAttribute('data-product') !== p) { hid.value = ''; }
    if (hid) { hid.setAttribute('data-product', p); }
    // ช่องเครื่องสำรองแสดงเมื่อเลือกรุ่นเครื่องที่เสียแล้วเท่านั้น
    var spWrap = $('aj_spwrap' + i);
    if (spWrap) { spWrap.hidden = !p; }
    if (!p) { show(symEl, ''); show(spBox, ''); return; }
    var go = pdCache[p] ? Promise.resolve(pdCache[p]) : getJson({ a: 'product', product: p }).then(function (info) { pdCache[p] = info; return info; });
    go.then(function (info) {
      if (String(sel.value).trim() !== p) { return; }
      renderSymptoms(i, info.symptoms || []);
      if (info.spare && info.spare.sn) {
        show(spBox, '<button type="button" class="mn-aj-chip is-spare" data-aj-spare="' + i + '" data-sn="' + esc(info.spare.sn) + '" title="' + esc(info.spare.why) + '">'
          + '<i class="fa fa-lightbulb-o" aria-hidden="true"></i> แนะนำ ' + esc(info.spare.sn) + ' <small>' + esc(info.spare.why) + '</small></button>');
      } else {
        show(spBox, '<span class="mn-aj-note">ไม่มีเครื่องสำรองรุ่นนี้ว่าง</span>');
      }
    }).catch(function () {});
  }

  function symSelected(i) {
    var hid = $('sym_mtn' + i);
    return hid && hid.value ? hid.value.split(',').filter(Boolean) : [];
  }

  /** ปุ่มอาการของรุ่น: กดเลือก/ยกเลิก (เก็บ id ใน sym_mtnN) — ไม่แตะช่องอาการที่ผู้บันทึกพิมพ์ */
  function renderSymptoms(i, list) {
    var el = symBox(i);
    if (!list.length) {
      show(el, '<span class="mn-aj-note">รุ่นนี้ยังไม่ได้ตั้งรายการอาการ <a href="checklist_settings" target="_blank" rel="noopener">ตั้งค่า</a></span>');
      return;
    }
    var sel = symSelected(i);
    show(el, '<span class="mn-aj-note mn-aj-sym__lb">เลือกอาการ (ส่งต่อให้ช่างประเมิน)</span>' + list.map(function (s) {
      var on = sel.indexOf(String(s.id)) >= 0;
      return '<button type="button" class="mn-aj-chip is-sym' + (on ? ' is-on' : '') + '" data-aj-sym="' + i + '" data-id="' + s.id + '" aria-pressed="' + on + '">'
        + (on ? '<i class="fa fa-check" aria-hidden="true"></i> ' : '') + esc(s.name) + '</button>';
    }).join('') + '<a class="mn-aj-sym__edit" href="checklist_settings" target="_blank" rel="noopener" title="ตั้งค่าระบบ → รายการตรวจเช็ครายรุ่น → อาการ"><i class="fa fa-pencil" aria-hidden="true"></i> แก้รายการ</a>');
  }

  function toggleSymptom(i, id) {
    var hid = $('sym_mtn' + i);
    if (!hid) { return; }
    var sel = symSelected(i);
    var k = sel.indexOf(String(id));
    if (k >= 0) { sel.splice(k, 1); } else { sel.push(String(id)); }
    hid.value = sel.join(',');
    var p = val('pd_mtn' + i);
    if (pdCache[p]) { renderSymptoms(i, pdCache[p].symptoms || []); }
    saveDraftSoon();
  }

  /** เลือก S/N สำรองใน select (ถ้ารายการยังโหลดไม่เสร็จ รอสักครู่) */
  function pickSpare(i, sn, tries) {
    var sel = $('sn_sp' + i);
    if (!sel) { return; }
    for (var k = 0; k < sel.options.length; k++) {
      if (sel.options[k].value === sn) { sel.value = sn; saveDraftSoon(); return; }
    }
    if ((tries || 0) < 15) { setTimeout(function () { pickSpare(i, sn, (tries || 0) + 1); }, 200); }
  }

  // ─ 8. เบอร์มือถือ (ช่อง add_job: ตัวเลข 10 หลัก → 000-000-0000) ───────────

  function mobile10Digits(raw) {
    var d = String(raw || '').replace(/\D/g, '');
    if (d.indexOf('66') === 0 && d.length >= 10) { d = '0' + d.slice(2); }
    if (d.length > 10) { d = d.slice(0, 10); }
    return d;
  }

  function fmtMobile10(d) {
    d = mobile10Digits(d);
    if (!d) { return ''; }
    if (d.length <= 3) { return d; }
    if (d.length <= 6) { return d.slice(0, 3) + '-' + d.slice(3); }
    return d.slice(0, 3) + '-' + d.slice(3, 6) + '-' + d.slice(6, 10);
  }

  function phoneMobile10Ok(raw) {
    raw = String(raw || '').trim();
    if (!raw) { return true; }
    var d = mobile10Digits(raw);
    return d.length === 10;
  }

  function bindMobile10(id) {
    var el = $(id);
    if (!el) { return; }
    el.setAttribute('inputmode', 'numeric');
    function refresh(warnOnly) {
      var before = el.value;
      var d = mobile10Digits(el.value);
      el.value = fmtMobile10(d);
      var ok = phoneMobile10Ok(el.value);
      el.classList.toggle('mn-aj-warn', el.value !== '' && !ok);
      el.title = ok || el.value === '' ? '' : 'ใส่ตัวเลขมือถือ 10 หลัก (เช่น 081-234-5678)';
      if (!warnOnly && id === 'ts_report_tel') {
        var ad = $('ts_address_tel');
        var adDigits = ad ? mobile10Digits(ad.value) : '';
        var beforeDigits = mobile10Digits(before);
        if (ad && (ad.value === '' || adDigits === beforeDigits)) { ad.value = el.value; refreshWarn(ad); }
      }
    }
    function refreshWarn(node) {
      if (!node) { return; }
      node.value = fmtMobile10(mobile10Digits(node.value));
      var ok = phoneMobile10Ok(node.value);
      node.classList.toggle('mn-aj-warn', node.value !== '' && !ok);
    }
    el.addEventListener('input', function () {
      var d = mobile10Digits(el.value);
      el.value = fmtMobile10(d);
      var ok = phoneMobile10Ok(el.value);
      el.classList.toggle('mn-aj-warn', el.value !== '' && !ok);
    });
    el.addEventListener('blur', function () { refresh(false); });
    el.addEventListener('paste', function (ev) {
      ev.preventDefault();
      var text = (ev.clipboardData || window.clipboardData).getData('text');
      el.value = fmtMobile10(text);
      refresh(false);
    });
    el.addEventListener('keydown', function (ev) {
      if (ev.ctrlKey || ev.metaKey || ev.altKey) { return; }
      var allow = ['Backspace', 'Delete', 'Tab', 'ArrowLeft', 'ArrowRight', 'Home', 'End'];
      if (allow.indexOf(ev.key) >= 0) { return; }
      if (ev.key.length === 1 && /\D/.test(ev.key)) { ev.preventDefault(); }
    });
  }

  var LINE_STORE_SEP = '\n';

  /** แยกชื่อ Line / URL ที่เก็บใน ts_report_line (รูปแบบเก่า = ชื่ออย่างเดียว) */
  function unpackReportLine(stored) {
    var s = String(stored || '').trim();
    if (!s) { return { name: '', url: '' }; }
    var ix = s.indexOf(LINE_STORE_SEP);
    if (ix >= 0) {
      return { name: s.slice(0, ix).trim(), url: s.slice(ix + 1).trim() };
    }
    if (/^https?:\/\//i.test(s)) { return { name: '', url: s }; }
    return { name: s, url: '' };
  }

  function packReportLine(name, url) {
    name = String(name || '').trim();
    url = String(url || '').trim();
    if (name === '' && url === '') { return ''; }
    if (url === '') { return name; }
    if (name === '') { return url; }
    return name + LINE_STORE_SEP + url;
  }

  function lineUrlOk(url) {
    url = String(url || '').trim();
    if (url === '') { return true; }
    try {
      var u = new URL(url);
      return u.protocol === 'http:' || u.protocol === 'https:';
    } catch (e) { return false; }
  }

  function bindLineUrl() {
    var el = $('ts_report_line_url');
    if (!el) { return; }
    el.addEventListener('blur', function () {
      var u = el.value.trim();
      el.classList.toggle('mn-aj-warn', u !== '' && !lineUrlOk(u));
      el.title = lineUrlOk(u) || u === '' ? '' : 'ลิงก์ต้องขึ้นต้นด้วย http:// หรือ https:// (เช่น line.me)';
    });
    el.addEventListener('input', function () {
      if (el.classList.contains('mn-aj-warn') && lineUrlOk(el.value)) { el.classList.remove('mn-aj-warn'); el.title = ''; }
    });
  }

  // ─ 9. ตรวจก่อนบันทึก ───────────────────────────────────────────────────────

  function validate(isExisting) {
    var miss = [];
    var first = null;
    doc.querySelectorAll('.mn-aj-miss').forEach(function (el) { el.classList.remove('mn-aj-miss'); });
    function need(id, label, cond) {
      var el = $(id);
      if (!el || cond) { return; }
      el.classList.add('mn-aj-miss');
      if (!first) { first = el; }
      miss.push(label);
    }
    if (!isExisting) {
      var g1 = $('ts_customer_group1').checked;
      var g2 = $('ts_customer_group2').checked;
      need('ts_customer_group1', 'ประเภทลูกค้า', g1 || g2);
      if (g1 || g2) { need('ts_enduser_com', g2 ? 'บริษัทผู้ว่าจ้าง' : 'บริษัท End user', val('ts_enduser_com') !== ''); }
      if (g2) { need('ts_security_com', 'บริษัท รปภ.', val('ts_security_com') !== ''); }
      need('ts_report_name', 'ชื่อผู้แจ้ง', val('ts_report_name') !== '');
      if (val('ts_report_tel') !== '') { need('ts_report_tel', 'เบอร์ผู้แจ้ง (ตัวเลข 10 หลัก)', phoneMobile10Ok(val('ts_report_tel'))); }
      if (val('ts_report_line_url') !== '') { need('ts_report_line_url', 'ลิงก์ Line', lineUrlOk(val('ts_report_line_url'))); }
      if (sparePrepareWanted() && (g1 || g2)) {
        if (addressRadioVisible()) {
          need('ts_radio_address1', 'ส่งสำรองไปที่ (หน้างาน/บริษัท รปภ.)', $('ts_radio_address1').checked || $('ts_radio_address2').checked);
        }
        need('ts_address_name', 'ชื่อผู้รับสำรอง', val('ts_address_name') !== '');
        need('ts_address1', 'ที่อยู่จัดส่งสำรอง', val('ts_address1') !== '');
        need('ts_address2', 'ตำบล อำเภอ จังหวัด (จัดส่งสำรอง)', val('ts_address2') !== '');
        if (val('ts_address_tel') === '') {
          need('ts_address_tel', 'เบอร์ผู้รับสำรอง', false);
        } else {
          need('ts_address_tel', 'เบอร์ผู้รับ (ตัวเลข 10 หลัก)', phoneMobile10Ok(val('ts_address_tel')));
        }
      }
    }
    for (var i = 1; i <= rowCount(); i++) {
      var hasAny = val('pd_mtn' + i) !== '' || val('sn_mtn' + i) !== '' || val('cause_mtn' + i) !== '';
      if (i === 1 || hasAny) {
        need('pd_mtn' + i, 'รุ่นสินค้า รายการที่ ' + i, val('pd_mtn' + i) !== '');
        need('cause_mtn' + i, 'อาการที่แจ้ง รายการที่ ' + i, val('cause_mtn' + i) !== '');
      }
    }
    var dup = markDupSn();
    var msg = [];
    if (miss.length) { msg.push('ยังไม่ได้กรอก:\n- ' + miss.join('\n- ')); }
    if (dup.length) { msg.push('S/N ซ้ำในใบเดียวกัน: ' + dup.join(', ')); if (!first) { first = doc.querySelector('.mn-aj-dup'); } }
    if (!msg.length) { return true; }
    if (first && first.scrollIntoView) { first.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    alertBox(msg.join('\n\n'), 'warning');
    return false;
  }

  // ─ 10. ร่างอัตโนมัติ ─────────────────────────────────────────────────────

  var draftTimer = null;
  var draftOff = false;

  function formFields() {
    var form = $('form1');
    return form ? Array.prototype.filter.call(form.querySelectorAll('input, select, textarea'), function (el) {
      return el.id && (el.type !== 'hidden' || /^sym_mtn\d$|^attach_token$/.test(el.id)) && el.type !== 'button' && el.type !== 'file';
    }) : [];
  }

  function hasContent() {
    return ['ts_enduser_com', 'ts_security_com', 'ts_report_name', 'ts_report_tel', 'sn_mtn1', 'cause_mtn1', 'pd_mtn1', 'ts_remarks']
      .some(function (id) { return val(id) !== ''; });
  }

  function saveDraft() {
    if (draftOff) { return; }
    try {
      if (!hasContent()) { localStorage.removeItem(DRAFT_KEY); return; }
      var d = { t: Date.now(), rows: rowCount(), mode: val('add_job_mode'), f: {} };
      formFields().forEach(function (el) {
        d.f[el.id] = (el.type === 'radio' || el.type === 'checkbox') ? !!el.checked : el.value;
      });
      localStorage.setItem(DRAFT_KEY, JSON.stringify(d));
    } catch (e) { /* storage เต็ม/ปิด */ }
  }
  function saveDraftSoon() { clearTimeout(draftTimer); draftTimer = setTimeout(saveDraft, 700); updateSummarySoon(); syncLinkRows(); }
  function clearDraft() { draftOff = true; clearTimeout(draftTimer); try { localStorage.removeItem(DRAFT_KEY); } catch (e) { /* ignore */ } }

  function restoreDraft(d) {
    draftOff = true;
    var f = d.f || {};
    if (f.ts_customer_group2) { $('ts_customer_group2').checked = true; window.add_hideCustomer('security'); }
    else if (f.ts_customer_group1) { $('ts_customer_group1').checked = true; window.add_hideCustomer('enduser'); }
    else if (typeof window.mnAjSyncCustomerGate === 'function') { window.mnAjSyncCustomerGate(); }
    if (typeof window.mnAddJobShowRows === 'function') { window.mnAddJobShowRows(d.rows || 1); }
    var spares = {};
    formFields().forEach(function (el) {
      if (!Object.prototype.hasOwnProperty.call(f, el.id) || /^add_job_mode|^ts_customer_group/.test(el.id)) { return; }
      if (el.type === 'radio' || el.type === 'checkbox') { el.checked = !!f[el.id]; return; }
      if (/^sn_sp(AT)?\d$/.test(el.id)) { spares[el.id] = f[el.id]; return; }
      el.value = f[el.id];
    });
    for (var i = 1; i <= (d.rows || 1); i++) {
      var sel = $('pd_mtn' + i);
      if (sel && sel.value) { fireChange(sel); }
    }
    // รายการเครื่องสำรองโหลดหลังเลือกรุ่น รอแล้วค่อยใส่ค่า
    Object.keys(spares).forEach(function (id) {
      var tries = 0;
      (function put() {
        var s = $(id);
        if (!s || !spares[id]) { return; }
        var ok = Array.prototype.some.call(s.options, function (o) { return o.value === spares[id]; });
        if (ok) { s.value = spares[id]; } else if (++tries < 20) { setTimeout(put, 200); }
      })();
    });
    coKey = '';
    loadCompanySoon();
    for (var j = 1; j <= (d.rows || 1); j++) { if (val('sn_mtn' + j)) { snLookup(j); } }
    loadMedia();
    if ($('ts_report_line') && $('ts_report_line_url') && !f.ts_report_line_url && f.ts_report_line) {
      var legacyLine = unpackReportLine(f.ts_report_line);
      $('ts_report_line').value = legacyLine.name;
      $('ts_report_line_url').value = legacyLine.url;
    }
    ['ts_report_tel', 'ts_address_tel'].forEach(function (id) {
      var ph = $(id);
      if (ph && ph.value) { ph.value = fmtMobile10(ph.value); }
    });
    draftOff = false;
  }

  function offerDraft() {
    var d = null;
    try { d = JSON.parse(localStorage.getItem(DRAFT_KEY) || 'null'); } catch (e) { d = null; }
    if (!d || !d.f || Date.now() - d.t > DRAFT_MAX_AGE) { try { localStorage.removeItem(DRAFT_KEY); } catch (e) { /* ignore */ } return; }
    var host = doc.querySelector('.mn-form-centered');
    if (!host) { return; }
    var t = new Date(d.t);
    var when = ('0' + t.getDate()).slice(-2) + '/' + ('0' + (t.getMonth() + 1)).slice(-2) + ' ' + ('0' + t.getHours()).slice(-2) + ':' + ('0' + t.getMinutes()).slice(-2) + ' น.';
    var who = [d.f.ts_enduser_com, d.f.ts_security_com].filter(Boolean)[0] || d.f.sn_mtn1 || '';
    var bar = doc.createElement('div');
    bar.className = 'mn-aj-draft';
    bar.innerHTML = '<i class="fa fa-file-text-o" aria-hidden="true"></i> มีร่างใบซ่อมที่ยังไม่บันทึก (' + esc(when) + (who ? ' ' + esc(who) : '') + ')'
      + ' <button type="button" class="mn-aj-btn is-sm" data-aj-draft="use">กู้คืน</button> <button type="button" class="mn-aj-btn is-sm is-ghost" data-aj-draft="drop">ทิ้ง</button>';
    host.insertBefore(bar, host.firstChild);
    draftOff = true; // ยังไม่ตัดสินใจ ห้ามเขียนทับร่าง
    bar.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-aj-draft]');
      if (!b) { return; }
      if (b.getAttribute('data-aj-draft') === 'use') { restoreDraft(d); } else { try { localStorage.removeItem(DRAFT_KEY); } catch (e) { /* ignore */ } }
      draftOff = false;
      bar.parentNode.removeChild(bar);
    });
  }

  // ─ ผูก event ──────────────────────────────────────────────────────────────

  function init() {
    var i;
    if (typeof window.addListMaintenance === 'function') {
      var orig = window.addListMaintenance;
      window.addListMaintenance = function (mode) {
        orig(mode);
        syncRows();
        markDupSn();
        // ลบเครื่องแล้ว ไฟล์ที่แนบให้เครื่องนั้นย้ายไปเครื่องสุดท้ายที่เหลือ (ไม่หาย)
        media.forEach(function (m, k) { if (m.id && m.row > rowCount()) { moveMedia(k, rowCount()); } });
        renderMedia();
        saveDraftSoon();
      };
    }
    bindMedia();
    for (i = 1; i <= ROWS; i++) {
      (function (n) {
        var sn = $('sn_mtn' + n);
        if (sn) {
          sn.setAttribute('autocomplete', 'off');
          sn.addEventListener('change', function () { sn.value = String(sn.value).trim().toUpperCase(); snLookup(n); });
          sn.addEventListener('input', markDupSn);
        }
        var pd = $('pd_mtn' + n);
        // ผูกผ่าน jQuery ถ้ามี เพราะ trigger('change') ของ jQuery ไม่ยิง listener แบบ native (และ native change ยิง handler jQuery อยู่แล้ว)
        if (pd && window.jQuery) { window.jQuery(pd).on('change', function () { productLookup(n); }); }
        else if (pd) { pd.addEventListener('change', function () { productLookup(n); }); }
      })(i);
    }
    ['ts_enduser_com', 'ts_security_com'].forEach(function (id) {
      var el = $(id);
      if (!el) { return; }
      el.addEventListener('change', loadCompanySoon);
      el.addEventListener('blur', function () { loadCompanySoon(); loadBlacklistSoon(); });
      el.addEventListener('input', loadBlacklistSoon);
    });
    bindMobile10('ts_report_tel');
    bindMobile10('ts_address_tel');
    bindLineUrl();
    doc.querySelectorAll('input[name="mn_aj_spare_want"]').forEach(function (el) {
      el.addEventListener('change', updateSummarySoon);
    });

    doc.addEventListener('click', function (ev) {
      var t = ev.target;
      if (t.closest('.result p, .result_sec p')) { setTimeout(loadCompanySoon, 30); return; }
      var b = t.closest('[data-aj-contact],[data-aj-addr],[data-aj-sym],[data-aj-spare],[data-aj-job]');
      if (!b) { return; }
      if (b.hasAttribute('data-aj-last-job') && coInfo && coInfo.last_job) { useLastJob(coInfo.last_job); }
      else if (b.hasAttribute('data-aj-contact') && coInfo) { useContact(coInfo.contacts[+b.getAttribute('data-aj-contact')]); }
      else if (b.hasAttribute('data-aj-addr') && coInfo) { useAddress(coInfo.addresses[+b.getAttribute('data-aj-addr')]); }
      else if (b.hasAttribute('data-aj-sym')) { toggleSymptom(+b.getAttribute('data-aj-sym'), b.getAttribute('data-id')); }
      else if (b.hasAttribute('data-aj-spare')) { pickSpare(+b.getAttribute('data-aj-spare'), b.getAttribute('data-sn')); }
      else if (b.hasAttribute('data-aj-job') && coInfo && typeof window.mnAddJobUseExisting === 'function') {
        var j = coInfo.jobs[+b.getAttribute('data-aj-job')];
        window.mnAddJobUseExisting({ ts_id: j.ts_id, ts_mtn_number: j.mtn, ts_enduser_com: j.ts_enduser_com, ts_security_com: j.ts_security_com });
        window.scrollTo({ top: 0, behavior: 'smooth' });
      }
    });

    // ช่องที่ถูกชี้ว่าขาด กรอกแล้วเอากรอบแดงออก
    doc.addEventListener('input', function (ev) { if (ev.target.classList) { ev.target.classList.remove('mn-aj-miss'); } saveDraftSoon(); });
    doc.addEventListener('change', function (ev) {
      if (ev.target.classList) { ev.target.classList.remove('mn-aj-miss'); }
      if (ev.target.name === 'ts_customer_group') {
        $('ts_customer_group1').classList.remove('mn-aj-miss');
        coKey = '';
        loadCompanySoon();
        if (typeof window.mnAjSyncCustomerGate === 'function') { window.mnAjSyncCustomerGate(); }
      }
      saveDraftSoon();
    });

    // แถบสรุป: กดป้ายแล้วเลื่อนไปช่องที่ยังขาด / เปลี่ยนโหมดหรือเลือกงานเดิมแล้วอัปเดต
    var st = $('aj_status');
    if (st) {
      st.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-aj-go]');
        var el = b ? $(b.getAttribute('data-aj-go')) : null;
        if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); if (el.focus && el.offsetParent) { el.focus({ preventScroll: true }); } }
      });
    }
    doc.addEventListener('click', function () { setTimeout(updateSummary, 60); });
    window.addEventListener('resize', stickyTop);
    stickyTop();
    updateSummary();

    offerDraft();
    if (typeof window.mnAjSyncCustomerGate === 'function') { window.mnAjSyncCustomerGate(); }
  }

  // ─ แถบสรุปด้านบน (แบบ B) ───────────────────────────────────────────────────

  var sumTimer = null;
  function updateSummarySoon() { clearTimeout(sumTimer); sumTimer = setTimeout(updateSummary, 120); }

  /** แถบสรุปติดใต้แถบเมนู (สูงไม่เท่ากันทุกจอ) */
  function stickyTop() {
    var h = doc.querySelector('.header');
    if (h) { doc.documentElement.style.setProperty('--mn-ajf-top', (h.offsetHeight + 8) + 'px'); }
    var bar = $('aj_bar');
    if (bar) { doc.documentElement.style.setProperty('--mn-ajf-bar-h', bar.offsetHeight + 'px'); }
  }

  function chip(ok, text, goId) {
    return '<button type="button" class="mn-ajf-st ' + (ok ? 'is-ok' : 'is-need') + '" data-aj-go="' + goId + '">'
      + '<i class="fa ' + (ok ? 'fa-check' : 'fa-circle-o') + '" aria-hidden="true"></i> ' + esc(text) + '</button>';
  }

  /** ป้ายเลือกส่งสำรอง (หน้างาน/รปภ.) ยังแสดงอยู่หรือไม่ */
  function addressRadioVisible() {
    var a = $('at_site');
    var b = $('at_security');
    function shown(el) { return el && el.style.display !== 'none'; }
    return shown(a) || shown(b);
  }

  /** ที่ส่งสำรองครบ: เลือกปลายทาง (ถ้ามีป้าย) + ผู้รับ เบอร์ ที่อยู่ ตำบลครบ */
  function spareShipComplete() {
    if (!sparePrepareWanted()) { return true; }
    if (!isNewMode()) { return true; }
    var g1 = $('ts_customer_group1') && $('ts_customer_group1').checked;
    var g2 = $('ts_customer_group2') && $('ts_customer_group2').checked;
    if (!g1 && !g2) { return true; }
    var r1 = $('ts_radio_address1');
    var r2 = $('ts_radio_address2');
    if (addressRadioVisible() && r1 && r2 && !r1.checked && !r2.checked) { return false; }
    var ids = ['ts_address_name', 'ts_address_tel', 'ts_address1', 'ts_address2'];
    for (var i = 0; i < ids.length; i++) {
      if (val(ids[i]) === '') { return false; }
    }
    return phoneMobile10Ok(val('ts_address_tel'));
  }

  function spareShipGoId() {
    if (!sparePrepareWanted()) { return 'mn-addjob-spare-block'; }
    var r1 = $('ts_radio_address1');
    var r2 = $('ts_radio_address2');
    if (addressRadioVisible() && r1 && r2 && !r1.checked && !r2.checked) { return 'ts_radio_address1'; }
    var ids = ['ts_address_name', 'ts_address_tel', 'ts_address1', 'ts_address2'];
    for (var j = 0; j < ids.length; j++) {
      if (val(ids[j]) === '') { return ids[j]; }
    }
    if (!phoneMobile10Ok(val('ts_address_tel'))) { return 'ts_address_tel'; }
    return 'ts_address_name';
  }

  function updateSummary() {
    var box = $('aj_status');
    if (!box) { return; }
    var neu = isNewMode();
    var meta = $('aj_bar_meta');
    if (meta) { meta.style.display = neu ? '' : 'none'; }
    var g1 = $('ts_customer_group1') && $('ts_customer_group1').checked;
    var g2 = $('ts_customer_group2') && $('ts_customer_group2').checked;
    var hint = $('aj_cus_hint');
    if (hint) { hint.hidden = !!(g1 || g2); }
    var out = [];
    if (neu) {
      var cusOk = (g1 && val('ts_enduser_com') !== '') || (g2 && val('ts_enduser_com') !== '' && val('ts_security_com') !== '');
      out.push(chip(cusOk, cusOk ? 'ลูกค้า' : 'ยังไม่มีลูกค้า', g1 || g2 ? (val('ts_enduser_com') === '' ? 'ts_enduser_com' : 'ts_security_com') : 'ts_customer_group1'));
      out.push(chip(val('ts_report_name') !== '', val('ts_report_name') !== '' ? 'ผู้แจ้ง' : 'ยังไม่มีผู้แจ้ง', 'ts_report_name'));
    }
    var n = rowCount();
    var done = 0;
    var firstMiss = '';
    for (var i = 1; i <= n; i++) {
      if (val('pd_mtn' + i) !== '' && val('cause_mtn' + i) !== '') { done++; }
      else if (!firstMiss) { firstMiss = val('pd_mtn' + i) === '' ? 'pd_mtn' + i : 'cause_mtn' + i; }
    }
    out.push(chip(done === n, done === n ? n + ' เครื่อง' : 'เครื่อง ' + done + '/' + n, firstMiss || 'pd_mtn1'));
    if (neu && (g1 || g2)) {
      if (sparePrepareWanted()) {
        var shipOk = spareShipComplete();
        out.push(chip(shipOk, shipOk ? 'ที่ส่งสำรอง' : 'ที่ส่งสำรองยังไม่ครบ', spareShipGoId()));
      } else {
        out.push(chip(true, 'ไม่เตรียมเครื่องสำรอง', 'mn-addjob-spare-block'));
      }
    }
    box.innerHTML = out.join('');
    var need = box.querySelectorAll('.is-need').length;
    var note = $('aj_status_note');
    if (note) {
      note.textContent = need ? 'ยังขาด ' + need + ' รายการ กดเพื่อไปที่ช่องนั้น' : 'ครบแล้ว กดบันทึกได้';
      note.className = 'mn-ajf-side__note ' + (need ? 'is-need' : 'is-ok');
    }
  }

  // ─ แนบรูป/วิดีโออาการ (add_job_attach) ────────────────────────────────────
  // อัปโหลดทันทีที่เลือก (ผูกด้วย attach_token ของฟอร์ม) กดบันทึกแล้ว insert_job ผูกเข้าเครื่องตามลำดับที่เลือก

  var media = [];
  var mediaBusy = 0;

  function token() { return val('attach_token'); }

  function post(fd) {
    return fetch('add_job_attach', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'server ตอบกลับไม่ถูกต้อง (HTTP ' + r.status + ')' }; }); });
  }

  /** ย่อรูปในเบราว์เซอร์ → Promise({photo, thumb}) (เกณฑ์เดียวกับรูปประกอบการประเมิน) */
  function shrink(file) {
    return new Promise(function (ok, bad) {
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        var make = function (max, q) {
          var s = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
          var c = doc.createElement('canvas');
          c.width = Math.max(1, Math.round(img.naturalWidth * s));
          c.height = Math.max(1, Math.round(img.naturalHeight * s));
          c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
          return new Promise(function (res) { c.toBlob(res, 'image/jpeg', q); });
        };
        Promise.all([make(2000, 0.85), make(480, 0.75)]).then(function (b) { URL.revokeObjectURL(url); ok({ photo: b[0], thumb: b[1] }); }, bad);
      };
      img.onerror = function () { URL.revokeObjectURL(url); bad(new Error('เปิดรูปนี้ไม่ได้ (รองรับ JPG PNG WEBP)')); };
      img.src = url;
    });
  }

  /** ช่องรูปในกรอบเครื่องแต่ละเครื่อง (แบบหน้าประเมิน): สี่เหลี่ยม 64px มีปุ่มลบมุมบน */
  function renderMedia() {
    for (var i = 1; i <= ROWS; i++) {
      var box = $('ajm_tiles' + i);
      if (!box) { continue; }
      box.innerHTML = media.filter(function (m) { return m.row === i; }).map(function (m) {
        var k = media.indexOf(m);
        var inner = m.kind === 'image' && (m.thumb || m.local)
          ? '<img src="' + esc(m.thumb || m.local) + '" alt="" />'
          : '<i class="fa ' + (m.kind === 'video' ? 'fa-play-circle' : 'fa-picture-o') + '" aria-hidden="true"></i>';
        var over = m.busy ? '<span class="mn-ajm__busy"><i class="fa fa-circle-o-notch fa-spin" aria-hidden="true"></i>' + (m.pct ? m.pct + '%' : '') + '</span>' : '';
        var tip = (m.name || '') + (m.size ? ' ' + fmtSize(m.size) : '') + (m.error ? ' ' + m.error : '');
        var open = m.url && !m.busy ? '<a class="mn-ajm__open" href="' + esc(m.url) + '" target="_blank" rel="noopener" aria-label="เปิดดู"></a>' : '';
        return '<span class="mn-ajm__tile' + (m.kind === 'video' ? ' is-vid' : '') + (m.error ? ' is-bad' : '') + '" title="' + esc(tip) + '">' + inner + open + over
          + (m.error ? '<span class="mn-ajm__err">' + esc(m.error) + '</span>' : '')
          + (m.busy ? '' : '<button type="button" class="mn-ajm__x" data-ajm-del="' + k + '" aria-label="ลบไฟล์นี้"><i class="fa fa-times" aria-hidden="true"></i></button>') + '</span>';
      }).join('');
    }
  }

  /** วิดีโอ: ส่งเป็นท่อน (ไม่ติดเพดานขนาดอัปโหลดของ server) ท่อนไหนพลาดลองซ้ำ 2 ครั้ง */
  function uploadVideo(m, file) {
    var box = $('aj_media');
    var size = Math.max(262144, box ? +box.getAttribute('data-chunk') || 4194304 : 4194304);
    var total = Math.max(1, Math.ceil(file.size / size));
    var uid = '';
    var bytes = new Uint8Array(12);
    (window.crypto || window.msCrypto).getRandomValues(bytes);
    for (var b = 0; b < bytes.length; b++) { uid += ('0' + bytes[b].toString(16)).slice(-2); }
    function sendOne(idx, tries) {
      return new Promise(function (done) {
        var fd = new FormData();
        fd.append('a', 'vchunk'); fd.append('token', token()); fd.append('row', m.row); fd.append('uid', uid);
        fd.append('idx', idx); fd.append('total', total); fd.append('size', file.size); fd.append('name', file.name);
        fd.append('chunk', file.slice(idx * size, Math.min(file.size, (idx + 1) * size)), 'chunk');
        var x = new XMLHttpRequest();
        x.open('POST', 'add_job_attach');
        x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        x.upload.onprogress = function (e) {
          if (e.lengthComputable) { m.pct = Math.min(99, Math.round((idx * size + e.loaded / e.total * Math.min(size, file.size - idx * size)) / file.size * 100)); renderMedia(); }
        };
        x.onload = function () { var j = null; try { j = JSON.parse(x.responseText); } catch (e) { j = { ok: false, net: true, error: 'server ตอบกลับไม่ถูกต้อง (HTTP ' + x.status + ')' }; } done(j); };
        x.onerror = function () { done({ ok: false, net: true, error: 'ส่งไฟล์ไม่สำเร็จ ตรวจอินเทอร์เน็ต' }); };
        x.send(fd);
      }).then(function (j) {
        if (!j.ok && j.net && tries < 2) { return sendOne(idx, tries + 1); }
        return j;
      });
    }
    function next(idx) {
      return sendOne(idx, 0).then(function (j) {
        if (!j.ok || idx === total - 1) { return j; }
        return next(idx + 1);
      });
    }
    return next(0);
  }

  function fmtSize(n) { return n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; }

  function addFiles(files, row) {
    var box = $('aj_media');
    var vidMb = box ? +box.getAttribute('data-video-mb') : 100;
    Array.prototype.forEach.call(files, function (file) {
      var isVid = /^video\//.test(file.type) || /\.(mp4|mov|m4v|webm|3gp)$/i.test(file.name);
      var isImg = /^image\//.test(file.type);
      var m = { kind: isVid ? 'video' : 'image', name: file.name, size: isVid ? file.size : 0, row: row, busy: true, pct: 0 };
      media.push(m);
      if (!isVid && !isImg) { m.busy = false; m.error = 'ไม่ใช่รูป/วิดีโอ'; return; }
      if (isVid && file.size > vidMb * 1048576) { m.busy = false; m.error = 'ใหญ่เกิน ' + vidMb + ' MB'; return; }
      mediaBusy++;
      var go = isVid ? uploadVideo(m, file) : shrink(file).then(function (b) {
        m.local = URL.createObjectURL(b.thumb);
        renderMedia();
        var fd = new FormData();
        fd.append('a', 'image'); fd.append('token', token()); fd.append('row', m.row); fd.append('name', file.name);
        fd.append('photo', b.photo, 'photo.jpg'); fd.append('thumb', b.thumb, 'thumb.jpg');
        return post(fd);
      });
      go.then(function (j) {
        m.busy = false;
        if (j && j.ok) { m.id = j.item.id; m.url = j.item.url; m.thumb = j.item.thumb; if (j.item.size) { m.size = j.item.size; } }
        else { m.error = (j && j.error) || 'แนบไม่สำเร็จ'; }
      }, function (e) { m.busy = false; m.error = e && e.message ? e.message : 'แนบไม่สำเร็จ'; })
        .then(function () { mediaBusy--; renderMedia(); });
    });
    renderMedia();
  }

  function removeMedia(k) {
    var m = media[k];
    if (!m || m.busy) { return; }
    media.splice(k, 1);
    renderMedia();
    if (m.id) {
      var fd = new FormData();
      fd.append('a', 'del'); fd.append('token', token()); fd.append('id', m.id);
      post(fd);
    }
  }

  function moveMedia(k, row) {
    var m = media[k];
    if (!m || !m.id) { return; }
    m.row = row;
    var fd = new FormData();
    fd.append('a', 'row'); fd.append('token', token()); fd.append('id', m.id); fd.append('row', row);
    post(fd);
  }

  /** ดึงไฟล์ที่แนบไว้จาก server (กู้ร่าง / ไฟล์ที่มือถือส่งมา) — ไฟล์ที่กำลังส่งหรือส่งพลาดในเครื่องนี้คงไว้ */
  function loadMedia() {
    if (!token()) { return Promise.resolve(); }
    return fetch('add_job_attach?a=list&token=' + encodeURIComponent(token()), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j || !j.ok) { return; }
        var local = media.filter(function (m) { return !m.id; });
        media = j.items.map(function (it) {
          return { id: it.id, kind: it.kind, name: it.name, size: it.kind === 'video' ? it.size : 0, row: it.row, url: it.url, thumb: it.thumb };
        }).concat(local);
        renderMedia();
      }).catch(function () {});
  }

  // ─ มือถือ (QR) แบบเดียวกับหน้าประเมิน ─────────────────────────────────────

  var link = null;
  var qrRow = 1;
  var qrBox = null;
  var linkPoll = null;

  function linkLive() { return !!(link && link.expires > Date.now()); }

  function rowsJson() {
    var out = [];
    for (var i = 1; i <= rowCount(); i++) {
      out.push({ row: i, label: [val('pd_mtn' + i), val('sn_mtn' + i)].filter(Boolean).join(' ') });
    }
    return JSON.stringify(out);
  }

  var rowsTimer = null;
  var rowsSent = '';
  function syncLinkRows() {
    if (!linkLive()) { return; }
    clearTimeout(rowsTimer);
    rowsTimer = setTimeout(function () {
      var r = rowsJson();
      if (r === rowsSent) { return; }
      rowsSent = r;
      var fd = new FormData();
      fd.append('a', 'link_rows'); fd.append('token', token()); fd.append('rows', r);
      post(fd);
    }, 600);
  }

  function ensureLink(renew) {
    if (!renew && linkLive() && link.expires - Date.now() > 30 * 60 * 1000) { syncLinkRows(); return Promise.resolve(link); }
    var fd = new FormData();
    rowsSent = rowsJson();
    fd.append('a', 'link'); fd.append('token', token()); fd.append('rows', rowsSent);
    if (renew) { fd.append('renew', '1'); }
    return post(fd).then(function (j) {
      if (!j.ok) { throw new Error(j.error || 'สร้างลิงก์ไม่สำเร็จ'); }
      link = j.link;
      startPoll();
      return link;
    });
  }

  /** ลิงก์ยังใช้ได้: ดึงไฟล์ที่มือถือส่งมาทุก 5 วินาที */
  function startPoll() {
    if (linkPoll) { return; }
    linkPoll = setInterval(function () {
      if (!linkLive()) { clearInterval(linkPoll); linkPoll = null; updateQrDot(); return; }
      if (!mediaBusy) { loadMedia(); }
    }, 5000);
    updateQrDot();
  }

  function updateQrDot() {
    Array.prototype.forEach.call(doc.querySelectorAll('[data-ajm-qr]'), function (b) { b.classList.toggle('is-live', linkLive()); });
  }

  function linkUrl() {
    var base = window.location.href.replace(/[?#].*$/, '').replace(/[^\/]*$/, '');
    return base + 'add_job_mobile?t=' + link.token + '&row=' + qrRow;
  }

  function qrImg(text) {
    if (typeof window.qrcode !== 'function') { return '<p class="mn-ajm-qr__err">โหลดตัวสร้าง QR ไม่สำเร็จ ใช้ปุ่มคัดลอกลิงก์ส่งเข้ามือถือแทน</p>'; }
    var q = window.qrcode(0, 'M');
    q.addData(text);
    q.make();
    return '<img src="' + q.createDataURL(6, 2) + '" alt="QR เปิดหน้าแนบรูปบนมือถือ" />';
  }

  function buildQr() {
    if (qrBox) { return; }
    qrBox = doc.createElement('div');
    qrBox.className = 'mn-ajm-qr';
    qrBox.hidden = true;
    qrBox.setAttribute('role', 'dialog');
    qrBox.setAttribute('aria-modal', 'true');
    qrBox.innerHTML = '<div class="mn-ajm-qr__panel">'
      + '<button type="button" class="mn-ajm-qr__x" data-qa="close" aria-label="ปิด"><i class="fa fa-times" aria-hidden="true"></i></button>'
      + '<h2 class="mn-ajm-qr__title"></h2><p class="mn-ajm-qr__sub">สแกนแล้วถ่ายรูปหรือวิดีโอได้เลย ไฟล์ขึ้นที่หน้านี้ทันที</p>'
      + '<div class="mn-ajm-qr__code"></div><p class="mn-ajm-qr__exp"></p>'
      + '<p class="mn-ajm-qr__warn" hidden><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> หน้านี้เปิดจาก localhost มือถือเปิดลิงก์นี้ไม่ได้ ใช้งานจริงบน server</p>'
      + '<div class="mn-ajm-qr__btns">'
      + '<button type="button" class="mn-ajm-qr__btn" data-qa="copy"><i class="fa fa-link" aria-hidden="true"></i> <span>คัดลอกลิงก์</span></button>'
      + '<button type="button" class="mn-ajm-qr__btn" data-qa="renew"><i class="fa fa-refresh" aria-hidden="true"></i> สร้าง QR ใหม่</button>'
      + '<button type="button" class="mn-ajm-qr__btn is-danger" data-qa="revoke"><i class="fa fa-ban" aria-hidden="true"></i> ปิดลิงก์มือถือ</button>'
      + '</div></div>';
    doc.body.appendChild(qrBox);
    qrBox.addEventListener('click', onQrClick);
    doc.addEventListener('keydown', function (e) { if (e.key === 'Escape' && qrBox && !qrBox.hidden) { qrBox.hidden = true; } });
  }

  function renderQr(loading, err) {
    var label = [val('pd_mtn' + qrRow), val('sn_mtn' + qrRow)].filter(Boolean).join(' ');
    qrBox.querySelector('.mn-ajm-qr__title').textContent = 'ถ่ายด้วยมือถือ เครื่องที่ ' + qrRow + (label ? ' ' + label : '');
    var code = qrBox.querySelector('.mn-ajm-qr__code');
    var live = linkLive();
    if (err) { code.innerHTML = '<p class="mn-ajm-qr__err">' + esc(err) + '</p>'; }
    else if (loading) { code.innerHTML = '<i class="fa fa-circle-o-notch fa-spin" aria-hidden="true"></i>'; }
    else if (live) { code.innerHTML = qrImg(linkUrl()); }
    else { code.innerHTML = '<p class="mn-ajm-qr__err">ลิงก์มือถือปิดแล้ว กด "สร้าง QR ใหม่" เพื่อใช้ต่อ</p>'; }
    qrBox.querySelector('.mn-ajm-qr__exp').textContent = live && !loading ? 'ใช้ได้ถึง ' + link.expiresText + ' น. หรือจนกว่าจะบันทึกใบซ่อม' : '';
    qrBox.querySelector('.mn-ajm-qr__warn').hidden = !/^(localhost|127\.|\[::1\]|::1$)/.test(window.location.hostname);
    qrBox.querySelector('[data-qa="copy"]').disabled = !live;
    qrBox.querySelector('[data-qa="revoke"]').hidden = !live;
  }

  function openQr(row) {
    qrRow = row;
    buildQr();
    qrBox.hidden = false;
    renderQr(true);
    ensureLink(false).then(function () { renderQr(); }, function (e) { renderQr(false, e.message); });
  }

  function onQrClick(e) {
    if (e.target === qrBox) { qrBox.hidden = true; return; }
    var b = e.target.closest('[data-qa]');
    if (!b) { return; }
    var act = b.getAttribute('data-qa');
    if (act === 'close') { qrBox.hidden = true; }
    if (act === 'copy' && linkLive()) {
      var url = linkUrl();
      var done = function () { b.querySelector('span').textContent = 'คัดลอกแล้ว'; setTimeout(function () { b.querySelector('span').textContent = 'คัดลอกลิงก์'; }, 1800); };
      if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(url).then(done, function () { window.prompt('คัดลอกลิงก์นี้', url); }); }
      else { window.prompt('คัดลอกลิงก์นี้', url); }
    }
    if (act === 'renew') { renderQr(true); ensureLink(true).then(function () { renderQr(); }, function (er) { renderQr(false, er.message); }); }
    if (act === 'revoke') {
      var fd = new FormData();
      fd.append('a', 'link_revoke'); fd.append('token', token());
      post(fd).then(function () { link = null; updateQrDot(); renderQr(); });
    }
  }

  function bindMedia() {
    // ปุ่ม "แนบรูป/วิดีโอ" และ "มือถือ" อยู่ในกรอบเครื่องแต่ละเครื่อง
    doc.addEventListener('change', function (ev) {
      var inp = ev.target.closest ? ev.target.closest('[data-ajm-input]') : null;
      if (inp) { addFiles(inp.files, +inp.getAttribute('data-ajm-input')); inp.value = ''; }
    });
    doc.addEventListener('click', function (ev) {
      var x = ev.target.closest('[data-ajm-del]');
      if (x) { removeMedia(+x.getAttribute('data-ajm-del')); return; }
      var q = ev.target.closest('[data-ajm-qr]');
      if (q) { openQr(+q.getAttribute('data-ajm-qr')); }
    });
    // ลากไฟล์มาวางที่กรอบเครื่อง → แนบให้เครื่องนั้น
    for (var i = 1; i <= ROWS; i++) {
      (function (n) {
        var card = $('r_mt' + n);
        if (!card) { return; }
        card.addEventListener('dragover', function (ev) { if (ev.dataTransfer && Array.prototype.indexOf.call(ev.dataTransfer.types || [], 'Files') >= 0) { ev.preventDefault(); card.classList.add('is-drop'); } });
        card.addEventListener('dragleave', function () { card.classList.remove('is-drop'); });
        card.addEventListener('drop', function (ev) {
          if (!ev.dataTransfer || !ev.dataTransfer.files || !ev.dataTransfer.files.length) { return; }
          ev.preventDefault();
          card.classList.remove('is-drop');
          addFiles(ev.dataTransfer.files, n);
        });
      })(i);
    }
  }

  /** ยังส่งไฟล์ไม่เสร็จ ห้ามบันทึก (ไฟล์จะไม่ถูกผูกกับใบงาน) */
  function mediaReady() {
    if (mediaBusy > 0) { alertBox('ไฟล์แนบยังส่งไม่เสร็จ รอสักครู่แล้วกดบันทึกอีกครั้ง', 'info'); return false; }
    return true;
  }

  window.mnAddJobAssist = {
    validate: function (ex) { return mediaReady() && validate(ex); },
    onSubmit: clearDraft,
    packReportLine: packReportLine,
    phoneMobile10Ok: phoneMobile10Ok,
    lineUrlOk: lineUrlOk,
    fmtMobile10: fmtMobile10,
    sparePrepareWanted: sparePrepareWanted,
    clearSparePrepareData: clearSparePrepareData,
    bumpSummary: updateSummarySoon
  };

  if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
