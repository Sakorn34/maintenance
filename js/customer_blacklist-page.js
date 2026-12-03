/**
 * หน้า customer_blacklist — ยืนยันก่อนลบ
 */
(function (global) {
  'use strict';
  var doc = global.document;

  function alertModal(msg, variant) {
    if (typeof global.mnModalAlert === 'function') {
      global.mnModalAlert(String(msg), { variant: variant || 'warning' });
    } else {
      global.alert(String(msg));
    }
  }

  doc.querySelectorAll('.mn-cbl-del-form').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      var name = form.getAttribute('data-company') || 'รายการนี้';
      if (typeof global.mnModalConfirm === 'function') {
        e.preventDefault();
        global.mnModalConfirm('ลบ Blacklist «' + name + '» ออกจากทะเบียน?', {
          title: 'ลบรายการ',
          variant: 'danger',
          okLabel: 'ลบ',
          cancelLabel: 'ยกเลิก',
          onConfirm: function () { form.submit(); },
        });
      } else if (!global.confirm('ลบ Blacklist «' + name + '»?')) {
        e.preventDefault();
      }
    });
  });
})();