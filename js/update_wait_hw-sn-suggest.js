/**
 * แนะนำ S/N ใต้ช่อง `#w_sn` ขณะพิมพ์ — ไม่ดึง focus ออกจากช่อง (เลือกด้วย mousedown + preventDefault)
 * markup: `.mn-rh-sn-field` > `#w_sn` + `#w_sn_suggest`
 */
(function (global) {
  'use strict';

  var doc = global.document;

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function init() {
    var sn = doc.getElementById('w_sn');
    var box = doc.getElementById('w_sn_suggest');
    if (!sn || !box) {
      return;
    }
    var product = sn.getAttribute('data-product') || '';
    var seq = 0;
    var typing = 0;
    var activeIdx = -1;

    function hide() {
      box.hidden = true;
      box.innerHTML = '';
      activeIdx = -1;
    }

    function show() {
      box.hidden = false;
    }

    function pick(snVal) {
      sn.value = snVal;
      hide();
      sn.dispatchEvent(new Event('input', { bubbles: true }));
      sn.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function render(items) {
      if (!items || !items.length) {
        hide();
        return;
      }
      box.innerHTML = items
        .map(function (it, i) {
          var meta = it.product ? esc(it.product) : '';
          if (it.source) {
            meta += (meta ? ' · ' : '') + esc(it.source);
          }
          return (
            '<button type="button" class="mn-rh-sn-suggest__item" role="option" data-idx="' + i + '" data-sn="' + esc(it.sn) + '">'
            + '<span class="mn-rh-sn-suggest__sn">' + esc(it.sn) + '</span>'
            + (meta ? '<span class="mn-rh-sn-suggest__meta">' + meta + '</span>' : '')
            + '</button>'
          );
        })
        .join('');
      show();
    }

    function load() {
      var q = sn.value.trim();
      if (q.length < 2) {
        hide();
        return;
      }
      var my = ++seq;
      fetch(
        'sn_suggest?q=' + encodeURIComponent(q) + '&product=' + encodeURIComponent(product) + '&limit=12',
        { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }
      )
        .then(function (r) {
          if (!r.ok) {
            throw new Error('HTTP ' + r.status);
          }
          return r.json();
        })
        .then(function (res) {
          if (my !== seq) {
            return;
          }
          render(res.items || []);
        })
        .catch(function () {
          if (my === seq) {
            hide();
          }
        });
    }

    sn.addEventListener('input', function () {
      var v = sn.value;
      if (v.length === 1 && !/^[A-Za-z0-9]/.test(v)) {
        sn.value = '';
      }
      clearTimeout(typing);
      typing = global.setTimeout(load, 220);
    });

    sn.addEventListener('blur', function () {
      global.setTimeout(hide, 160);
    });

    sn.addEventListener('focus', function () {
      if (sn.value.trim().length >= 2) {
        load();
      }
    });

    box.addEventListener('mousedown', function (ev) {
      var btn = ev.target.closest('[data-sn]');
      if (!btn) {
        return;
      }
      ev.preventDefault();
      pick(btn.getAttribute('data-sn') || '');
    });

    sn.addEventListener('keydown', function (ev) {
      var opts = box.querySelectorAll('[data-sn]');
      if (box.hidden || !opts.length) {
        return;
      }
      if (ev.key === 'ArrowDown') {
        ev.preventDefault();
        activeIdx = Math.min(activeIdx + 1, opts.length - 1);
      } else if (ev.key === 'ArrowUp') {
        ev.preventDefault();
        activeIdx = Math.max(activeIdx - 1, 0);
      } else if (ev.key === 'Enter' && activeIdx >= 0) {
        ev.preventDefault();
        pick(opts[activeIdx].getAttribute('data-sn') || '');
        return;
      } else if (ev.key === 'Escape') {
        hide();
        return;
      } else {
        return;
      }
      opts.forEach(function (el, i) {
        el.classList.toggle('is-active', i === activeIdx);
      });
      if (activeIdx >= 0 && opts[activeIdx]) {
        opts[activeIdx].scrollIntoView({ block: 'nearest' });
      }
    });
  }

  if (doc.readyState === 'loading') {
    doc.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
}(typeof window !== 'undefined' ? window : this));