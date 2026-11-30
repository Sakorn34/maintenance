/**
 * หน้ามือถือแนบรูป/วิดีโออาการตอนเปิดใบซ่อม (add_job_mobile) — เปิดจาก QR บนหน้าเปิดใบซ่อม
 * เลือกเครื่อง → ถ่าย/เลือกรูป (ย่อก่อนส่ง) หรือวิดีโอ (ส่งเป็นท่อน) → ไฟล์ขึ้นหน้าคอมทันที
 */
(function () {
  'use strict';
  var B = window.mnAjmb;
  if (!B) { return; }
  var doc = document;
  var row = B.row || 1;
  var rows = [];
  var items = [];
  var pending = [];

  function $(id) { return doc.getElementById(id); }
  function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
  function toast(msg, bad) {
    var t = $('mn_pu_toast');
    t.textContent = msg;
    t.className = 'mn-pu-toast is-on' + (bad ? ' is-bad' : '');
    clearTimeout(toast.tm);
    toast.tm = setTimeout(function () { t.className = 'mn-pu-toast'; }, 2600);
  }
  function post(fd) {
    fd.append('t', B.t);
    return fetch('add_job_mobile', { method: 'POST', body: fd, credentials: 'omit' })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'server ตอบกลับไม่ถูกต้อง (HTTP ' + r.status + ')' }; }); })
      .catch(function () { return { ok: false, error: 'ส่งไม่สำเร็จ ตรวจอินเทอร์เน็ต' }; });
  }

  function load() {
    return fetch('add_job_mobile?t=' + encodeURIComponent(B.t) + '&action=state', { credentials: 'omit' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j.ok) { doc.body.innerHTML = '<main class="mn-pu mn-pu--msg"><div class="mn-pu-msg"><i class="fa fa-chain-broken" aria-hidden="true"></i><h1>' + esc(j.error || 'ลิงก์ใช้ไม่ได้') + '</h1></div></main>'; return; }
        rows = j.rows || [];
        items = j.items || [];
        if (!rows.some(function (r) { return r.row === row; })) { row = rows.length ? rows[0].row : 1; }
        $('mn_ajmb_exp').textContent = 'ใช้ได้ถึง ' + j.expiresText + ' น.';
        render();
      }).catch(function () {});
  }

  function render() {
    $('mn_ajmb_rows').innerHTML = rows.length > 1 ? '<p class="mn-ajmb-lb">แนบให้เครื่องไหน</p>' + rows.map(function (r) {
      return '<button type="button" class="mn-ajmb-row' + (r.row === row ? ' is-on' : '') + '" data-row="' + r.row + '">เครื่องที่ ' + r.row
        + (r.label ? ' <small>' + esc(r.label) + '</small>' : '') + '</button>';
    }).join('') : (rows[0] && rows[0].label ? '<p class="mn-ajmb-lb">เครื่อง: <b>' + esc(rows[0].label) + '</b></p>' : '');
    var mine = items.filter(function (it) { return it.row === row; });
    $('mn_ajmb_list').innerHTML = pending.filter(function (p) { return p.row === row; }).map(function (p) {
      return '<div class="mn-ajmb-it is-busy"><span class="mn-ajmb-pic"><i class="fa fa-circle-o-notch fa-spin" aria-hidden="true"></i></span><span>' + esc(p.name) + (p.pct ? ' ' + p.pct + '%' : '') + '</span></div>';
    }).join('') + mine.map(function (it) {
      var pic = it.kind === 'image' ? '<img src="add_job_mobile?t=' + encodeURIComponent(B.t) + '&amp;v=' + it.id + '" alt="" />' : '<i class="fa fa-play-circle" aria-hidden="true"></i>';
      return '<div class="mn-ajmb-it"><span class="mn-ajmb-pic' + (it.kind === 'video' ? ' is-vid' : '') + '">' + pic + '</span><span class="mn-ajmb-name">' + esc(it.name || (it.kind === 'video' ? 'วิดีโอ' : 'รูป'))
        + '</span><button type="button" class="mn-ajmb-del" data-del="' + it.id + '" aria-label="ลบ"><i class="fa fa-trash-o" aria-hidden="true"></i></button></div>';
    }).join('') || '<p class="mn-ajmb-empty">ยังไม่มีไฟล์ของเครื่องนี้</p>';
  }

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
        Promise.all([make(2000, 0.85), make(480, 0.75)]).then(function (b) { URL.revokeObjectURL(url); ok(b); }, bad);
      };
      img.onerror = function () { URL.revokeObjectURL(url); bad(new Error('เปิดรูปนี้ไม่ได้')); };
      img.src = url;
    });
  }

  function sendVideo(p, file) {
    var size = Math.max(262144, B.chunk || 4194304);
    var total = Math.max(1, Math.ceil(file.size / size));
    var uid = '';
    var bytes = new Uint8Array(12);
    window.crypto.getRandomValues(bytes);
    for (var i = 0; i < bytes.length; i++) { uid += ('0' + bytes[i].toString(16)).slice(-2); }
    function one(idx, tries) {
      var fd = new FormData();
      fd.append('action', 'vchunk'); fd.append('row', p.row); fd.append('uid', uid); fd.append('idx', idx); fd.append('total', total);
      fd.append('size', file.size); fd.append('name', file.name);
      fd.append('chunk', file.slice(idx * size, Math.min(file.size, (idx + 1) * size)), 'chunk');
      return post(fd).then(function (j) {
        if (!j.ok && /อินเทอร์เน็ต|HTTP/.test(j.error || '') && tries < 2) { return one(idx, tries + 1); }
        p.pct = Math.min(99, Math.round((idx + 1) / total * 100));
        render();
        return (!j.ok || idx === total - 1) ? j : one(idx + 1, 0);
      });
    }
    return one(0, 0);
  }

  function add(files, kind) {
    Array.prototype.forEach.call(files, function (file) {
      var isVid = kind === 'video' || /^video\//.test(file.type);
      if (isVid && file.size > B.videoMb * 1048576) { toast('วิดีโอใหญ่เกิน ' + B.videoMb + ' MB', true); return; }
      var p = { row: row, name: file.name || (isVid ? 'วิดีโอ' : 'รูป'), pct: 0 };
      pending.push(p);
      render();
      var go = isVid ? sendVideo(p, file) : shrink(file).then(function (b) {
        var fd = new FormData();
        fd.append('action', 'image'); fd.append('row', p.row); fd.append('name', file.name || 'photo.jpg');
        fd.append('photo', b[0], 'photo.jpg'); fd.append('thumb', b[1], 'thumb.jpg');
        return post(fd);
      });
      go.then(function (j) {
        pending.splice(pending.indexOf(p), 1);
        if (j && j.ok) { toast('ส่งแล้ว ' + p.name); } else { toast((j && j.error) || 'ส่งไม่สำเร็จ', true); }
        return load();
      }, function (e) {
        pending.splice(pending.indexOf(p), 1);
        toast((e && e.message) || 'ส่งไม่สำเร็จ', true);
        render();
      });
    });
  }

  doc.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-pick],[data-row],[data-del]');
    if (!b) { return; }
    if (b.hasAttribute('data-pick')) { $('mn_ajmb_' + b.getAttribute('data-pick')).click(); }
    else if (b.hasAttribute('data-row')) { row = +b.getAttribute('data-row'); render(); }
    else if (b.hasAttribute('data-del')) {
      var fd = new FormData();
      fd.append('action', 'del'); fd.append('id', b.getAttribute('data-del'));
      post(fd).then(function (j) { if (!j.ok) { toast(j.error || 'ลบไม่ได้', true); } load(); });
    }
  });
  [['cam', 'image'], ['lib', 'image'], ['vcam', 'video'], ['vlib', 'video']].forEach(function (x) {
    var inp = $('mn_ajmb_' + x[0]);
    inp.addEventListener('change', function () { add(inp.files, x[1]); inp.value = ''; });
  });

  load();
  setInterval(function () { if (!pending.length) { load(); } }, 8000);
})();
