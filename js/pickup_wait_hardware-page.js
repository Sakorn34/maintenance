/**
 * วัตถุประสงค์และขอบเขต:
 * ฟอร์มแจ้ง pickup wait hardware — validate แล้ว redirect `save_pickup_wait_hardware`
 * แจ้งเตือน / ยืนยันผ่าน `mnMaintenanceFlowAlert` / `mnMaintenanceFlowConfirm`
 */

/**
 * Purpose:
 * แปลง d/m/Y เป็น Y-m-d (ตรวจความถูกต้องของวัน)
 *
 * Parameters สำคัญ:
 * - s: สตริงวันที่ วว/ดด/ปปปป
 *
 * Return value:
 * - string d/m/Y ที่ผ่าน validation หรือ '' ถ้าไม่ถูกต้อง
 */
function mnPickupWaitHwParseDmy(s) {
  var raw = (s || '').trim();
  var m = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(raw);
  if (!m) {
    return '';
  }
  var d = parseInt(m[1], 10);
  var mo = parseInt(m[2], 10);
  var y = parseInt(m[3], 10);
  if (mo < 1 || mo > 12 || d < 1 || d > 31) {
    return '';
  }
  var dt = new Date(y, mo - 1, d);
  if (dt.getFullYear() !== y || dt.getMonth() !== mo - 1 || dt.getDate() !== d) {
    return '';
  }
  return d + '/' + mo + '/' + y;
}

/**
 * Purpose:
 * ดึงตัวเลขเบอร์มือถือ 10 หลักจากค่าที่กรอก
 *
 * Parameters สำคัญ:
 * - raw: ข้อความในช่องเบอร์
 *
 * Return value:
 * - string ตัวเลข 0–10 หลัก
 */
function mnPickupWaitHwMobile10Digits(raw) {
  var d = String(raw || '').replace(/\D/g, '');
  if (d.indexOf('66') === 0 && d.length >= 11) {
    d = '0' + d.slice(2);
  }
  if (d.length > 10) {
    d = d.slice(0, 10);
  }
  return d;
}

/**
 * Purpose:
 * จัดรูปแบบเบอร์มือถือเป็น 000-000-0000
 *
 * Parameters สำคัญ:
 * - raw: ข้อความในช่องเบอร์
 *
 * Return value:
 * - string
 */
function mnPickupWaitHwFmtMobile10(raw) {
  var d = mnPickupWaitHwMobile10Digits(raw);
  if (!d) {
    return '';
  }
  if (d.length <= 3) {
    return d;
  }
  if (d.length <= 6) {
    return d.slice(0, 3) + '-' + d.slice(3);
  }
  return d.slice(0, 3) + '-' + d.slice(3, 6) + '-' + d.slice(6, 10);
}

/**
 * Purpose:
 * หลังยืนยัน — สร้างข้อความ `trp_contact_pickup` แล้วไป `save_pickup_wait_hardware`
 *
 * Parameters สำคัญ:
 * - id: `trp_id` (สงวนไว้ให้สอดคล้องเดิม)
 *
 * Return value:
 * - undefined
 */
function mnPickupWaitHwDoSave(id) {
  var due = document.getElementById('trp_duedate_pickup');
  var cust = document.getElementById('trp_contact_customer');
  var tel = document.getElementById('trp_contact_tel');
  var user = document.getElementById('trp_user_inform');
  var remarks = document.getElementById('trp_remarks') ? document.getElementById('trp_remarks').value : '';
  var dueFmt = mnPickupWaitHwParseDmy(due ? due.value : '');
  var telFmt = mnPickupWaitHwFmtMobile10(tel ? tel.value : '');
  var detail = 'วันที่นัด : ' + dueFmt + '<br>' + cust.value + '<br>' + telFmt + '<br>' + remarks + '<br>ผู้แจ้ง : ' + user.value;
  var trpId = document.getElementById('trp_id').value;
  var q = 'trp_id=' + encodeURIComponent(trpId)
    + '&trp_contact_pickup=' + encodeURIComponent(detail)
    + '&trp_user_inform=' + encodeURIComponent(user.value);
  window.location = 'save_pickup_wait_hardware?' + q;
}

/**
 * Purpose:
 * ตรวจค่าแล้วถามยืนยัน ก่อนส่งไป `save_pickup_wait_hardware`
 *
 * Parameters สำคัญ:
 * - id: `trp_id` (สงวนไว้ให้สอดคล้องเดิม)
 *
 * Return value:
 * - undefined
 */
function mnPickupWaitHwSaveInform(id) {
  var due = document.getElementById('trp_duedate_pickup');
  var cust = document.getElementById('trp_contact_customer');
  var tel = document.getElementById('trp_contact_tel');
  var user = document.getElementById('trp_user_inform');
  if (!due || mnPickupWaitHwParseDmy(due.value) === '') {
    window.mnMaintenanceFlowAlert('กรุณาระบุ วันเข้ารับพัสดุเป็น วว/ดด/ปปปป', 'warning');
    if (due) {
      due.focus();
    }
    return;
  }
  if (!cust || cust.value === '') {
    window.mnMaintenanceFlowAlert('กรุณาระบุ ชื่อคนติดต่อหน้างาน', 'warning');
    if (cust) {
      cust.focus();
    }
    return;
  }
  if (!tel || mnPickupWaitHwMobile10Digits(tel.value).length !== 10) {
    window.mnMaintenanceFlowAlert('กรุณาระบุ เบอร์มือถือ 10 หลัก (รูปแบบ 000-000-0000)', 'warning');
    if (tel) {
      tel.focus();
    }
    return;
  }
  tel.value = mnPickupWaitHwFmtMobile10(tel.value);
  if (!user || user.value === '') {
    window.mnMaintenanceFlowAlert('ไม่พบชื่อผู้บันทึกจาก session — ติดต่อผู้ดูแลระบบ', 'warning');
    if (due) {
      due.focus();
    }
    return;
  }
  window.mnMaintenanceFlowConfirm('คุณต้องการบันทึกข้อมูลหรือไม่!!!', function () {
    mnPickupWaitHwDoSave(id);
  });
}

(function () {
  function bindPickupFormInputs() {
    var due = document.getElementById('trp_duedate_pickup');
    var tel = document.getElementById('trp_contact_tel');
    var $ = window.jQuery;
    if ($ && $.fn && $.fn.mask) {
      if (due) {
        $(due).mask('99/99/9999');
      }
      if (tel) {
        $(tel).mask('999-999-9999');
      }
    } else if (tel) {
      function refreshTel() {
        tel.value = mnPickupWaitHwFmtMobile10(tel.value);
      }
      tel.addEventListener('input', refreshTel);
      tel.addEventListener('keyup', refreshTel);
      tel.addEventListener('paste', function () {
        setTimeout(refreshTel, 0);
      });
      tel.addEventListener('blur', refreshTel);
    }
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindPickupFormInputs);
  } else {
    bindPickupFormInputs();
  }
})();
