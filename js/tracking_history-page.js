/**
 * วัตถุประสงค์และขอบเขต:
 * บันทึกประวัติติดตาม — validate แล้ว redirect `save_tracking_history`
 * แจ้งเตือน / ยืนยันผ่าน `mnMaintenanceFlowAlert` / `mnMaintenanceFlowConfirm`
 */

/**
 * Purpose:
 * แปลง d/m/Y เป็น Y-m-d สำหรับส่งบันทึก
 *
 * Parameters สำคัญ:
 * - s: สตริงวันที่แบบ วว/ดด/ปปปป
 *
 * Return value:
 * - string Y-m-d หรือ '' ถ้าไม่ถูกต้อง
 */
function mnTrackingHistoryParseDmy(s) {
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
  return y + '-' + ('0' + mo).slice(-2) + '-' + ('0' + d).slice(-2);
}

/**
 * Purpose:
 * หลังยืนยัน — ส่ง query ไป `save_tracking_history`
 *
 * Parameters สำคัญ:
 * - ไม่มี
 *
 * Return value:
 * - undefined
 */
function mnTrackingHistoryDoSave() {
  var trackDate = document.getElementById('th_date_tracking');
  var nextDue = document.getElementById('th_date_nextdue');
  var det = document.getElementById('th_detail');
  var usr = document.getElementById('th_user');
  var q = 'th_ts_id=' + encodeURIComponent(document.getElementById('th_ts_id').value)
    + '&th_trp_id=' + encodeURIComponent(document.getElementById('th_trp_id').value)
    + '&th_tsp_id=' + encodeURIComponent(document.getElementById('th_tsp_id').value)
    + '&th_date_tracking=' + encodeURIComponent(mnTrackingHistoryParseDmy(trackDate ? trackDate.value : ''))
    + '&th_date_nextdue=' + encodeURIComponent(mnTrackingHistoryParseDmy(nextDue ? nextDue.value : ''))
    + '&th_status_job=' + encodeURIComponent(document.getElementById('th_status_job').value)
    + '&th_detail=' + encodeURIComponent(det.value)
    + '&th_user=' + encodeURIComponent(usr.value);
  window.location = 'save_tracking_history?' + q;
}

/**
 * Purpose:
 * ตรวจค่าแล้วถามยืนยัน ก่อนส่งไป `save_tracking_history`
 *
 * Parameters สำคัญ:
 * - ไม่มี
 *
 * Return value:
 * - undefined
 */
function mnTrackingHistorySave() {
  var trackDate = document.getElementById('th_date_tracking');
  var nextDue = document.getElementById('th_date_nextdue');
  var det = document.getElementById('th_detail');
  var usr = document.getElementById('th_user');
  if (!trackDate || mnTrackingHistoryParseDmy(trackDate.value) === '') {
    window.mnMaintenanceFlowAlert('กรุณาระบุ วันที่ติดตามเป็น วว/ดด/ปปปป', 'warning');
    if (trackDate) {
      trackDate.focus();
    }
    return;
  }
  if (!nextDue || mnTrackingHistoryParseDmy(nextDue.value) === '') {
    window.mnMaintenanceFlowAlert('กรุณาระบุ วันที่ติดตามถัดไปเป็น วว/ดด/ปปปป', 'warning');
    if (nextDue) {
      nextDue.focus();
    }
    return;
  }
  if (!det || det.value === '') {
    window.mnMaintenanceFlowAlert('กรุณาระบุ รายละเอียด', 'warning');
    if (det) {
      det.focus();
    }
    return;
  }
  if (!usr || usr.value === '') {
    window.mnMaintenanceFlowAlert('ไม่พบชื่อผู้บันทึกจาก session — ติดต่อผู้ดูแลระบบ', 'warning');
    if (det) {
      det.focus();
    }
    return;
  }
  window.mnMaintenanceFlowConfirm('คุณต้องการบันทึกข้อมูลหรือไม่!!!', function () {
    mnTrackingHistoryDoSave();
  });
}

(function () {
  function bindDmyMask(sel) {
    var el = document.querySelector(sel);
    if (!el || typeof window.jQuery === 'undefined' || !jQuery.fn || !jQuery.fn.mask) {
      return;
    }
    jQuery(el).mask('99/99/9999');
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      bindDmyMask('#th_date_tracking');
      bindDmyMask('#th_date_nextdue');
    });
  } else {
    bindDmyMask('#th_date_tracking');
    bindDmyMask('#th_date_nextdue');
  }
})();
