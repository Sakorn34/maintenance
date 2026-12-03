/**
 * หน้า staff_profiles — ค้นรายชื่อ + ลายเซ็น (อัปโหลดรูป / เซ็นบนจอ)
 * ลายเซ็นทุกแบบผ่าน toSign(): ตัดพื้นขาวเป็นโปร่ง → ครอปเฉพาะเส้น → ย่อไม่เกิน 600x200 → PNG data URL ใส่ sign_data
 */
(function (global) {
  'use strict';

  var doc = global.document;
  var $ = function (id) { return doc.getElementById(id); };

  // ─ ค้นรายชื่อ ─
  var syncForm = $('sl_sync_form');
  if (syncForm) {
    var syncGo = false;
    syncForm.addEventListener('submit', function (e) {
      if (syncGo) {
        syncGo = false;
        return;
      }
      var msg = 'ดึงรายชื่อจากระบบหลัก (bitlogin) เข้าตาราง employee\n\nเพิ่มคนใหม่และอัปเดตชื่อ/ตำแหน่ง/รหัสล็อกอิน — ไม่ลบคนเก่าและไม่แตะโปรไฟล์ที่กรอกแล้ว';
      if (typeof window.mnModalConfirm === 'function') {
        e.preventDefault();
        window.mnModalConfirm(msg, {
          title: 'ซิงก์รายชื่อพนักงาน',
          variant: 'info',
          okLabel: 'ซิงก์',
          cancelLabel: 'ยกเลิก',
          onConfirm: function () {
            syncGo = true;
            if (typeof syncForm.requestSubmit === 'function') {
              syncForm.requestSubmit();
            } else {
              syncForm.submit();
            }
          },
        });
      }
    });
  }

  var q = $('sl_q');
  if (q) {
    q.addEventListener('input', function () {
      var v = q.value.trim().toLowerCase();
      var shown = 0;
      doc.querySelectorAll('#sl_list .mn-sl__card').forEach(function (li) {
        var hit = v === '' || (li.getAttribute('data-find') || '').indexOf(v) !== -1;
        li.hidden = !hit;
        if (hit) { shown++; }
      });
      doc.querySelectorAll('#sl_list .mn-sl__col').forEach(function (col) {
        var cards = col.querySelectorAll('.mn-sl__card:not([hidden])');
        var empty = col.querySelector('.mn-sl__col-empty');
        var visible = cards.length;
        if (v === '') {
          col.hidden = false;
          if (empty) { empty.hidden = visible > 0; }
        } else {
          col.hidden = visible === 0;
          if (empty) { empty.hidden = true; }
        }
        var cnt = col.querySelector('.mn-sl__col-count');
        if (cnt && v !== '') {
          cnt.textContent = String(visible);
        } else if (cnt) {
          var base = cnt.getAttribute('data-col-count');
          if (base !== null) { cnt.textContent = base; }
        }
      });
      var noneEl = $('sl_none');
      if (noneEl) { noneEl.hidden = shown > 0; }
    });
  }

  var form = $('mn_sf');
  if (!form) { return; }

  var MAX_W = 600, MAX_H = 200, PAD = 8;
  var pad = $('sf_preview'), img = $('sf_preview_img'), empty = $('sf_empty');
  var data = $('sf_sign_data'), removeIn = $('sf_sign_remove'), removeBtn = $('sf_remove_btn'), stateP = $('sf_state');
  var hadSign = pad.getAttribute('data-has') === '1';

  function say(text, bad) {
    stateP.textContent = text;
    stateP.classList.toggle('is-bad', !!bad);
    stateP.hidden = text === '';
  }

  function showPreview(src) {
    if (src) { img.src = src; img.hidden = false; empty.hidden = true; } else { img.hidden = true; empty.hidden = false; }
  }

  /**
   * แปลง canvas ต้นฉบับเป็นลายเซ็นพร้อมใช้ → data URL หรือ '' (ไม่พบเส้น)
   * whiteToClear: รูปถ่าย/สแกน = ทำพื้นสว่างให้โปร่ง (เส้นจางขอบนุ่ม)
   */
  function toSign(src, whiteToClear) {
    var w = src.width, h = src.height;
    var ctx = src.getContext('2d');
    var px = ctx.getImageData(0, 0, w, h);
    var d = px.data;
    var minX = w, minY = h, maxX = -1, maxY = -1;
    for (var y = 0; y < h; y++) {
      for (var x = 0; x < w; x++) {
        var i = (y * w + x) * 4;
        if (whiteToClear) {
          var lum = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
          var a = lum <= 140 ? 255 : (lum >= 200 ? 0 : Math.round((200 - lum) * 255 / 60));
          d[i + 3] = Math.min(d[i + 3], a);
        }
        if (d[i + 3] > 24) {
          if (x < minX) { minX = x; }
          if (x > maxX) { maxX = x; }
          if (y < minY) { minY = y; }
          if (y > maxY) { maxY = y; }
        }
      }
    }
    if (maxX < 0) { return ''; }
    ctx.putImageData(px, 0, 0);
    minX = Math.max(0, minX - PAD); minY = Math.max(0, minY - PAD);
    maxX = Math.min(w - 1, maxX + PAD); maxY = Math.min(h - 1, maxY + PAD);
    var cw = maxX - minX + 1, ch = maxY - minY + 1;
    var k = Math.min(1, MAX_W / cw, MAX_H / ch);
    var out = doc.createElement('canvas');
    out.width = Math.max(20, Math.round(cw * k));
    out.height = Math.max(10, Math.round(ch * k));
    var octx = out.getContext('2d');
    octx.imageSmoothingQuality = 'high';
    octx.drawImage(src, minX, minY, cw, ch, 0, 0, out.width, out.height);
    return out.toDataURL('image/png');
  }

  function useSign(url) {
    data.value = url;
    removeIn.value = '';
    showPreview(url);
    pad.classList.add('is-new');
    pad.classList.remove('is-del');
    removeBtn.hidden = false;
    say('ลายเซ็นใหม่ยังไม่บันทึก กด "บันทึก" ด้านล่าง');
  }

  // ─ อัปโหลดรูป ─
  $('sf_file').addEventListener('change', function () {
    var f = this.files && this.files[0];
    this.value = '';
    if (!f) { return; }
    if (!/^image\//.test(f.type)) { say('เลือกไฟล์รูปภาพ (jpg / png)', true); return; }
    if (f.size > 15 * 1024 * 1024) { say('รูปใหญ่เกิน 15MB', true); return; }
    var reader = new FileReader();
    reader.onload = function () {
      var im = new Image();
      im.onload = function () {
        // ย่อก่อนประมวลผล (รูปมือถือใหญ่มาก)
        var k = Math.min(1, 1600 / im.width, 1600 / im.height);
        var c = doc.createElement('canvas');
        c.width = Math.max(1, Math.round(im.width * k));
        c.height = Math.max(1, Math.round(im.height * k));
        c.getContext('2d').drawImage(im, 0, 0, c.width, c.height);
        var url = toSign(c, true);
        if (!url) { say('ไม่พบเส้นลายเซ็นในรูป ลองถ่ายให้ชัดบนกระดาษขาว', true); return; }
        useSign(url);
      };
      im.onerror = function () { say('เปิดรูปนี้ไม่ได้ ลองไฟล์อื่น', true); };
      im.src = reader.result;
    };
    reader.readAsDataURL(f);
  });

  // ─ ลบลายเซ็น ─
  removeBtn.addEventListener('click', function () {
    data.value = '';
    if (hadSign) {
      removeIn.value = '1';
      pad.classList.add('is-del');
      pad.classList.remove('is-new');
      say('จะลบลายเซ็นเมื่อกด "บันทึก"');
    } else {
      showPreview('');
      pad.classList.remove('is-new');
      say('');
    }
    removeBtn.hidden = true;
  });

  // ─ เซ็นบนจอ ─
  var drawBox = $('sf_draw'), cv = $('sf_canvas'), cx = cv.getContext('2d'), drawing = false, inked = false, last = null;
  function resetCanvas() {
    cx.clearRect(0, 0, cv.width, cv.height);
    cx.lineCap = 'round';
    cx.lineJoin = 'round';
    cx.strokeStyle = '#0f172a';
    cx.lineWidth = 3.2;
    inked = false;
  }
  function pos(e) {
    var r = cv.getBoundingClientRect();
    return { x: (e.clientX - r.left) * cv.width / r.width, y: (e.clientY - r.top) * cv.height / r.height };
  }
  cv.addEventListener('pointerdown', function (e) {
    drawing = true;
    last = pos(e);
    cv.setPointerCapture(e.pointerId);
    cx.beginPath();
    cx.arc(last.x, last.y, cx.lineWidth / 2, 0, Math.PI * 2);
    cx.fillStyle = cx.strokeStyle;
    cx.fill();
    inked = true;
    e.preventDefault();
  });
  cv.addEventListener('pointermove', function (e) {
    if (!drawing) { return; }
    var p = pos(e);
    cx.beginPath();
    cx.moveTo(last.x, last.y);
    // ปากกาที่มีแรงกด: เส้นหนาบางตามแรงกด
    if (e.pressure && e.pointerType === 'pen') { cx.lineWidth = 1.6 + e.pressure * 3.4; }
    cx.lineTo(p.x, p.y);
    cx.stroke();
    last = p;
    e.preventDefault();
  });
  ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (t) {
    cv.addEventListener(t, function () { drawing = false; });
  });
  $('sf_draw_btn').addEventListener('click', function () {
    resetCanvas();
    drawBox.hidden = false;
    drawBox.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  });
  $('sf_draw_clear').addEventListener('click', resetCanvas);
  $('sf_draw_cancel').addEventListener('click', function () { drawBox.hidden = true; });
  $('sf_draw_use').addEventListener('click', function () {
    if (!inked) { say('ยังไม่ได้เซ็นในกรอบ', true); return; }
    var url = toSign(cv, false);
    if (!url) { say('ยังไม่ได้เซ็นในกรอบ', true); return; }
    useSign(url);
    drawBox.hidden = true;
  });

  // กันออกจากหน้าโดยลายเซ็นใหม่ยังไม่บันทึก
  var dirty = false, sending = false;
  form.addEventListener('input', function () { dirty = true; });
  form.addEventListener('submit', function () { sending = true; $('sf_save').disabled = true; });
  global.addEventListener('beforeunload', function (e) {
    if (sending) { return; }
    if (dirty || data.value !== '' || removeIn.value !== '') { e.preventDefault(); e.returnValue = ''; }
  });
})(window);
