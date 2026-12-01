/**
 * วัตถุประสงค์และขอบเขต:
 * มาสคอตบนหัวการ์ดลอย「เร่งติดตาม」หน้า `status_wait_hardware` — เดิน/พักบนราง และกระโดดไปการ์ดรายการที่ผู้ใช้กด
 *
 * องค์ประกอบหลัก:
 * - Rail controller: สลับ idle ↔ walk ด้วย setTimeout + CSS transition ของ `left` (ไม่มี loop ค้างตลอดเวลา)
 * - Journey state machine: anticipate → jump → travel (โค้ง rAF) → land → point → celebrate → return
 * - Personality: กะพริบตาสุ่ม 3–7 วินาที + ท่าพิเศษตอนว่าง (เอียงหัว / บิดขี้เกียจ / โบกมือ) แบบสุ่มห่าง ๆ
 *   เงียบลงเมื่อผู้ใช้กำลังทำงาน (scroll / พิมพ์ / คลิกนอกการ์ด) และเมื่อแท็บถูกซ่อน
 * - Mode: 'rail' (การ์ดขยาย เดินบนหัวการ์ด) | 'mini' (การ์ดย่อ ยืนนิ่งกลางพื้นที่ mini ไม่เดิน)
 *
 * ลำดับความสำคัญ: journey > morph ของ dock > hover > ท่าพิเศษ > กะพริบตา > หายใจ
 * (ท่าพิเศษเริ่มได้เมื่อไม่มีอย่างอื่นที่สูงกว่าเท่านั้น และถูกยกเลิกทันทีเมื่อ journey / morph เริ่ม)
 *
 * การแบ่งหน้าที่ (กัน transform ชนกัน):
 * - Motion layer = ตัว `.mn-wh-dock__mascot-fly` (left / top / transform) + เงา — JS ในไฟล์นี้เท่านั้น
 * - Pose layer = class `is-pose-*` / `is-gesture-*` / `is-blink` → CSS กำหนดท่า ไม่หมุนแขนขาจาก JS
 *
 * ตัวอย่าง: MnWhDockMascot.init(dock); MnWhDockMascot.setMode(dock, 'mini', true); MnWhDockMascot.gotoItem(dock, card);
 */

// ────────────────────────────────────────────────────────────────────────────────
// ค่าคงที่และสถานะ
// ────────────────────────────────────────────────────────────────────────────────

var MnWhDockMascot = (function () {
  var FLY_W = 56;
  var FLY_H = 62;
  var POSES = ['anticipate', 'jump', 'travel', 'land', 'point', 'celebrate'];
  var WALK_PX_PER_S = 30;

  var busy = false;
  var rafId = null;
  var journeyTimers = [];
  var railTimer = null;
  var railGen = 0;

  var MINI_LEFT = 'calc(50% - 26px)';
  var RAIL_HOME_LEFT = '4%';
  var MORPH_MS = 260;
  var QUIET_MS = 20000;
  var GESTURE_GAP_MS = 8000;
  var HOVER_WAVE_COOLDOWN_MS = 12000;
  var GESTURES = {
    tilt: { ms: 1900, min: 20000, max: 35000 },
    stretch: { ms: 2000, min: 30000, max: 60000 },
    wave: { ms: 1700, min: 45000, max: 90000 },
  };

  var life = {
    dock: null,
    mascot: null,
    mode: 'rail',
    hover: false,
    quietUntil: 0,
    gesture: '',
    gestureTimer: null,
    blinkTimer: null,
    schedTimer: null,
    modeTimer: null,
    nextAt: {},
    lastGestureEnd: 0,
    lastHoverWave: 0,
  };

  // ────────────────────────────────────────────────────────────────────────────────
  // helpers
  // ────────────────────────────────────────────────────────────────────────────────

  /**
   * Purpose:
   * ผู้ใช้เปิด prefers-reduced-motion หรือไม่ — ถ้าเปิดจะไม่เดินและไม่กระโดด
   *
   * Return value:
   * - boolean
   */
  function prefersReducedMotion() {
    try {
      return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    } catch (e) {
      return false;
    }
  }

  function later(fn, ms) {
    journeyTimers.push(window.setTimeout(fn, ms));
  }

  function clearJourney() {
    if (rafId !== null) {
      window.cancelAnimationFrame(rafId);
      rafId = null;
    }
    while (journeyTimers.length) {
      window.clearTimeout(journeyTimers.pop());
    }
  }

  function easeInOutSine(t) {
    return -(Math.cos(Math.PI * t) - 1) / 2;
  }

  /**
   * Purpose:
   * tween ด้วย requestAnimationFrame — มีตัวเดียวในแต่ละช่วง ยกเลิกตัวเก่าก่อนเริ่มเสมอ
   */
  function tween(ms, onFrame, onDone) {
    if (rafId !== null) {
      window.cancelAnimationFrame(rafId);
    }
    var t0 = null;
    var step = function (ts) {
      if (t0 === null) {
        t0 = ts;
      }
      var u = Math.min(1, (ts - t0) / ms);
      onFrame(u);
      if (u < 1) {
        rafId = window.requestAnimationFrame(step);
      } else {
        rafId = null;
        if (onDone) {
          onDone();
        }
      }
    };
    rafId = window.requestAnimationFrame(step);
  }

  /**
   * Purpose:
   * ตั้งท่า (pose layer) — ล้าง class ท่าเดิมก่อนเสมอ กันท่าค้างซ้อนกัน
   *
   * Parameters สำคัญ:
   * - name: ชื่อท่าใน POSES หรือ '' = ยืนปกติ
   */
  function setPose(fly, name) {
    for (var i = 0; i < POSES.length; i++) {
      fly.classList.remove('is-pose-' + POSES[i]);
    }
    if (name) {
      fly.classList.add('is-pose-' + name);
    }
    fly.setAttribute('data-mascot-state', name || 'idle');
  }

  /**
   * Purpose:
   * ตั้ง motion layer — ตำแหน่งบนจอ, ยกตัว, เอียงทั้งตัว และเงาที่ต้องติดพื้น
   *
   * Parameters สำคัญ:
   * - m: { x, y, lift, rot, shadowScale, shadowOpacity }
   */
  function setMotion(fly, m) {
    var lift = m.lift || 0;
    fly.style.left = Math.round(m.x) + 'px';
    fly.style.top = Math.round(m.y) + 'px';
    fly.style.transform = 'translateY(' + (-lift).toFixed(2) + 'px) rotate(' + (m.rot || 0).toFixed(2) + 'deg)';
    var shadow = fly.querySelector('.mn-wh-dock__mascot-shadow');
    if (shadow) {
      var s = m.shadowScale != null ? m.shadowScale : 1;
      shadow.style.transform = 'translateY(' + lift.toFixed(2) + 'px) scale(' + s.toFixed(3) + ')';
      shadow.style.opacity = String(m.shadowOpacity != null ? m.shadowOpacity : 1);
    }
  }

  function isCardInView(card) {
    var r = card.getBoundingClientRect();
    return r.top >= 0 && r.bottom <= window.innerHeight;
  }

  /**
   * Purpose:
   * รอ scroll เสร็จ (scrollend หรือ timeout) แล้วค่อยอ่านพิกัดการ์ด — กันกระโดดไปพิกัดเก่า
   */
  function whenScrollSettled(card, fn) {
    if (isCardInView(card)) {
      fn();
      return;
    }
    var done = false;
    var finish = function () {
      if (!done) {
        done = true;
        fn();
      }
    };
    later(finish, 900);
    if ('onscrollend' in window) {
      window.addEventListener('scrollend', finish, { once: true });
    }
  }

  function rectsOverlap(a, b) {
    return a.left < b.right && a.right > b.left && a.top < b.bottom && a.bottom > b.top;
  }

  /**
   * Purpose:
   * จุดยืนที่ใกล้การ์ดเป้าหมายและไม่ถูกการ์ดลอยบัง
   * - จอกว้าง: ยืนข้างซ้ายการ์ด ระดับกลางการ์ด
   * - จอแคบ (ไม่มีที่ข้างการ์ด หรือ dock บัง): ยืนบนขอบบนการ์ดฝั่งขวา
   *
   * Return value:
   * - object { x, y, side } มุมซ้ายบนของร่างบิน + 'left' | 'top'
   */
  function targetAnchor(card, dock) {
    var to = card.getBoundingClientRect();
    var pad = 8;
    var vw = window.innerWidth;
    var vh = window.innerHeight;
    var dr = dock ? dock.getBoundingClientRect() : { left: vw, right: vw, top: vh, bottom: vh };
    var header = document.querySelector('.header');
    var minY = header ? Math.max(pad, header.getBoundingClientRect().bottom + 2) : pad;

    var sx = to.left - FLY_W - 14;
    var sy = Math.max(minY, Math.min(to.top + to.height * 0.5 - FLY_H * 0.55, vh - FLY_H - pad));
    var sideBox = { left: sx, right: sx + FLY_W, top: sy, bottom: sy + FLY_H };
    if (sx >= pad && !rectsOverlap(sideBox, dr)) {
      return { x: sx, y: sy, side: 'left' };
    }

    var tx = Math.min(to.right - FLY_W - 16, dr.left - FLY_W - 16, vw - FLY_W - pad);
    tx = Math.max(pad, to.left + 8, tx);
    var ty = Math.max(minY, to.top - FLY_H + 6);
    var topBox = { left: tx, right: tx + FLY_W, top: ty, bottom: ty + FLY_H };
    if (rectsOverlap(topBox, dr)) {
      ty = Math.max(minY, dr.top - FLY_H - 4);
    }
    return { x: tx, y: ty, side: 'top' };
  }

  // ────────────────────────────────────────────────────────────────────────────────
  // Rail controller (idle ↔ walk)
  // ────────────────────────────────────────────────────────────────────────────────

  /**
   * Purpose:
   * หยุดเดินทันทีโดยค้างตำแหน่งปัจจุบัน (อ่านค่าที่ transition กำลังเลื่อนอยู่) — ไม่กระตุกไปปลายทาง
   */
  function railStop(mascot) {
    railGen += 1;
    if (railTimer !== null) {
      window.clearTimeout(railTimer);
      railTimer = null;
    }
    if (!mascot) {
      return;
    }
    var cur = window.getComputedStyle(mascot).left;
    mascot.style.left = cur;
    mascot.classList.remove('is-walking');
  }

  /**
   * Purpose:
   * เริ่มวงจรบนราง: พัก 1.6–3.4 วินาที แล้วเดินไปอีกฝั่งด้วยความเร็วคงที่
   */
  function railStart(mascot) {
    if (!mascot) {
      return;
    }
    railStop(mascot);
    if (life.mode === 'mini') {
      mascot.style.left = MINI_LEFT;
      return;
    }
    if (prefersReducedMotion()) {
      mascot.style.left = '';
      return;
    }
    var gen = railGen;
    var rail = mascot.parentNode;
    var goRight = true;

    var bounds = function () {
      var w = rail.clientWidth;
      var mw = mascot.offsetWidth || 46;
      return { min: Math.round(w * 0.04), max: Math.max(0, Math.round(w - mw - w * 0.04)) };
    };

    var idle = function () {
      if (gen !== railGen) {
        return;
      }
      mascot.classList.remove('is-walking');
      railTimer = window.setTimeout(walk, 1600 + Math.random() * 1800);
    };

    var walk = function () {
      if (gen !== railGen) {
        return;
      }
      if (document.hidden || life.gesture) {
        railTimer = window.setTimeout(walk, life.gesture ? 900 : 2000);
        return;
      }
      var b = bounds();
      var cur = mascot.offsetLeft;
      var target = goRight ? b.max : b.min;
      goRight = !goRight;
      var dist = Math.abs(target - cur);
      if (dist < 10) {
        idle();
        return;
      }
      var ms = Math.round((dist / WALK_PX_PER_S) * 1000);
      mascot.style.setProperty('--mn-walk-ms', ms + 'ms');
      mascot.classList.add('is-walking');
      void mascot.offsetWidth;
      mascot.style.left = target + 'px';
      railTimer = window.setTimeout(idle, ms + 60);
    };

    mascot.style.left = mascot.offsetLeft + 'px';
    idle();
  }

  // ────────────────────────────────────────────────────────────────────────────────
  // Journey state machine
  // ────────────────────────────────────────────────────────────────────────────────

  function createFly(barMascot) {
    var fly = barMascot.cloneNode(true);
    fly.className = 'mn-wh-dock__mascot-fly';
    fly.removeAttribute('style');
    fly.setAttribute('aria-hidden', 'true');
    return fly;
  }

  /**
   * Purpose:
   * จบ journey — ลบร่างบิน คืนมาสคอตบนราง และปลด busy (เรียกได้ครั้งเดียวต่อรอบ)
   */
  function finishJourney(dock, barMascot, fly, card) {
    clearJourney();
    if (card) {
      card.classList.remove('is-mascot-cover');
    }
    if (fly && fly.parentNode) {
      fly.parentNode.removeChild(fly);
    }
    barMascot.classList.remove('is-away');
    dock.classList.remove('mn-wh-dock--mascot-away');
    busy = false;
    railStart(barMascot);
  }

  /**
   * Purpose:
   * กดรายการในการ์ดลอย → มาสคอตกระโดดไปข้างการ์ดเป้าหมาย ดีใจ แล้วกลับราง
   * (scroll และไฮไลต์การ์ดทำใน page script — ไฟล์นี้ทำเฉพาะภาพเคลื่อนไหว)
   *
   * Parameters สำคัญ:
   * - dock: #mn_wh_urgent_dock
   * - card: องค์ประกอบ `#wh-card-{trp_id}` ในรายการหลัก
   *
   * Return value:
   * - boolean: true ถ้าเริ่ม journey (false = busy / reduced motion / ไม่มีมาสคอต)
   */
  function gotoItem(dock, card) {
    if (busy || !dock || !card || prefersReducedMotion()) {
      return false;
    }
    var barMascot = dock.querySelector('.mn-wh-dock__mascot');
    if (!barMascot) {
      return false;
    }
    busy = true;
    cancelGesture();
    railStop(barMascot);

    var r = barMascot.getBoundingClientRect();
    var start = { x: r.left + r.width / 2 - FLY_W / 2, y: r.bottom - FLY_H };
    var fly = createFly(barMascot);
    document.body.appendChild(fly);
    barMascot.classList.add('is-away');
    dock.classList.add('mn-wh-dock--mascot-away');

    // ยืนรอระหว่างหน้า scroll แล้วค่อยย่อตัวสั้น ๆ ก่อนกระโดด
    setPose(fly, '');
    setMotion(fly, { x: start.x, y: start.y });

    whenScrollSettled(card, function () {
      setPose(fly, 'anticipate');
      later(function () {
        setPose(fly, 'jump');
        setMotion(fly, { x: start.x, y: start.y, lift: 3, shadowScale: 0.9 });
        later(function () {
          travel(dock, barMascot, fly, card, start);
        }, 110);
      }, 160);
    });
    return true;
  }

  /**
   * Purpose:
   * มาสคอตกำลังเดินทางอยู่หรือไม่ — page script ใช้กันคลิกซ้ำไม่ให้ scroll ไปการ์ดอื่นระหว่างทาง
   *
   * Return value:
   * - boolean
   */
  function isBusy() {
    return busy;
  }

  /**
   * Purpose:
   * ช่วงลอยตัว — เส้นโค้งพาราโบลาจากรางไปจุดเป้าหมาย คำนวณพิกัดใหม่หลัง scroll แล้ว
   */
  function travel(dock, barMascot, fly, card, start) {
    var end = targetAnchor(card, dock);
    var dx = end.x - start.x;
    var dy = end.y - start.y;
    var dist = Math.sqrt(dx * dx + dy * dy);
    var arcH = Math.max(40, Math.min(130, dist * 0.28));
    var ms = Math.round(Math.max(420, Math.min(650, 360 + dist * 0.4)));
    var dir = dx < 0 ? -1 : 1;

    setPose(fly, 'travel');
    card.classList.add('is-mascot-cover');
    var dr = dock.getBoundingClientRect();
    var behind = false;
    tween(ms, function (u) {
      var e = easeInOutSine(u);
      var arc = 4 * u * (1 - u);
      var x = start.x + dx * e;
      var y = start.y + dy * e - arcH * arc;
      setMotion(fly, {
        x: x,
        y: y,
        rot: dir * 7 * Math.sin(Math.PI * u),
        shadowOpacity: 0,
      });
      // ลงไปอยู่หลังการ์ดได้เมื่อพ้นการ์ดลอยแล้วเท่านั้น (ไม่งั้นครึ่งตัวจะจมหลัง dock ตอนออกตัว)
      if (!behind && !rectsOverlap({ left: x, right: x + FLY_W, top: y, bottom: y + FLY_H }, dr)) {
        behind = true;
        fly.style.zIndex = '88';
      }
    }, function () {
      fly.style.zIndex = '';
      land(dock, barMascot, fly, card, end);
    });
  }

  /**
   * Purpose:
   * ลงพื้น (squash + เงากลับมา) → ชี้การ์ด → ดีใจ 2 ครั้ง → จางกลับราง
   */
  function land(dock, barMascot, fly, card, end) {
    card.classList.remove('is-mascot-cover');
    setPose(fly, 'land');
    setMotion(fly, { x: end.x, y: end.y, shadowScale: 1.12 });

    later(function () {
      var c = card.getBoundingClientRect();
      var aimX = end.side === 'top' ? c.left + c.width * 0.4 : c.left + 24;
      var aim = (Math.atan2(
        c.top + c.height * 0.5 - (end.y + FLY_H * 0.55),
        aimX - (end.x + FLY_W * 0.66)
      ) * 180) / Math.PI;
      var armDeg = end.side === 'top' ? 20 : Math.max(12, Math.min(50, aim + 35));
      fly.style.setProperty('--mn-point-arm', armDeg.toFixed(1) + 'deg');
      setPose(fly, 'point');
      setMotion(fly, { x: end.x, y: end.y });
    }, 200);

    later(function () {
      setPose(fly, 'celebrate');
      hop(fly, end, 12, 330, function () {
        hop(fly, end, 8, 300, function () {
          later(function () {
            returnToRail(dock, barMascot, fly, card, end);
          }, 120);
        });
      });
    }, 850);
  }

  function hop(fly, end, height, ms, done) {
    tween(ms, function (u) {
      var lift = height * 4 * u * (1 - u);
      setMotion(fly, {
        x: end.x,
        y: end.y,
        lift: lift,
        shadowScale: 1 - (lift / height) * 0.3,
        shadowOpacity: 1 - (lift / height) * 0.4,
      });
    }, done);
  }

  function returnToRail(dock, barMascot, fly, card, end) {
    setPose(fly, '');
    tween(300, function (u) {
      fly.style.opacity = String(1 - u);
      setMotion(fly, { x: end.x, y: end.y + 4 * u, shadowOpacity: 1 - u });
    }, function () {
      finishJourney(dock, barMascot, fly, card);
    });
  }

  // ────────────────────────────────────────────────────────────────────────────────
  // Personality (กะพริบตา + ท่าพิเศษตอนว่าง + hover)
  // ────────────────────────────────────────────────────────────────────────────────

  function randBetween(min, max) {
    return min + Math.random() * (max - min);
  }

  function sheetOpen() {
    return !!document.querySelector('.mn-wh-sheet-open');
  }

  /**
   * Purpose:
   * เงื่อนไขเริ่มท่าพิเศษเอง — ต้องว่างจริง: ไม่เดินทาง ไม่ morph ไม่ hover ไม่เดิน และผู้ใช้ไม่ได้กำลังทำงาน
   */
  function canGesture() {
    var m = life.mascot;
    return !!m && !busy && !life.gesture && !life.hover && !document.hidden && !prefersReducedMotion() &&
      Date.now() >= life.quietUntil &&
      !m.classList.contains('is-walking') &&
      !(life.dock && life.dock.classList.contains('is-morphing')) &&
      !sheetOpen();
  }

  /**
   * Purpose:
   * ยกเลิกท่าพิเศษที่เล่นอยู่ทันที (journey / morph / เปลี่ยนแท็บ)
   */
  function cancelGesture() {
    if (life.gestureTimer !== null) {
      window.clearTimeout(life.gestureTimer);
      life.gestureTimer = null;
    }
    if (life.mascot && life.gesture) {
      life.mascot.classList.remove('is-gesture-' + life.gesture);
      life.lastGestureEnd = Date.now();
    }
    life.gesture = '';
  }

  /**
   * Purpose:
   * เล่นท่าพิเศษ 1 ครั้ง (ทีละท่าเสมอ) — force ใช้กับ hover ซึ่งมีลำดับสูงกว่าเงื่อนไข "ว่าง"
   *
   * Return value:
   * - boolean: true ถ้าเริ่มเล่น
   */
  function playGesture(name, force) {
    var g = GESTURES[name];
    var m = life.mascot;
    if (!g || !m) {
      return false;
    }
    if (force) {
      if (busy || prefersReducedMotion() || m.classList.contains('is-walking')) {
        return false;
      }
      cancelGesture();
    } else if (!canGesture()) {
      return false;
    }
    life.gesture = name;
    m.classList.add('is-gesture-' + name);
    life.gestureTimer = window.setTimeout(function () {
      life.gestureTimer = null;
      m.classList.remove('is-gesture-' + name);
      life.gesture = '';
      life.lastGestureEnd = Date.now();
    }, g.ms + 40);
    return true;
  }

  /**
   * Purpose:
   * ตัวตั้งเวลาท่าพิเศษตัวเดียว — แต่ละท่ามีรอบสุ่มของตัวเอง เว้นห่างจากท่าก่อนหน้าอย่างน้อย GESTURE_GAP_MS
   * ให้มีช่วงยืนนิ่งจริง ไม่ใช่ขยับตลอดเวลา
   */
  function scheduleGestures() {
    if (life.schedTimer !== null) {
      window.clearTimeout(life.schedTimer);
    }
    var now = Date.now();
    var name = '';
    for (var k in GESTURES) {
      if (Object.prototype.hasOwnProperty.call(GESTURES, k)) {
        if (life.nextAt[k] == null) {
          life.nextAt[k] = now + randBetween(GESTURES[k].min, GESTURES[k].max);
        }
        if (!name || life.nextAt[k] < life.nextAt[name]) {
          name = k;
        }
      }
    }
    life.schedTimer = window.setTimeout(function () {
      life.schedTimer = null;
      var t = Date.now();
      var g = GESTURES[name];
      if (t - life.lastGestureEnd < GESTURE_GAP_MS || life.gesture) {
        life.nextAt[name] = Math.max(t, life.lastGestureEnd) + GESTURE_GAP_MS + randBetween(0, 4000);
      } else if (playGesture(name, false)) {
        life.nextAt[name] = t + randBetween(g.min, g.max);
      } else {
        life.nextAt[name] = t + randBetween(4000, 9000);
      }
      scheduleGestures();
    }, Math.max(1000, life.nextAt[name] - now));
  }

  /**
   * Purpose:
   * กะพริบตาแบบสุ่ม 3–7 วินาที (บางครั้งกะพริบสองที) — ไม่ใช้ animation วนเพื่อไม่ให้ดูเป็นจังหวะเครื่องจักร
   */
  function scheduleBlink() {
    life.blinkTimer = window.setTimeout(function () {
      var m = life.mascot;
      if (m && !document.hidden && !prefersReducedMotion()) {
        var blink = function () {
          m.classList.add('is-blink');
          window.setTimeout(function () {
            m.classList.remove('is-blink');
          }, 130);
        };
        blink();
        if (Math.random() < 0.18) {
          window.setTimeout(blink, 300);
        }
      }
      scheduleBlink();
    }, randBetween(3000, 7000));
  }

  /**
   * Purpose:
   * ผู้ใช้กำลังทำงาน → เลื่อนท่าพิเศษออกไป QUIET_MS (ไม่รบกวนสายตา)
   */
  function markUserActive(ev) {
    if (ev && ev.target && life.dock && ev.type !== 'scroll' && life.dock.contains(ev.target)) {
      return;
    }
    life.quietUntil = Date.now() + QUIET_MS;
  }

  /**
   * Purpose:
   * hover บน mini dock — เอียงหัว (CSS is-hover) + โบกมือครั้งเดียวต่อรอบ cooldown, ไม่วนซ้ำขณะค้าง hover
   */
  function setHover(on) {
    if (!life.dock) {
      return;
    }
    var active = !!on && life.mode === 'mini' && !life.dock.classList.contains('is-morphing');
    if (active === life.hover) {
      return;
    }
    life.hover = active;
    life.dock.classList.toggle('is-hover', active);
    if (active && Date.now() - life.lastHoverWave > HOVER_WAVE_COOLDOWN_MS) {
      if (playGesture('wave', true)) {
        life.lastHoverWave = Date.now();
      }
    }
  }

  function bindLife(dock) {
    if (life.dock === dock) {
      return;
    }
    life.dock = dock;
    life.mascot = dock.querySelector('.mn-wh-dock__mascot');
    var mini = dock.querySelector('.mn-wh-dock__mini');
    if (mini) {
      mini.addEventListener('pointerenter', function (ev) {
        if (ev.pointerType === 'mouse') {
          setHover(true);
        }
      });
      mini.addEventListener('pointerleave', function () {
        setHover(false);
      });
    }
    window.addEventListener('scroll', markUserActive, { passive: true });
    document.addEventListener('keydown', markUserActive, true);
    document.addEventListener('pointerdown', markUserActive, true);
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        cancelGesture();
      }
    });
  }

  // ────────────────────────────────────────────────────────────────────────────────
  // public
  // ────────────────────────────────────────────────────────────────────────────────

  /**
   * Purpose:
   * เริ่มวงจร idle/walk บนราง + กะพริบตา + ตัวตั้งเวลาท่าพิเศษ (เรียกครั้งเดียวตอนโหลดหน้า)
   *
   * Parameters สำคัญ:
   * - dock: #mn_wh_urgent_dock
   */
  function init(dock) {
    if (!dock) {
      return;
    }
    bindLife(dock);
    life.mode = dock.classList.contains('is-mini-layout') ? 'mini' : 'rail';
    railStart(life.mascot);
    if (life.blinkTimer === null) {
      scheduleBlink();
    }
    if (life.schedTimer === null) {
      scheduleGestures();
    }
  }

  /**
   * Purpose:
   * สลับโหมดตามสถานะการ์ดลอย — page script เรียกตอน morph ย่อ/ขยาย
   * mini: หยุดเดิน เลื่อนมาสคอตไปกลางพื้นที่ mini / rail: เลื่อนกลับหัวการ์ดแล้วเริ่มเดินหลัง morph จบ
   *
   * Parameters สำคัญ:
   * - mode: 'mini' | 'rail'
   * - animate: true = ใช้ transition ของ .is-morphing (ต้องใส่ class is-mini-layout ให้ dock ก่อนเรียก)
   */
  function setMode(dock, mode, animate) {
    if (!dock) {
      return;
    }
    bindLife(dock);
    var m = life.mascot;
    life.mode = mode === 'mini' ? 'mini' : 'rail';
    if (life.modeTimer !== null) {
      window.clearTimeout(life.modeTimer);
      life.modeTimer = null;
    }
    cancelGesture();
    setHover(false);
    if (!m || busy) {
      return;
    }
    railStop(m);
    if (life.mode === 'mini') {
      m.style.left = MINI_LEFT;
      return;
    }
    m.style.left = prefersReducedMotion() ? '' : RAIL_HOME_LEFT;
    if (animate) {
      life.modeTimer = window.setTimeout(function () {
        life.modeTimer = null;
        railStart(m);
      }, MORPH_MS + 40);
    } else {
      railStart(m);
    }
  }

  return {
    init: init,
    setMode: setMode,
    gotoItem: gotoItem,
    isBusy: isBusy,
    prefersReducedMotion: prefersReducedMotion,
    playGesture: playGesture,
  };
})();

window.MnWhDockMascot = MnWhDockMascot;
