# Context Limit Monitoring & Chat Handoff

เอกสารนี้กำหนดขั้นตอนเมื่อแชท Cursor ใกล้เต็ม context และต้องส่งต่องานแชทใหม่ — ใช้ร่วมกับ **`PROJECT_HANDOFF.md`** (รากโปรเจกต์) และ **`AGENTS.md`**

---

## 1. Context Warning

ระหว่างทำงาน ให้สังเกตปริมาณ context ที่ใช้งาน

| เงื่อนไข | การดำเนินการ |
|-----------|----------------|
| Context Usage ถึง **75%** (ถ้าตรวจสอบได้) | แจ้งเตือนผู้ใช้ |
| ถึง **80%** | แนะนำให้เตรียมเปิดแชทใหม่ |
| ใกล้เต็ม | **ห้ามรอ** จน working ต่อไม่ได้ |

**ถ้าไม่เห็นเปอร์เซ็นต์ context (ปกติสำหรับ agent):** ห้ามคาดเดาตัวเลข — แจ้งเมื่อมีสัญญาณจริง เช่น ระบบ summarize บทสนทนา, งานสะสมยาวหลายไฟล์, ผู้ใช้แจ้งว่าแชทหนัก

---

## 2. Ask Before Handoff

เมื่อ context ใกล้ลิมิต ให้ถามผู้ใช้ว่า:

> Context ใกล้ถึงขีดจำกัดแล้ว ต้องการให้เตรียมส่งต่องานและเปิดแชทใหม่ตอนนี้ไหม?

**ห้าม**ดำเนินการ handoff จนกว่าผู้ใช้จะยืนยัน (เช่น 「ยืนยัน handoff」)

---

## 3. Handoff Procedure

เมื่อผู้ใช้ยืนยันแล้ว:

1. ตรวจสอบ source code ล่าสุดและไฟล์ที่เกี่ยวข้อง (`git status`, `git log`, diff ไฟล์หลัก)
2. สรุปงานที่ทำเสร็จแล้ว (แยกสิ่งที่ commit/push แล้ว vs local only)
3. บันทึกการเปลี่ยนแปลงและไฟล์ที่แก้ไข
4. ระบุปัญหาที่ค้างและสิ่งที่ต้องตรวจสอบ — **ไม่อ้างว่าทดสอบแล้ว** ถ้ายังไม่ทดสอบจริง
5. ระบุงานถัดไปและขั้นตอนที่ควรดำเนินการ
6. **อัปเดต `PROJECT_HANDOFF.md`** โดยรักษาข้อมูลสำคัญเดิม (overview, architecture, rules)
7. ตรวจความครบถ้วนกับ repo ปัจจุบัน (commit hash, working tree)
8. เตรียม **New Chat Starter** (ดูหัวข้อ 4) ให้ผู้ใช้ copy ไปแชทใหม่

---

## 4. New Chat Starter (เทมเพลต)

```text
โปรเจกต์: Maintenance (PHP + MySQL) — รากโปรเจกต์ maintenance

ก่อนแก้ไฟล์:
1. อ่าน AGENTS.md
2. อ่าน PROJECT_HANDOFF.md
3. อ่าน .cursor/rules/maintenance-php-sql.mdc
4. อ่าน docs/CHAT_HANDOFF_PROCEDURE.md (ถ้ามีงานยาว / ใกล้ context เต็ม)
5. ตรวจ git status และไฟล์ที่ handoff ระบุ

แนวทาง UI (add_job และหน้า refactor): Professional enterprise, clean flat, โทนน้ำเงิน mn, input กว้างพอดี, segmented กะทัดรัด, หลีกเลี่ยง card ซ้อน, รองรับ mobile, รักษา top nav (title-h.php)

หลักการพัฒนา: ตรวจ code ก่อนแก้; แก้เฉพาะส่วนที่เกี่ยวข้อง; ห้ามเปลี่ยน DB schema / field name / API / workflow โดยไม่ได้รับอนุญาต; ห้ามลบฟังก์ชันที่ยังใช้; คำนึง CSS/JS ที่แชร์หลายหน้า

ยังไม่แก้ไฟล์จนกว่าจะได้รับคำสั่งใหม่ — ทำความเข้าใจสถานะล่าสุดก่อน

งานที่ต้องการในแชทนี้: [เติม]
```

แนะนำชื่อแชท: `Maintenance — add_job ต่อ (หลัง handoff)` หรือตามงานที่เติมในบรรทัดสุดท้าย

---

## 5. User Control

- ต้องได้รับอนุญาตจากผู้ใช้ก่อนเริ่ม handoff ทุกครั้ง
- ห้ามสร้างหรือเปลี่ยนแชทเองโดยไม่ได้รับอนุญาต
- หลังเตรียมเอกสารและ starter prompt เสร็จ แจ้งผู้ใช้ว่า **พร้อมเปิดแชทใหม่**
- ห้ามอ้างว่าทดสอบแล้ว หากยังไม่ได้ทดสอบจริง (เช่น browser E2E)

---

## เอกสารที่เกี่ยวข้อง

| ไฟล์ | บทบาท |
|------|--------|
| `PROJECT_HANDOFF.md` | สถานะงาน, สถาปัตยกรรม add_job, การเปลี่ยนแปลงล่าสุด, known issues, next tasks |
| `AGENTS.md` | มาตรฐาน repo, deploy, สรุปไฟล์หลังแก้ |
| `.cursor/rules/maintenance-php-sql.mdc` | โครงหน้า, CSS mn-*, SQL, modal |
| `docs/DEPLOY_PRODUCTION.md` | ขั้นตอน release production |

---

*อัปเดตล่าสุด: handoff 2026-12-03 — add_job step UI*