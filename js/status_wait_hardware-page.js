/**
 * วัตถุประสงค์และขอบเขต:
 * พฤติกรรมฝั่งเบราว์เซอร์ของหน้า `status_wait_hardware` — เปลี่ยนสถานะ filter, เปิดหน้าแก้ไขรับเครื่อง (แก้เครื่องสำรองไปที่ `detail_job` จาก PHP)
 * แจ้งเตือน / ยืนยันผ่าน `mnMaintenanceFlowAlert` / `mnMaintenanceFlowConfirm` (หลังโหลด `mn-maintenance-flow-modals.js`)
 *
 * Flow:
 * ฟังก์ชันเรียกจาก inline handler เช่น `sort_company`, `saveStatus`
 */

function mnWaitHwCancelStatus() {
  window.location.reload();
}

/**
 * Purpose:
 * ไปหน้าแก้ไขรอรับเครื่องตาม `trp_id`
 *
 * Parameters สำคัญ:
 * - id: `trp_id`
 * - idRow: เลขแถว (สงวนไว้ให้สอดคล้องเดิม)
 *
 * Return value:
 * - undefined
 */
function mnWaitHwEditStatus(id, idRow) {
  window.location = 'update_wait_hardware?trp_id=' + encodeURIComponent(String(id));
}

/**
 * Purpose:
 * หลังยืนยัน — ปิดการแก้แถวแล้ว redirect ไป `update_wait_hardware` พร้อมพารามิเตอร์บันทึก
 *
 * Parameters สำคัญ:
 * - id: `trp_id`
 * - idRow: index แถว
 *
 * Return value:
 * - undefined
 */
function mnWaitHwSaveStatusAfterConfirm(id, idRow) {
  var elReceive = document.getElementById('w_date_receive' + idRow);
  var elSn = document.getElementById('w_sn' + idRow);
  var elBuy = document.getElementById('w_date_buy' + idRow);
  var rowEl = document.getElementById('row' + idRow);
  if (rowEl) {
    rowEl.style.backgroundColor = 'rgba(240, 240, 240, 0.5)';
  }
  var ids = ['w_date_receive', 'w_sn', 'w_date_buy', 'w_repair_age', 'w_insurance', 'w_repair_inform', 'w_backup'];
  for (var i = 0; i < ids.length; i++) {
    var el = document.getElementById(ids[i] + idRow);
    if (el) {
      el.disabled = true;
    }
  }

  var dateReceive = elReceive.value;
  var sn = elSn.value;
  var dateBuy = elBuy.value;
  var repairAge = document.getElementById('w_repair_age' + idRow) ? document.getElementById('w_repair_age' + idRow).value : '';
  var insurance = document.getElementById('w_insurance' + idRow) ? document.getElementById('w_insurance' + idRow).value : '';
  var repairInform = document.getElementById('w_repair_inform' + idRow) ? document.getElementById('w_repair_inform' + idRow).value : '';

  var maUser = document.getElementById('trp_user_recive_ma' + idRow);
  var q = 'trp_id=' + encodeURIComponent(String(id))
    + '&w_date_receive=' + encodeURIComponent(dateReceive)
    + '&w_sn=' + encodeURIComponent(sn)
    + '&w_date_buy=' + encodeURIComponent(dateBuy)
    + '&w_repair_age=' + encodeURIComponent(repairAge)
    + '&w_insurance=' + encodeURIComponent(insurance)
    + '&w_repair_inform=' + encodeURIComponent(repairInform)
    + '&trp_user_recive_ma=' + encodeURIComponent(maUser ? maUser.value : '');
  window.location = 'save_wait_hardware?' + q;
}

/**
 * Purpose:
 * ตรวจค่าฟิลด์แล้วถามยืนยัน ก่อน redirect ไป `update_wait_hardware` พร้อมพารามิเตอร์บันทึก
 *
 * Parameters สำคัญ:
 * - id: `trp_id`
 * - idRow: index แถว
 *
 * Return value:
 * - undefined
 */
function mnWaitHwSaveStatus(id, idRow) {
  var elReceive = document.getElementById('w_date_receive' + idRow);
  var elSn = document.getElementById('w_sn' + idRow);
  var elBuy = document.getElementById('w_date_buy' + idRow);
  if (!elReceive || !elSn || !elBuy) {
    return;
  }
  if (elReceive.value === '') {
    window.mnMaintenanceFlowAlert('กรุณาระบุ วันที่รับซ่อม', 'warning');
    elReceive.focus();
    return;
  }
  if (elSn.value === '') {
    window.mnMaintenanceFlowAlert('กรุณาระบุ เลข SN เครื่องซ่อม', 'warning');
    elSn.focus();
    return;
  }
  if (elBuy.value === '') {
    window.mnMaintenanceFlowAlert('กรุณาระบุ วันที่ซื้อ', 'warning');
    elBuy.focus();
    return;
  }
  window.mnMaintenanceFlowConfirm('คุณต้องการบันทึกข้อมูลหรือไม่!!!', function () {
    mnWaitHwSaveStatusAfterConfirm(id, idRow);
  });
}

/**
 * Purpose:
 * กรองตามบริษัทผ่าน query string
 *
 * Parameters สำคัญ:
 * - com: ค่าจาก select
 *
 * Return value:
 * - undefined
 */
function mnWaitHwSortCompany(com) {
  if (com === 'All' || com === '') {
    window.location = 'status_wait_hardware';
  } else {
    window.location = 'status_wait_hardware?company=' + encodeURIComponent(com);
  }
}

/**
 * Purpose:
 * กรองตามสินค้าผ่าน query string
 *
 * Parameters สำคัญ:
 * - prod: ค่าจาก select
 *
 * Return value:
 * - undefined
 */
function mnWaitHwSortProduct(prod) {
  if (prod === 'All' || prod === '') {
    window.location = 'status_wait_hardware';
  } else {
    window.location = 'status_wait_hardware?product=' + encodeURIComponent(prod);
  }
}

/**
 * Purpose:
 * เปิด sheet P1 ฝัง iframe สำหรับ pickup / tracking จากการ์ดรายการ
 *
 * Parameters สำคัญ:
 * - href: URL เป้าหมาย (จะเพิ่ม embed=1)
 * - title: ข้อความสำหรับ title ของ iframe
 *
 * Return value:
 * - undefined
 */
function mnWhSheetEmbedUrl(href) {
  var h = String(href || '');
  if (h.indexOf('embed=1') !== -1) {
    return h;
  }
  return h + (h.indexOf('?') >= 0 ? '&' : '?') + 'embed=1';
}

/**
 * Purpose:
 * แสดง overlay sheet + โหลดฟอร์มใน iframe
 */
function mnWhSheetOpen(href, title) {
  var overlay = document.getElementById('mn_wh_sheet_overlay');
  var iframe = document.getElementById('mn_wh_sheet_iframe');
  var titleEl = document.getElementById('mn_wh_sheet_title');
  if (!overlay || !iframe) {
    return;
  }
  iframe.title = title || 'ฟอร์มบันทึก';
  if (titleEl) {
    titleEl.textContent = title || 'ฟอร์ม';
  }
  iframe.src = mnWhSheetEmbedUrl(href);
  overlay.removeAttribute('hidden');
  overlay.setAttribute('aria-hidden', 'false');
  overlay.classList.add('is-open');
  document.body.classList.add('mn-wh-sheet-open');
}

/**
 * Purpose:
 * ปิด sheet และล้าง iframe
 */
function mnWhSheetClose() {
  var overlay = document.getElementById('mn_wh_sheet_overlay');
  var iframe = document.getElementById('mn_wh_sheet_iframe');
  if (!overlay || !iframe) {
    return;
  }
  overlay.classList.remove('is-open');
  overlay.setAttribute('hidden', '');
  overlay.setAttribute('aria-hidden', 'true');
  document.body.classList.remove('mn-wh-sheet-open');
  iframe.src = 'about:blank';
}

/**
 * Purpose:
 * เรียกจากหน้า save ใน iframe หลังบันทึกสำเร็จ — ปิด sheet แล้ว reload รายการ
 */
function mnWhSheetOnChildSaved() {
  mnWhSheetClose();
  window.location.reload();
}

window.mnWhSheetOpen = mnWhSheetOpen;
window.mnWhSheetClose = mnWhSheetClose;
window.mnWhSheetOnChildSaved = mnWhSheetOnChildSaved;

(function () {
  function bindWhSheetChrome() {
    var overlay = document.getElementById('mn_wh_sheet_overlay');
    var closeBtn = document.getElementById('mn_wh_sheet_close');
    if (!overlay) {
      return;
    }
    if (closeBtn) {
      closeBtn.addEventListener('click', function () {
        mnWhSheetClose();
      });
    }
    overlay.addEventListener('click', function (ev) {
      if (ev.target === overlay) {
        mnWhSheetClose();
      }
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && overlay.classList.contains('is-open')) {
        mnWhSheetClose();
      }
    });
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindWhSheetChrome);
  } else {
    bindWhSheetChrome();
  }
})();

/**
 * Purpose:
 * การ์ดลอยเร่งติดตาม — ยุบ/ขยาย, กดรายการแล้วเลื่อนไปการ์ด, ปุ่มเปิดแท็บต้องติดตาม
 */
function mnWaitHwDockInit() {
  var dock = document.getElementById('mn_wh_urgent_dock');
  if (!dock) {
    return;
  }
  var chev = document.getElementById('mn_wh_dock_chevron');
  var dockStateKey = 'mn_wh_dock_collapsed';

  /**
   * Purpose:
   * ตั้งสถานะยุบ/ขยายการ์ดลอย — จำใน sessionStorage จนกว่าผู้ใช้จะกดลูกศรเอง
   */
  function setDockCollapsed(collapsed) {
    dock.classList.toggle('is-collapsed', collapsed);
    if (chev) {
      chev.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    }
    try {
      window.sessionStorage.setItem(dockStateKey, collapsed ? '1' : '0');
    } catch (e) { /* private mode */ }
  }

  function toggleDock() {
    setDockCollapsed(!dock.classList.contains('is-collapsed'));
  }

  try {
    if (window.sessionStorage.getItem(dockStateKey) === '1') {
      setDockCollapsed(true);
    }
  } catch (e) { /* private mode */ }

  if (chev) {
    chev.addEventListener('click', function () {
      toggleDock();
    });
  }
  var tabFollow = document.getElementById('mn_wh_dock_tab_follow');
  if (tabFollow) {
    tabFollow.addEventListener('click', function () {
      var btn = document.querySelector('[data-wh-tab="follow"]');
      if (btn) {
        btn.click();
      }
    });
  }
  dock.querySelectorAll('[data-wh-dock-goto]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = btn.getAttribute('data-wh-dock-goto');
      mnWaitHwDockGotoItem(dock, btn, id);
    });
  });
}

/**
 * Purpose:
 * กดรายการในการ์ดลอย → เลื่อนไปการ์ด + มาสคอตกระโดดมาชี้ นอน 3 วินาที แล้วหายกลับแถบ
 *
 * Parameters สำคัญ:
 * - dock: องค์ประกอบ #mn_wh_urgent_dock
 * - btn: ปุ่มรายการที่กด
 * - trpId: รหัส trp_id เป้าหมาย
 */
function mnWaitHwDockGotoItem(dock, btn, trpId) {
  if (dock.classList.contains('mn-wh-dock--mascot-away')) {
    return;
  }
  var card = document.getElementById('wh-card-' + trpId);
  if (!card) {
    return;
  }
  if (card.hidden) {
    var allTab = document.querySelector('[data-wh-tab="all"]');
    if (allTab) {
      allTab.click();
    }
  }
  card.classList.add('is-dock-flash');
  window.setTimeout(function () {
    card.classList.remove('is-dock-flash');
  }, 3600);
  card.scrollIntoView({ behavior: 'smooth', block: 'center' });

  var barMascot = dock.querySelector('.mn-wh-dock__mascot');
  if (!barMascot) {
    return;
  }
  dock.classList.add('mn-wh-dock--mascot-away');
  barMascot.classList.add('is-away');

  var fly = barMascot.cloneNode(true);
  fly.classList.remove('mn-wh-dock__mascot');
  fly.classList.add('mn-wh-dock__mascot-fly');
  fly.classList.remove('is-away');
  fly.removeAttribute('id');
  document.body.appendChild(fly);

  var sizeW = 56;
  var sizeH = 62;
  var fromBtn = btn.getBoundingClientRect();
  var startX = fromBtn.left + fromBtn.width * 0.12 - sizeW * 0.45;
  var startY = fromBtn.top + 8 - sizeH;

  fly.style.left = Math.round(startX) + 'px';
  fly.style.top = Math.round(startY) + 'px';

  var runAtCard = function () {
    var anchor = mnWaitHwDockMainCardAnchor(card, dock, sizeW, sizeH);
    var cardRect = card.getBoundingClientRect();
    var aimX = cardRect.left + Math.min(200, cardRect.width * 0.45);
    var aimY = cardRect.top + cardRect.height * 0.42;
    var shoulderX = anchor.x + sizeW * 0.58;
    var shoulderY = anchor.y + sizeH * 0.52;
    var armDeg =
      (Math.atan2(aimY - shoulderY, aimX - shoulderX) * 180) / Math.PI - 35;
    if (armDeg > 18) {
      armDeg = 18;
    }
    if (armDeg < -86) {
      armDeg = -86;
    }
    fly.style.setProperty('--mn-point-arm', armDeg + 'deg');

    window.requestAnimationFrame(function () {
      fly.classList.add('is-phase-jump');
      window.setTimeout(function () {
        fly.classList.remove('is-phase-jump');
        fly.classList.add('is-phase-fly');
        fly.style.left = Math.round(anchor.x) + 'px';
        fly.style.top = Math.round(anchor.y) + 'px';
        window.setTimeout(function () {
          fly.classList.remove('is-phase-fly');
          fly.classList.add('is-phase-point');
          window.setTimeout(function () {
            fly.classList.remove('is-phase-point');
            fly.classList.add('is-phase-lie');
            window.setTimeout(function () {
              fly.classList.add('is-phase-vanish');
              window.setTimeout(function () {
                if (fly.parentNode) {
                  fly.parentNode.removeChild(fly);
                }
                barMascot.classList.remove('is-away');
                dock.classList.remove('mn-wh-dock--mascot-away');
              }, 700);
            }, 3000);
          }, 700);
        }, 920);
      }, 480);
    });
  };

  mnWaitHwDockAfterScroll(runAtCard);
}

/**
 * Purpose:
 * รอเลื่อนหน้าเสร็จก่อนคำนวณตำแหน่งการ์ดหลัก (กันมาสคอตไปโผล่ทับการ์ดลอย)
 *
 * Parameters สำคัญ:
 * - fn: เรียกเมื่อพร้อม
 */
function mnWaitHwDockAfterScroll(fn) {
  var done = false;
  var finish = function () {
    if (done) {
      return;
    }
    done = true;
    fn();
  };
  window.setTimeout(finish, 850);
  if (typeof window.onscrollend !== 'undefined') {
    window.addEventListener('scrollend', finish, { once: true });
  }
}

/**
 * Purpose:
 * จุดยืนมาสคอตบนหน้าหลัก — ชิดซ้ายการ์ด `wh-card` ชี้เข้าไปในรายการ (อยู่นอกการ์ดลอย)
 *
 * Return value:
 * - object { x, y }
 */
function mnWaitHwDockMainCardAnchor(card, dock, w, h) {
  var to = card.getBoundingClientRect();
  var dockRect = dock ? dock.getBoundingClientRect() : null;
  var pad = 10;
  var dockLeft = dockRect ? dockRect.left : window.innerWidth;
  var x = to.left - w - 18;
  if (x + w + pad > dockLeft) {
    x = dockLeft - w - pad - 6;
  }
  x = Math.max(pad, x);
  var y = to.top + to.height * 0.42 - h * 0.5;
  y = Math.max(pad, Math.min(y, window.innerHeight - h - pad));
  return { x: x, y: y };
}

window.mnWaitHwDockInit = mnWaitHwDockInit;

(function () {
  function runDock() {
    mnWaitHwDockInit();
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', runDock);
  } else {
    runDock();
  }
})();
