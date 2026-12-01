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
  var mini = document.getElementById('mn_wh_dock_mini');
  var dockStateKey = 'mn_wh_dock_collapsed';
  var mascotApi = window.MnWhDockMascot || null;
  var morphTimers = [];
  var morphing = false;

  function morphLater(fn, ms) {
    morphTimers.push(window.setTimeout(fn, ms));
  }

  function reducedMotion() {
    return !!(mascotApi && mascotApi.prefersReducedMotion());
  }

  function setMascotMode(collapsed, animate) {
    if (mascotApi && typeof mascotApi.setMode === 'function') {
      mascotApi.setMode(dock, collapsed ? 'mini' : 'rail', animate);
    }
  }

  /**
   * Purpose:
   * เปลี่ยน class แล้วให้กล่องค่อย ๆ เปลี่ยนขนาดจากขนาดปัจจุบันไปขนาดใหม่ (height: auto ทำ transition เองไม่ได้)
   * วัดขนาดปลายทางตอนปิด transition ชั่วคราว — ไม่งั้น offsetHeight คืนค่าต้นทางของ transition
   */
  function animateBox(applyClasses) {
    var fromW = dock.offsetWidth;
    var fromH = dock.offsetHeight;
    dock.style.transition = 'none';
    dock.style.width = '';
    dock.style.height = '';
    applyClasses();
    var toW = dock.offsetWidth;
    var toH = dock.offsetHeight;
    dock.style.width = fromW + 'px';
    dock.style.height = fromH + 'px';
    void dock.offsetHeight;
    dock.style.transition = '';
    void dock.offsetHeight;
    dock.style.width = toW + 'px';
    dock.style.height = toH + 'px';
  }

  function clearBox() {
    dock.style.width = '';
    dock.style.height = '';
  }

  function finishMorph() {
    morphing = false;
    clearBox();
    dock.classList.remove('is-morphing', 'is-fading');
  }

  /**
   * Purpose:
   * ตั้งสถานะยุบ/ขยายการ์ดลอย — จำใน sessionStorage จนกว่าผู้ใช้จะเปลี่ยนเอง
   * ย่อ: จางเนื้อหา (120ms) → หดกล่อง + ย้ายมาสคอตไปกลาง (240ms) → ปิดพื้นการ์ด + ฟองจำนวนเด้งขึ้น
   * ขยาย: ย้อนลำดับ — ซ่อนฟอง/คืนพื้นการ์ด → ขยายกล่อง + มาสคอตกลับหัวการ์ด → เนื้อหาค่อย ๆ ปรากฏ
   *
   * Parameters สำคัญ:
   * - collapsed: true = ย่อเป็น mini mascot
   * - animate: false = ตั้งทันที (ตอนโหลดหน้า / reduced motion)
   */
  function setDockCollapsed(collapsed, animate) {
    if (morphing || (mascotApi && mascotApi.isBusy())) {
      return;
    }
    if (chev) {
      chev.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    }
    try {
      window.sessionStorage.setItem(dockStateKey, collapsed ? '1' : '0');
    } catch (e) { /* private mode */ }
    dock.classList.add('is-ready');

    if (!animate || reducedMotion()) {
      dock.classList.toggle('is-mini-layout', collapsed);
      dock.classList.toggle('is-collapsed', collapsed);
      setMascotMode(collapsed, false);
      return;
    }

    var refocus = collapsed
      ? (document.activeElement === chev ? mini : null)
      : (document.activeElement === mini ? chev : null);
    morphing = true;
    dock.classList.add('is-morphing');

    if (collapsed) {
      dock.style.height = dock.offsetHeight + 'px';
      dock.classList.add('is-fading');
      morphLater(function () {
        animateBox(function () {
          dock.classList.add('is-mini-layout');
        });
        setMascotMode(true, true);
        morphLater(function () {
          dock.classList.add('is-collapsed');
          if (refocus) {
            refocus.focus({ preventScroll: true });
          }
          morphLater(finishMorph, 180);
        }, 240);
      }, 120);
      return;
    }

    dock.classList.remove('is-collapsed');
    dock.classList.add('is-fading');
    morphLater(function () {
      animateBox(function () {
        dock.classList.remove('is-mini-layout');
      });
      setMascotMode(false, true);
      morphLater(function () {
        clearBox();
        dock.classList.remove('is-fading');
        if (refocus) {
          refocus.focus({ preventScroll: true });
        }
        morphLater(finishMorph, 130);
      }, 240);
    }, 90);
  }

  try {
    if (window.sessionStorage.getItem(dockStateKey) === '1') {
      setDockCollapsed(true, false);
    }
  } catch (e) { /* private mode */ }

  if (chev) {
    chev.addEventListener('click', function () {
      setDockCollapsed(true, true);
    });
  }
  if (mini) {
    mini.addEventListener('click', function () {
      setDockCollapsed(false, true);
    });
  }

  /**
   * Purpose:
   * อัปเดตตัวเลขจำนวนรายการ (หัวการ์ด + ฟอง mini) — เด้งฟอง 1 ครั้งเฉพาะเมื่อค่าเปลี่ยนจริง
   *
   * Parameters สำคัญ:
   * - n: จำนวนรายการเร่งติดตาม (int ≥ 0)
   */
  function setDockCount(n) {
    n = Math.max(0, parseInt(n, 10) || 0);
    var changed = false;
    dock.querySelectorAll('[data-wh-dock-count]').forEach(function (el) {
      if (el.textContent !== String(n)) {
        el.textContent = String(n);
        changed = true;
      }
    });
    if (!changed) {
      return;
    }
    if (mini) {
      mini.setAttribute('title', 'เร่งติดตาม — รอรับเครื่อง (' + n + ' รายการ)');
      mini.setAttribute('aria-label', 'เปิดการ์ดเร่งติดตาม — รอรับเครื่อง ' + n + ' รายการ');
    }
    var num = dock.querySelector('.mn-wh-dock__bubble-num');
    if (num && !reducedMotion()) {
      num.classList.remove('is-pop');
      void num.offsetWidth;
      num.classList.add('is-pop');
    }
  }
  window.mnWaitHwDockSetCount = setDockCount;
  var bubbleNum = dock.querySelector('.mn-wh-dock__bubble-num');
  if (bubbleNum) {
    bubbleNum.addEventListener('animationend', function () {
      bubbleNum.classList.remove('is-pop');
    });
  }
  var dockList = dock.querySelector('.mn-wh-dock__list');
  if (dockList && window.MutationObserver) {
    new MutationObserver(function () {
      setDockCount(dockList.querySelectorAll('.mn-wh-dock__card').length);
    }).observe(dockList, { childList: true });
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
  if (window.MnWhDockMascot && typeof window.MnWhDockMascot.init === 'function') {
    window.MnWhDockMascot.init(dock);
  }
}

/**
 * Purpose:
 * กดรายการในการ์ดลอย → เปิดแท็บทั้งหมดถ้าการ์ดถูกกรองซ่อน, ไฮไลต์ + เลื่อนไปการ์ด แล้วให้ `MnWhDockMascot` เล่นภาพกระโดด
 *
 * Parameters สำคัญ:
 * - dock: องค์ประกอบ #mn_wh_urgent_dock
 * - btn: ปุ่มรายการที่กด
 * - trpId: รหัส trp_id เป้าหมาย
 */
function mnWaitHwDockGotoItem(dock, btn, trpId) {
  var card = document.getElementById('wh-card-' + trpId);
  if (!card) {
    return;
  }
  if (window.MnWhDockMascot && window.MnWhDockMascot.isBusy()) {
    return;
  }
  if (card.hidden) {
    var allTab = document.querySelector('[data-wh-tab="all"]');
    if (allTab) {
      allTab.click();
    }
  }
  card.classList.remove('is-dock-flash');
  void card.offsetWidth;
  card.classList.add('is-dock-flash');
  window.clearTimeout(card._mnFlashTimer);
  card._mnFlashTimer = window.setTimeout(function () {
    card.classList.remove('is-dock-flash');
  }, 3600);
  var reduceMotion = window.MnWhDockMascot && window.MnWhDockMascot.prefersReducedMotion();
  var behavior = reduceMotion ? 'auto' : 'smooth';
  var dockRect = dock.getBoundingClientRect();
  var cardRect = card.getBoundingClientRect();
  if (cardRect.right > dockRect.left && !dock.classList.contains('is-collapsed')) {
    // จอแคบ: การ์ดลอยบังกลางจอ — เลื่อนการ์ดขึ้นไปใต้ header เว้นที่ให้มาสคอตยืนบนขอบการ์ด
    var header = document.querySelector('.header');
    var headerBottom = header ? header.getBoundingClientRect().bottom : 0;
    window.scrollTo({ top: window.pageYOffset + cardRect.top - headerBottom - 72, behavior: behavior });
  } else {
    card.scrollIntoView({ behavior: behavior, block: 'center' });
  }
  if (window.MnWhDockMascot && typeof window.MnWhDockMascot.gotoItem === 'function') {
    window.MnWhDockMascot.gotoItem(dock, card);
  }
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
