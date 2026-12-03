/**
 * โมดูลร่วมสำหรับตัวอย่างเอกสาร A4 (iframe + พิมพ์ PDF)
 * ใช้กับใบเสนอราคา และขยายไปใบประเมินในอนาคต
 */
(function (global) {
  'use strict';

  var PDF_CO = {
    th: 'บริษัท บิทคอมไบน์ จำกัด',
    en: 'Bit Combine Co.,Ltd.',
    addr: '93/60 หมู่ 6 ถ.โรจนะ ต.ไผ่ลิง พระนครศรีอยุธยา 13000',
    contact: ['โทร (035) 335-300 (Auto)', 'แฟกซ์ (035) 335-400'],
    web: 'www.bitcombine.co.th'
  };

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function pdfDate(v) {
    var m = String(v || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? m[3] + '/' + m[2] + '/' + m[1] : String(v || '');
  }

  function pdfSig(html) { return html.replace(/<span class="pt">[^<]*<\/span>/, ''); }

  function pdfHash(s) {
    var h = 0x811c9dc5;
    for (var i = 0; i < s.length; i++) {
      h ^= s.charCodeAt(i);
      h = (h + ((h << 1) + (h << 4) + (h << 7) + (h << 8) + (h << 24))) >>> 0;
    }
    return ('0000000' + h.toString(16)).slice(-8);
  }

  function postJSON(url, body) {
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(body)
    }).then(function (r) {
      if (r.status === 401) { throw new Error('auth'); }
      if (!r.ok) { throw new Error('HTTP ' + r.status); }
      return r.json();
    });
  }

  /**
   * สร้าง overlay ตัวอย่างเอกสาร
   *
   * @param {object} opt — title, subtitle, endpoint, trpId, canStore, buildHtml, fileName, delSelector, bodyClass, onClose
   */
  function createViewer(opt) {
    var doc = global.document;
    var stored = opt.storedEdit || null;
    var draft = null;
    var view = null;
    var DEL = opt.delSelector || '.qv-parts tbody tr,.info tr,.kv li';

    function pdfWhen(at) {
      var m = String(at || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
      return m ? m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] + ':' + m[5] : '';
    }

    function ensure() {
      if (view) { return view; }
      var el = doc.createElement('div');
      el.className = 'mn-ar-pdfv';
      el.hidden = true;
      el.setAttribute('role', 'dialog');
      el.setAttribute('aria-modal', 'true');
      el.setAttribute('aria-label', opt.title || 'ตัวอย่างเอกสาร');
      el.innerHTML = '<div class="mn-ar-pdfv__bar">'
        + '<div class="mn-ar-pdfv__ttl"><b><i class="fa fa-file-pdf-o" aria-hidden="true"></i> ' + esc(opt.title || 'ตัวอย่างเอกสาร') + '</b>'
        + '<span>' + esc(opt.subtitle || '') + '</span></div>'
        + '<div class="mn-ar-pdfv__btns">'
        + '<span class="mn-ar-pdfv__dirty" hidden></span>'
        + '<button type="button" class="mn-ar-qr__btn" data-pv="reset"><i class="fa fa-undo" aria-hidden="true"></i> คืนค่าเดิม</button>'
        + (opt.canStore ? '<button type="button" class="mn-ar-qr__btn mn-ar-pdfv__store" data-pv="save" disabled><i class="fa fa-floppy-o" aria-hidden="true"></i> บันทึกฉบับแก้ไข</button>' : '')
        + '<button type="button" class="mn-ar-qr__btn" data-pv="close">ปิด</button>'
        + '<button type="button" class="mn-ar-pdfv__go" data-pv="print"><i class="fa fa-download" aria-hidden="true"></i> บันทึกเป็น PDF</button>'
        + '</div></div><iframe class="mn-ar-pdfv__frame" title="ตัวอย่างเอกสาร"></iframe>';
      doc.body.appendChild(el);
      el.addEventListener('click', function (e) {
        var b = e.target.closest('[data-pv]');
        if (!b || b.disabled) { return; }
        var act = b.getAttribute('data-pv');
        if (act === 'close') { close(); }
        else if (act === 'print') { print(); }
        else if (act === 'save') { store(); }
        else if (act === 'reset') { reset(); }
      });
      doc.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !el.hidden) { close(); } });
      view = {
        el: el, frame: el.querySelector('iframe'), dirtyEl: el.querySelector('.mn-ar-pdfv__dirty'),
        storeBtn: el.querySelector('[data-pv="save"]'), dirty: false, unsaved: false, fromStore: false, sig: '', hash: ''
      };
      return view;
    }

    function badge() {
      var v = view;
      var el = v.dirtyEl;
      el.classList.remove('is-saved');
      if (v.unsaved) {
        el.textContent = opt.canStore ? 'ยังไม่บันทึกฉบับแก้ไข' : 'มีการแก้ไข';
        el.hidden = false;
      } else if (v.fromStore && stored) {
        el.textContent = 'ฉบับแก้ไข บันทึก ' + pdfWhen(stored.at) + (stored.by ? ' ' + stored.by : '');
        el.classList.add('is-saved');
        el.hidden = false;
      } else {
        el.hidden = true;
      }
      if (v.storeBtn) { v.storeBtn.disabled = !v.unsaved; }
    }

    function setState(dirty, unsaved, fromStore) {
      view.dirty = dirty;
      view.unsaved = unsaved;
      view.fromStore = fromStore;
      badge();
    }

    function sheet() {
      var d = view.frame.contentWindow.document;
      var sh = d.getElementById('sheet');
      if (sh) {
        Array.prototype.forEach.call(sh.querySelectorAll('.hot'), function (el) { el.classList.remove('hot'); });
      }
      return sh;
    }

    function bindEdit(d, sh) {
      var x = d.getElementById('x');
      var hot = null;
      var hideTimer = 0;
      var hide = function () {
        clearTimeout(hideTimer);
        if (hot) { hot.classList.remove('hot'); }
        hot = null;
        x.style.display = 'none';
      };
      var hideSoon = function () { clearTimeout(hideTimer); hideTimer = setTimeout(hide, 700); };
      var pick = function (t) {
        if (!t || !t.closest) { return null; }
        var h2 = t.closest('#sheet h2');
        if (h2 && h2.parentNode && h2.parentNode.tagName === 'SECTION') { return { el: h2.parentNode, at: h2 }; }
        var el = t.closest(DEL);
        return el && sh.contains(el) ? { el: el, at: el } : null;
      };
      var show = function (t) {
        if (t === x) { clearTimeout(hideTimer); return; }
        var p = pick(t);
        if (!p) { if (hot) { hideSoon(); } return; }
        clearTimeout(hideTimer);
        if (p.el === hot) { return; }
        if (hot) { hot.classList.remove('hot'); }
        hot = p.el;
        var r = p.at.getBoundingClientRect();
        var br = d.body.getBoundingClientRect();
        x.style.top = (r.top - br.top + Math.max(0, Math.min(4, r.height / 2 - 11))) + 'px';
        var inside = p.el.classList && (p.el.classList.contains('pic') || p.el.classList.contains('stat'));
        x.style.left = (r.right - br.left + (inside ? -26 : 6)) + 'px';
        x.style.display = 'block';
      };
      d.addEventListener('mouseover', function (e) { show(e.target); });
      d.addEventListener('click', function (e) { if (e.target !== x) { show(e.target); } });
      d.documentElement.addEventListener('mouseleave', hideSoon);
      x.addEventListener('click', function (e) {
        e.preventDefault();
        if (!hot) { return; }
        var el = hot;
        var tb = el.parentNode;
        hide();
        el.parentNode.removeChild(el);
        if (tb && tb.closest && tb.closest('.qv-parts')) {
          Array.prototype.forEach.call(tb.querySelectorAll('td.n'), function (td, i) { td.textContent = String(i + 1); });
        }
        setState(true, true, view.fromStore);
      });
      sh.addEventListener('input', function () { setState(true, true, view.fromStore); });
      sh.addEventListener('paste', function (e) {
        var t = e.clipboardData ? e.clipboardData.getData('text/plain') : '';
        e.preventDefault();
        if (t) { d.execCommand('insertText', false, t); }
      });
    }

    function load(fresh) {
      ensure();
      var html = opt.buildHtml();
      view.sig = pdfSig(html);
      view.hash = pdfHash(view.sig);
      var d = view.frame.contentWindow.document;
      d.open();
      d.write(html);
      d.close();
      var sh = d.getElementById('sheet');
      bindEdit(d, sh);
      if (!fresh && draft && draft.sig === view.sig) {
        sh.innerHTML = draft.html;
        setState(true, !!draft.unsaved, !draft.unsaved && !!stored);
        return;
      }
      setState(false, false, false);
      if (fresh || !stored || !opt.canStore) { return; }
      if (stored.sig === view.hash) {
        sh.innerHTML = stored.html;
        setState(true, false, true);
      }
    }

    function store() {
      var sh = sheet();
      if (!sh || !opt.canStore) { return; }
      if (view.storeBtn) { view.storeBtn.disabled = true; }
      return postJSON(opt.endpoint, { action: 'save', trp_id: opt.trpId, html: sh.innerHTML, sig: view.hash })
        .then(function (r) {
          if (!r || !r.ok) { throw new Error(r && r.error ? r.error : 'save'); }
          stored = r.edit;
          draft = null;
          setState(true, false, true);
        })
        .catch(function () {
          badge();
          if (typeof global.mnModalAlert === 'function') {
            global.mnModalAlert('บันทึกฉบับแก้ไขไม่สำเร็จ', { variant: 'warning' });
          }
        });
    }

    function reset() {
      var go = function () {
        draft = null;
        if (!stored || !opt.canStore) { load(true); return; }
        postJSON(opt.endpoint, { action: 'clear', trp_id: opt.trpId })
          .then(function (r) {
            if (!r || !r.ok) { throw new Error('clear'); }
            stored = null;
            load(true);
          });
      };
      if (typeof global.mnModalConfirm === 'function') {
        global.mnModalConfirm('คืนค่าเดิมจากข้อมูลล่าสุด ข้อความที่แก้จะหายทั้งหมด', {
          title: 'คืนค่าเดิม', variant: 'warning', okLabel: 'คืนค่าเดิม', cancelLabel: 'ยกเลิก', onConfirm: go
        });
      } else if (global.confirm('คืนค่าเดิม?')) { go(); }
    }

    function open() {
      ensure();
      view.el.hidden = false;
      if (opt.bodyClass) { doc.body.classList.add(opt.bodyClass); }
      load(false);
    }

    function close() {
      if (!view || view.el.hidden) { return; }
      var sh = sheet();
      if (sh && view.dirty) { draft = { sig: view.sig, html: sh.innerHTML, unsaved: view.unsaved }; }
      view.el.hidden = true;
      if (opt.bodyClass) { doc.body.classList.remove(opt.bodyClass); }
      if (typeof opt.onClose === 'function') { opt.onClose(); }
    }

    function print() {
      var w = view.frame.contentWindow;
      var d = w.document;
      var pt = d.querySelector('.pt');
      if (pt) {
        var now = new Date();
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };
        pt.textContent = pad(now.getDate()) + '/' + pad(now.getMonth() + 1) + '/' + now.getFullYear() + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
      }
      var x = d.getElementById('x');
      if (x) { x.style.display = 'none'; }
      var title0 = doc.title;
      var fname = typeof opt.fileName === 'function' ? opt.fileName() : 'document';
      doc.title = fname;
      d.title = fname;
      w.focus();
      w.print();
      doc.title = title0;
    }

    return {
      open: open, close: close, load: load, setStored: function (e) { stored = e; }
    };
  }

  global.mnDocPrint = {
    PDF_CO: PDF_CO,
    esc: esc,
    pdfDate: pdfDate,
    pdfHash: pdfHash,
    pdfSig: pdfSig,
    postJSON: postJSON,
    createViewer: createViewer
  };
}(typeof window !== 'undefined' ? window : this));