/**
 * หน้าต่างบันทึกประกันงานซ่อม (ของแถม ครอบคลุมเฉพาะอะไหล่ที่เปลี่ยน) — GET/POST `repair_warranty`
 * เรียก: mnRepairWarrantyOpen(trpId, { onSaved: function (res) {} })
 * ปุ่มในหน้า: <button data-rw-open="trp_id"> เปิดหน้าต่าง แล้วรีโหลดหน้าเมื่อบันทึก (ถ้าไม่ได้ส่ง onSaved)
 * ใช้คลาส modal เดิม (mn-modal-*) จาก mn_modal_assets + css/mn-repair-warranty.css
 */
(function (global) {
  'use strict';

  var doc = global.document;
  var OVERLAY_ID = 'mn-rw-overlay';
  var NONE_REASONS = ['ไม่ได้เปลี่ยนอะไหล่ (MA/ทำความสะอาด/อัปเดต)', 'ลูกค้าใช้งานผิดวิธี', 'อะไหล่ลูกค้าจัดหาเอง'];

  function el(tag, cls, text) {
    var e = doc.createElement(tag);
    if (cls) { e.className = cls; }
    if (text !== undefined) { e.textContent = text; }
    return e;
  }

  function ymd(d) {
    var p = function (n) { return (n < 10 ? '0' : '') + n; };
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
  }

  function dmy(s) {
    var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s || '');
    return m ? m[3] + '/' + m[2] + '/' + m[1] : '';
  }

  // วันสิ้นสุด = วันเริ่ม + N เดือน − 1 วัน (เหมือนฝั่ง server)
  function endOf(start, months) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(start || '');
    if (!m || !months) { return ''; }
    var y = +m[1];
    var mo = +m[2] - 1 + months;
    var d = +m[3];
    var t = new Date(y, mo, d); // เดือนล้นแบบเดียวกับ PHP DateTime::modify
    t.setDate(t.getDate() - 1);
    return ymd(t);
  }

  function overlay() {
    var o = doc.getElementById(OVERLAY_ID);
    if (o) { return o; }
    o = el('div', 'mn-modal-overlay');
    o.id = OVERLAY_ID;
    o.setAttribute('role', 'dialog');
    o.setAttribute('aria-modal', 'true');
    o.innerHTML = '<div class="mn-modal-dialog mn-modal mn-modal--field-edit mn-rw-dialog">'
      + '<div class="mn-modal-header"><i class="fa fa-shield mn-rw-ic" aria-hidden="true"></i><span class="mn-rw-t">ประกันงานซ่อม</span></div>'
      + '<div class="mn-modal-body mn-modal-body--field-edit mn-rw-b"></div>'
      + '<div class="mn-modal-footer"><button type="button" class="mn-modal-btn mn-modal-btn--secondary" data-rw-x>ยกเลิก</button>'
      + '<button type="button" class="mn-modal-btn mn-modal-btn--primary" data-rw-ok>บันทึก</button></div></div>';
    doc.body.appendChild(o);
    o.addEventListener('click', function (e) {
      if (e.target === o || e.target.closest('[data-rw-x]')) { close(); }
    });
    doc.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && o.classList.contains('mn-modal-overlay--open')) { close(); }
    });
    return o;
  }

  function close() {
    var o = doc.getElementById(OVERLAY_ID);
    if (o) { o.classList.remove('mn-modal-overlay--open'); }
  }

  function field(body, label, req) {
    var w = el('div', 'mn-rw-f');
    var l = el('label', 'mn-rw-l', label);
    if (req) { l.appendChild(el('em', '', ' *')); }
    w.appendChild(l);
    body.appendChild(w);
    return w;
  }

  function render(o, data, opts) {
    var body = o.querySelector('.mn-rw-b');
    var job = data.job;
    var cur = data.current;
    body.innerHTML = '';
    var head = el('div', 'mn-rw-job');
    head.appendChild(el('b', '', (job.mtn ? job.mtn + ' ' : '') + job.product + ' ' + job.sn));
    if (job.customer) { head.appendChild(el('small', '', job.customer)); }
    body.appendChild(head);
    if (cur) {
      body.appendChild(el('div', 'mn-rw-cur', 'บันทึกไว้แล้ว: ' + cur.summary + ' (' + cur.by + ')'));
    }

    var st = { months: cur ? cur.months : data['default'], reason: cur && cur.months === 0 ? cur.none_reason : '' };

    // ระยะเวลา + ไม่ให้ประกัน
    var fm = field(body, 'ระยะเวลาประกัน (ของแถม)', true);
    var pills = el('div', 'mn-rw-pills');
    fm.appendChild(pills);
    var opts2 = data.choices.concat([{ m: 0, label: 'ไม่ให้ประกัน' }]);
    opts2.forEach(function (c) {
      var b = el('button', 'mn-rw-pill' + (c.m === 0 ? ' is-none' : ''), c.label);
      b.type = 'button';
      b.setAttribute('data-m', String(c.m));
      b.addEventListener('click', function () { st.months = c.m; sync(); });
      pills.appendChild(b);
    });

    // อะไหล่ที่ครอบคลุม
    var fp = field(body, 'อะไหล่ที่รับประกัน (เฉพาะที่เปลี่ยน)', true);
    var list = el('div', 'mn-rw-parts');
    fp.appendChild(list);
    var picked = cur && cur.months > 0 ? cur.parts.slice() : null;
    var names = [];
    function addPart(name, isPart, on) {
      if (names.indexOf(name) >= 0) { return; }
      names.push(name);
      var lb = el('label', isPart ? '' : 'is-svc');
      var cb = el('input');
      cb.type = 'checkbox';
      cb.value = name;
      cb.checked = on;
      lb.appendChild(cb);
      lb.appendChild(doc.createTextNode(name));
      if (!isPart) { lb.appendChild(el('small', '', 'ค่าบริการ/MA')); }
      list.appendChild(lb);
    }
    (job.items || []).forEach(function (it) { addPart(it.name, it.part, picked ? picked.indexOf(it.name) >= 0 : it.part); });
    if (picked) { picked.forEach(function (p) { addPart(p, true, true); }); }
    if (!names.length) { list.appendChild(el('small', 'mn-rw-l', 'ใบงานนี้ไม่มีรายการซ่อม เพิ่มชื่ออะไหล่เองด้านล่าง')); }
    var other = el('div', 'mn-rw-other');
    var otherIn = el('input', 'mn-modal-field-edit-input');
    otherIn.placeholder = 'เพิ่มอะไหล่ที่ไม่อยู่ในรายการ';
    var otherBtn = el('button', 'mn-rw-pill', 'เพิ่ม');
    otherBtn.type = 'button';
    otherBtn.addEventListener('click', function () {
      var v = otherIn.value.trim();
      if (v) { addPart(v, true, true); otherIn.value = ''; }
    });
    otherIn.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); otherBtn.click(); } });
    other.appendChild(otherIn);
    other.appendChild(otherBtn);
    fp.appendChild(other);

    // วันเริ่ม
    var fs = field(body, 'เริ่มประกัน', true);
    var start = el('input', 'mn-modal-field-edit-input');
    start.type = 'date';
    start.value = cur && cur.months > 0 && cur.start ? cur.start : data.start;
    fs.appendChild(start);
    var endTxt = el('div', 'mn-rw-end');
    fs.appendChild(endTxt);
    start.addEventListener('change', sync);

    // เหตุผลไม่ให้ประกัน
    var fn = field(body, 'เหตุผลที่ไม่ให้ประกัน', true);
    var npills = el('div', 'mn-rw-pills');
    fn.appendChild(npills);
    var noneIn = el('input', 'mn-modal-field-edit-input');
    noneIn.placeholder = 'ระบุเหตุผล';
    noneIn.style.marginTop = '6px';
    noneIn.value = st.reason;
    NONE_REASONS.forEach(function (r) {
      var b = el('button', 'mn-rw-pill', r);
      b.type = 'button';
      b.addEventListener('click', function () { noneIn.value = r; });
      npills.appendChild(b);
    });
    fn.appendChild(noneIn);

    // แก้ของเดิม ต้องใส่เหตุผล
    var changeIn = null;
    if (cur) {
      var fc = field(body, 'เหตุผลที่แก้ไข', true);
      changeIn = el('input', 'mn-modal-field-edit-input');
      changeIn.placeholder = 'เช่น เลือกอะไหล่ผิด / ลูกค้าขอเพิ่ม';
      fc.appendChild(changeIn);
    }

    var err = el('p', 'mn-rw-err');
    err.hidden = true;
    body.appendChild(err);

    // ไม่มีอะไหล่ในรายการ (งาน MA) → เลือก "ไม่ให้ประกัน" ไว้ก่อน
    if (!cur && !(job.items || []).some(function (it) { return it.part; })) {
      st.months = 0;
      noneIn.value = NONE_REASONS[0];
    }

    function sync() {
      Array.prototype.forEach.call(pills.children, function (b) { b.classList.toggle('is-on', +b.getAttribute('data-m') === st.months); });
      var none = st.months === 0;
      fp.hidden = none;
      fs.hidden = none;
      fn.hidden = !none;
      var e = endOf(start.value, st.months);
      endTxt.textContent = e ? 'คุ้มครองถึง ' + dmy(e) : '';
    }
    sync();

    var ok = o.querySelector('[data-rw-ok]');
    ok.disabled = false;
    ok.onclick = function () {
      var fd = new FormData();
      fd.append('trp_id', String(job.trp_id));
      fd.append('months', String(st.months));
      if (st.months > 0) {
        fd.append('start', start.value);
        Array.prototype.forEach.call(list.querySelectorAll('input:checked'), function (c) { fd.append('parts[]', c.value); });
      } else {
        fd.append('none_reason', noneIn.value.trim());
      }
      if (changeIn) { fd.append('change_reason', changeIn.value.trim()); }
      ok.disabled = true;
      err.hidden = true;
      fetch('repair_warranty', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'ตอบกลับจากเซิร์ฟเวอร์ไม่ถูกต้อง' }; }); })
        .then(function (res) {
          if (!res || !res.ok) {
            ok.disabled = false;
            err.textContent = (res && res.error) || 'บันทึกไม่สำเร็จ';
            err.hidden = false;
            return;
          }
          close();
          if (opts && typeof opts.onSaved === 'function') { opts.onSaved(res); } else { global.location.reload(); }
        })
        .catch(function () {
          ok.disabled = false;
          err.textContent = 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้';
          err.hidden = false;
        });
    };
  }

  function open(trpId, opts) {
    var o = overlay();
    var body = o.querySelector('.mn-rw-b');
    body.innerHTML = '<p class="mn-rw-l"><i class="fa fa-circle-o-notch fa-spin" aria-hidden="true"></i> กำลังโหลด</p>';
    o.querySelector('[data-rw-ok]').disabled = true;
    o.classList.add('mn-modal-overlay--open');
    fetch('repair_warranty?trp_id=' + encodeURIComponent(trpId), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (!data || !data.ok) { body.innerHTML = ''; body.appendChild(el('p', 'mn-rw-err', (data && data.error) || 'โหลดข้อมูลไม่สำเร็จ')); return; }
        render(o, data, opts || {});
      })
      .catch(function () { body.innerHTML = ''; body.appendChild(el('p', 'mn-rw-err', 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้')); });
  }

  global.mnRepairWarrantyOpen = open;

  doc.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-rw-open]') : null;
    if (b) { e.preventDefault(); open(b.getAttribute('data-rw-open')); }
  });
})(window);
