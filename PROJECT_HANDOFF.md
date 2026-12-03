# Project Handoff Summary — maintenance (เปิดใบซ่อม / add_job)

> **Handoff ยืนยัน:** 2026-12-03 — branch `master`, `origin/master` ล่าสุด **`3bcc772`**  
> **มีการแก้ไขใน working tree ที่ยังไม่ commit** (ดูหัวข้อ 6 และ 7)  
> ขั้นตอนเปลี่ยนแชท: `docs/CHAT_HANDOFF_PROCEDURE.md`

---

## 1. Project Overview

**วัตถุประสงค์:** ระบบบำรุงรักษา (Maintenance) สำหรับ BITON — เปิดใบซ่อม, ติดตาม workflow ซ่อม, logistic, ฯลฯ โปรเจกต์รากอยู่ที่ `D:/AppServ/www/maintenance` (PHP + MySQL ผ่าน `mysqli` / wrapper `odbc_*` ใน `includes/mysql_odbc_compat.php`)

**งานที่เน้นในรอบล่าสุด:** รีแฟคเตอร์หน้า **เปิดใบซ่อม** (`add_job.php`) เป็น **Step Workflow 4 ขั้นตอน** + UI แบบ Flat Form โทนฟ้า mn โดย **ไม่เปลี่ยน** `name`/`id` ของฟอร์มหรือ backend `insert_job`

**Production baseline (ที่ mark แล้ว):** `2026-12-02-p6` — commit `36e36b9` (`docs/deploy/`)

---

## 2. System Architecture

| ชั้น | รายละเอียด |
|-----|------------|
| Backend | PHP รากโปรเจกต์, auth ผ่าน `includes/require_auth.php` |
| DB | `includes/bootstrap_maintenance_legacy.php` / `bootstrap_add_job_page.php` |
| บันทึกใบงาน | `insert_job` (POST) — logic เดิม, เรียกจาก `js/add_job-form.js` → `save_job()` |
| Legacy | `old_system/` อ้างอิงเท่านั้น — หน้าใหม่อยู่ราก |

### หน้า `add_job.php` — ไฟล์/สคริปต์หลัก

| ไฟล์ | บทบาท |
|------|--------|
| `add_job.php` | HTML ฟอร์ม, header card, step panes |
| `js/add_job-form.js` | โหมดงานใหม่/เพิ่มเครื่อง, validation ก่อนส่ง, `save_job()` |
| `js/add_job-assist.js` | ค้นหาบริษัท, SN, media/QR, draft localStorage, sticky header offset |
| `js/add_job-steps.js` | Step 1–4, validate ต่อขั้น, review, `body.mn-ajf-workflow-on` |
| `css/mn-page-addjob-form.css` | ฟอร์ม / seg / grid พื้นฐาน |
| `css/mn-page-addjob-steps.css` | Workflow, flat pane, ribbon header, compact seg |
| `includes/mn_modal_assets.php` | Modal แทน `alert`/`confirm` |

### โครง DOM สำคัญ (`add_job.php`)

- `#aj_bar` — การ์ดรวม: meta ใบงาน + `#mn_aj_stepnav` (class `mn-ajf-stepnav--inbar`)
- `.mn-ajf-workflow` — pane ตาม `data-aj-step-panel="1..4"`
- `#mn_aj_machine_section` — ขั้น 2; ขั้น 3 ใช้ CSS `is-step-spare-only` แสดงเฉพาะ spare ต่อเครื่อง
- `#mn-addjob-spare-block` — pane ขั้น 3 (ที่อยู่ส่งสำรอง + หมายเหตุ)
- Footer: `#mn_aj_step_back`, `#mn_aj_step_next`, บันทึกขั้น 4: `#mn_aj_bar_save`, `#mn_aj_step_save`

### กฎโปรเจกต์ (อ้างอิง)

- `.cursor/rules/maintenance-php-sql.mdc` — โครงหน้า, CSS mn-*, SQL, modal
- `AGENTS.md` — สรุป deploy, รายการไฟล์หลังแก้
- `docs/CHAT_HANDOFF_PROCEDURE.md` — เตือน context / handoff แชท (ต้องยืนยันผู้ใช้ก่อน)

---

## 3. Core Workflow

### Step Workflow (JS: `js/add_job-steps.js`)

| Step | ป้าย | Pane / หมายเหตุ |
|------|------|------------------|
| 1 | ข้อมูลลูกค้า | `#mn-addjob-transac-block` — โหมด **งานใหม่** เท่านั้น |
| 2 | ข้อมูลเครื่องซ่อม | `#mn_aj_machine_section` — รุ่น/S/N/อาการ/media สูงสุด 8 แถว |
| 3 | เครื่องสำรอง | Pane ขั้น 3 + **ซ้ำ** machine pane (spare-only); ที่อยู่ส่งสำรอง |
| 4 | ตรวจสอบ | `#mn_aj_review` (สร้างด้วย JS), ปุ่มบันทึก |

**โหมดเพิ่มเครื่องเข้างานเดิม:** ข้ามขั้น 1 และ 3 → 2 → 4 (`hookModeChange` ใน `add_job-steps.js`)

**Validation ต่อขั้น:** `validateStep1`–`3` ใน `add_job-steps.js` (เรียก logic สอดคล้อง assist เดิม)

**UI-only (ไม่ส่ง backend):** `name="mn_aj_spare_want"` (radio yes/no) — ควบคุมซ่อน spare UI เท่านั้น; ที่อยู่ส่งสำรองยัง validate ตามเดิม

**Progress ซ้ำ:** `#mn_aj_stepprog` ซ่อนบน desktop (CSS ≤640px แสดง) — step nav หลักอยู่ใน `#aj_bar`

### บันทึกจริง

ยังผ่าน `save_job()` / `mnAddJobAssist.validate()` ใน `add_job-form.js` + `insert_job` — **ไม่ได้ refactor backend ในรอบนี้**

---

## 4. UI/UX Guidelines (ที่ใช้บน add_job แล้ว)

**แนวทางโครงการ (ใช้ทุกหน้า refactor):** Professional enterprise — clean, flat, modern; โทนน้ำเงิน mn; ความกว้าง input พอดีข้อมูล; ปุ่มตัวเลือก (segmented) กะทัดรัด ไม่เต็มแถวโดยไม่จำเป็น; หลีกเลี่ยงกรอบ/card ซ้อน; responsive; รักษา top nav (`title-h.php`)

| หัวข้อ | แนวทาง |
|--------|--------|
| สี | `--mn-accent`, `--mn-accent-soft`, `--mn-border`, `--mn-text` จาก `css/mn-theme.css` — **ห้าม magenta** |
| Header | การ์ดเดียว `#aj_bar`: แถบฟ้าอ่อน (ไม่ใช่แถบน้ำเงินเต็ม) + pills meta + step in-bar |
| ฟอร์ม | Flat: `.mn-ajf-pane` ไม่มี card ซ้อน; divider `.mn-ajf-divider`; เครื่องแยกด้วยเส้น + ป้ายหัวฟ้าอ่อน |
| Segmented | `.mn-ajf-seg--compact` — `fit-content`, chip แยก, active = พื้น accent-soft |
| ความกว้างช่อง | Grid workflow: `--reporter`, `--contact`, `--model-sn` ใน `mn-page-addjob-steps.css` |
| Modal | `mnModalAlert` / `mnMaintenanceFlowConfirm` — ห้าม `alert`/`confirm` บนหน้า refactor |
| Preview ตัวอย่าง | `tools/preview_addjob_unified_header_card.html` (แบบ C ribbon) — **ไม่ใช่ production** |

### Mapping มาตรฐาน (กฎ workspace)

- `body`: `mn-addjob-page` + `mn-addjob-form-page`
- `$page`: `add_job` ใน `title-h.php`
- CSS เพิ่ม: `mn-page-addjob-steps.css` (นอกจาก `mn-page-addjob-form.css`)

---

## 5. Development Rules

### ต้องรักษา

- ลำดับ `require_auth` → bootstrap → HTML
- Prepared statements / `maintenance_flow_get_int` สำหรับ input ใหม่
- **ไม่เปลี่ยน** `name`/`id` input ที่ส่ง `insert_job`
- คง `add_job-assist.js`, draft, media, QR, ค้นหาบริษัท/SN, โหมด existing job
- Deploy: `docs/DEPLOY_PRODUCTION.md` + `php tools/release_prod.php` เท่านั้น
- แถบเมนู `title-h.php` — ไม่แก้ในรอบ UI add_job

### ห้าม

- เปลี่ยน DB schema / `insert_job` logic โดยไม่ตั้งใจ
- เปลี่ยน radio `value` / เงื่อนไข legacy
- ใช้สีชมพู / theme นอก mn
- Commit config production / session บน server

### หลังแก้ไฟล์

แจ้งรายการ path ใน `AGENTS.md` (สรุปไฟล์ที่แก้)

---

## 6. Latest Changes

### บน GitHub (`origin/master`)

| Commit | สรุป |
|--------|------|
| `3bcc772` | Flat form UI, หัวฟ้าอ่อน, review แบบ flat |
| `67e8f79` | Step workflow, ribbon card, `add_job-steps.js`, `mn-page-addjob-steps.css`, preview header, `js/add_borrow-page.js` |
| `36e36b9` | Mark deploy `2026-12-02-p6` |

### ใน working tree (ยังไม่ commit — **ไม่อยู่บน remote**)

| ไฟล์ | การเปลี่ยนแปลง |
|------|------------------|
| `add_job.php` | Grid ผู้แจ้ง (`mn-ajf-form-grid--reporter`), compact seg, grid ผู้รับที่อยู่ |
| `css/mn-page-addjob-form.css` | Seg grid เต็มแถวเฉพาะ `:not(.mn-ajf-workflow-on)` |
| `css/mn-page-addjob-steps.css` | Compact seg, max-width ฟิลด์, responsive grid |

### ตรวจแล้วในเครื่อง (ไม่ใช่ E2E UI)

- `php -l add_job.php` ผ่าน (handoff 2026-12-03)

### เอกสาร handoff (ยังไม่ commit)

| ไฟล์ | หมายเหตุ |
|------|----------|
| `PROJECT_HANDOFF.md` | สรุปนี้ — untracked |
| `docs/CHAT_HANDOFF_PROCEDURE.md` | กติกา context / handoff — สร้าง handoff 2026-12-03 |

### ยังไม่ขึ้น git (untracked อื่น)

- `tools/preview_*.html` หลายไฟล์ (รวม `preview_addjob_transac_unified_card.html` ฯลฯ)
- โฟลเดอร์ `ตัวอย่างใบเสนอราคา/` (PDF)

---

## 7. Known Issues / สิ่งที่ต้องตรวจ

| รายการ | สถานะ | หมายเหตุ |
|--------|--------|----------|
| ทดสอบ browser ครบ 4 ขั้น + บันทึกจริง | **ยังไม่ทำอย่างเป็นระบบ** | ควรทดสอบก่อน deploy |
| โหมด existing: 2→4, meta ซ่อน | ตาม `add_job-assist.js` | ตรวจเลือกงาน + บันทึก |
| `mn_aj_spare_want` | UI-only | ไม่ส่ง insert — ตรวจ UX ขั้น 3 ว่าตรงที่ผู้ใช้คาด |
| Local changes ค้าง | **3 ไฟล์** | Commit/push ก่อนทำงานต่อบนเครื่องอื่น |
| Deploy หลัง UI ใหม่ | ยังไม่ mark หลัง p6 สำหรับชุด step workflow | ต้อง `RELEASES.md` + `release_prod.php build` |
| `js/add_borrow-page.js` | อยู่ใน `67e8f79` | คนละฟีเจอร์กับ add_job — ตรวจ regression แยก |

**ไม่มีบั๊กที่ reproduce แล้วบันทึกเป็น issue ใน repo** — มีเพียงข้อจำกัดการทดสอบตามตารางด้านบน

---

## 8. Next Tasks

### ทำทันที (แนะนำ)

1. **Commit + push** ชุด UI ค้าง + เอกสาร handoff:
   - `add_job.php`, `css/mn-page-addjob-form.css`, `css/mn-page-addjob-steps.css`
   - `PROJECT_HANDOFF.md`, `docs/CHAT_HANDOFF_PROCEDURE.md` (ถ้าไม่ต้องการ preview/untracked ใน commit เดียวกัน — แยก commit)
2. **ทดสอบมือ** (browser) checklist:
   - งานใหม่: ขั้น 1→4, ย้อนกลับ, draft คงอยู่
   - เพิ่มเครื่อง: ขั้น 2→4
   - บันทึก → `insert_job` สำเร็จ
   - 8 เครื่อง, media, QR
   - Mobile ≤640px overflow
3. หากขึ้น production: เขียน `docs/RELEASES.md` → `php tools/release_prod.php build <เวอร์ชัน>` → หลังอัปโหลด `mark`

### งาน UI ที่อาจต่อ (ถ้าผู้ใช้สั่ง)

- นำ preview `tools/preview_addjob_transac_unified_card.html` มารวมขั้นลูกค้า+สำรอง (ยังไม่ลง production)
- ปรับ copy ปุ่มโหมด header กลับเป็นข้อความเต็ม ("เปิดงานใหม่" แทน "งานใหม่")
- Tablet breakpoint ระหว่าง 640px–920px

### อ้างอิงไฟล์เมื่อเปิดแชทใหม่

```
add_job.php
js/add_job-steps.js
js/add_job-form.js
js/add_job-assist.js
css/mn-page-addjob-steps.css
css/mn-page-addjob-form.css
PROJECT_HANDOFF.md
docs/CHAT_HANDOFF_PROCEDURE.md
.cursor/rules/maintenance-php-sql.mdc
AGENTS.md
docs/DEPLOY_PRODUCTION.md
```

---

*อัปเดตล่าสุด: handoff ยืนยัน 2026-12-03 — ตรวจ `git status` ก่อนส่งต่อทุกครั้ง*