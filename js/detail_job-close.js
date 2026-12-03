/**
 * detail_job — ปิดใบงานทันที (Admin/Manager) จากปุ่มในแถบหัวเครื่อง (mn-dj2-mh)
 */
(function (global) {
  'use strict';

  var CFG = global.MN_DETAIL_JOB || {};

  function alertMsg(msg, variant) {
    if (typeof global.mnModalAlert === 'function') {
      global.mnModalAlert(String(msg), { variant: variant || 'warning' });
      return;
    }
    global.alert(msg);
  }

  function promptReason(status, spareLeft, onOk) {
    var intro = 'สถานะปัจจุบัน "' + status + '" จะเปลี่ยนเป็น "เสร็จสิ้น" ปิดแล้วแก้รายการนี้ต่อไม่ได้';
    if (spareLeft > 0) {
      intro += '\n\nยังมีเครื่องสำรองค้าง ' + spareLeft + ' เครื่อง — ยืนยันปิดใบงานทันทีอยู่ดี';
    }
    if (typeof global.mnModalPrompt === 'function') {
      global.mnModalPrompt({
        title: 'ปิดใบงาน',
        hint: intro,
        fieldLabel: 'หมายเหตุตอนปิดงาน',
        initialValue: '',
        okLabel: 'ปิดใบงาน',
        cancelLabel: 'ยกเลิก',
        variant: 'danger',
        onConfirm: function (v) {
          var t = String(v || '').replace(/^\s+|\s+$/g, '');
          if (t === '') {
            alertMsg('ใส่หมายเหตุก่อนปิดใบงาน', 'warning');
            return;
          }
          onOk(t);
        }
      });
      return;
    }
    var v = global.prompt(intro + '\n\nหมายเหตุ:', '');
    if (v === null) { return; }
    v = String(v).replace(/^\s+|\s+$/g, '');
    if (v === '') { alertMsg('ใส่หมายเหตุก่อนปิดใบงาน', 'warning'); return; }
    onOk(v);
  }

  function postClose(trpId, reason) {
    var fd = new FormData();
    fd.append('ts_id', String(CFG.tsId || ''));
    fd.append('trp_id', String(trpId));
    fd.append('reason', reason);
    fetch('detail_job_close', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data && data.ok) {
          var extra = data.spare_left > 0 ? ' (ยังมีเครื่องสำรองค้าง ' + data.spare_left + ' เครื่อง)' : '';
          if (typeof global.mnModalAlert === 'function') {
            global.mnModalAlert('ปิดใบงานแล้ว — สถานะเป็นเสร็จสิ้น' + extra, {
              variant: 'success',
              onClose: function () { global.location.reload(); }
            });
          } else {
            global.alert('ปิดใบงานแล้ว');
            global.location.reload();
          }
          return;
        }
        alertMsg((data && data.error) ? data.error : 'ปิดใบงานไม่สำเร็จ', 'danger');
      })
      .catch(function () { alertMsg('เชื่อมต่อไม่สำเร็จ', 'danger'); });
  }

  function postNote(trpId, reason) {
    var fd = new FormData();
    fd.append('ts_id', String(CFG.tsId || ''));
    fd.append('trp_id', String(trpId));
    fd.append('reason', reason);
    fetch('detail_job_force_close_note', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data && data.ok) {
          if (typeof global.mnModalAlert === 'function') {
            global.mnModalAlert('บันทึกหมายเหตุแล้ว', { variant: 'success', onClose: function () { global.location.reload(); } });
          } else {
            global.location.reload();
          }
          return;
        }
        alertMsg((data && data.error) ? data.error : 'บันทึกไม่สำเร็จ', 'danger');
      })
      .catch(function () { alertMsg('เชื่อมต่อไม่สำเร็จ', 'danger'); });
  }

  function bind() {
    document.addEventListener('click', function (e) {
      var editBtn = e.target.closest && e.target.closest('[data-dj-close-reason]');
      if (editBtn) {
        e.preventDefault();
        var trpId = parseInt(editBtn.getAttribute('data-dj-close-reason'), 10);
        if (!trpId) { return; }
        var save = function (reason) { postNote(trpId, reason); };
        if (typeof global.mnModalPrompt === 'function') {
          global.mnModalPrompt({
            title: 'หมายเหตุตอนปิดงาน',
            hint: 'ข้อความที่ใส่ตอนกดปิดงาน — แสดงในกล่องแดงใต้หัวเครื่อง',
            fieldLabel: 'หมายเหตุตอนปิดงาน',
            okLabel: 'บันทึก',
            cancelLabel: 'ยกเลิก',
            variant: 'info',
            onConfirm: function (v) {
              var t = String(v || '').replace(/^\s+|\s+$/g, '');
              if (t === '') { alertMsg('ใส่หมายเหตุ', 'warning'); return; }
              save(t);
            }
          });
        } else {
          var v = global.prompt('หมายเหตุการปิดใบงาน:', '');
          if (v !== null && String(v).replace(/^\s+|\s+$/g, '') !== '') { save(String(v).replace(/^\s+|\s+$/g, '')); }
        }
        return;
      }
      if (!CFG.canForceCloseJob) { return; }
      var btn = e.target.closest && e.target.closest('[data-dj-close]');
      if (!btn) { return; }
      e.preventDefault();
      var trpId = parseInt(btn.getAttribute('data-trp-id'), 10);
      if (!trpId) { return; }
      var status = btn.getAttribute('data-status') || '';
      var spareLeft = parseInt(btn.getAttribute('data-spare-left'), 10) || 0;
      var doClose = function (reason) { postClose(trpId, reason); };
      if (typeof global.mnModalConfirm === 'function') {
        global.mnModalConfirm('ต้องการปิดใบงานเครื่องนี้ทันทีหรือไม่', {
          title: 'ยืนยันปิดใบงาน',
          variant: 'warning',
          okLabel: 'ถัดไป',
          cancelLabel: 'ยกเลิก',
          onConfirm: function () { promptReason(status, spareLeft, doClose); }
        });
      } else if (global.confirm('ปิดใบงานเครื่องนี้ทันที?')) {
        promptReason(status, spareLeft, doClose);
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bind);
  } else {
    bind();
  }
}(window));