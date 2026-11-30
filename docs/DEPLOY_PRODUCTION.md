# ขั้นตอนอัปโหลดขึ้น server ใช้งานจริง (production /maintenance)

เอกสารกลางสำหรับคนและ AI ทุกตัว (Claude, Cursor, Codex ฯลฯ) — ทำตามนี้เท่านั้น ห้ามคัดไฟล์เองด้วยมือ

| สิ่งที่ใช้ | ที่อยู่ | ใครเขียน |
|---|---|---|
| คำสั่ง build / mark / status | `tools/release_prod.php` | — |
| กติกาไฟล์ไหนขึ้น server ได้ | `tools/deploy_rules.php` (ใช้ร่วมกับชุด test-tom) | dev |
| บันทึกเวอร์ชัน (เขียนก่อน build) | `docs/RELEASES.md` | dev / AI |
| สิ่งที่อยู่บน server ตอนนี้ | `docs/deploy/server_state.txt` | คำสั่ง mark เท่านั้น |
| ประวัติอัปโหลด | `docs/deploy/history.txt` | คำสั่ง mark เท่านั้น |
| ชุดไฟล์ที่ได้ | `deploy/prod/<เวอร์ชัน>/` (ไม่อยู่ใน git) | คำสั่ง build |
| เวอร์ชันที่ใช้อยู่บน server | `VERSION.txt` บน server → แสดงในปุ่มโปรไฟล์ + หน้าตั้งค่า | คำสั่ง build |

ชื่อเวอร์ชัน: `ปปปป-ดด-วว-pN` (ค.ศ.) เช่น `2026-11-30-p1` วันเดียวกันอัปหลายรอบ = `-p2`, `-p3`
ชุดทดลอง test-tom ใช้ `-fN` ผ่าน `tools/build_test_tom_full_package.php` คนละสายกัน ไม่ปนกัน

---

## 0. กติกาที่ห้ามพลาด

1. **ห้ามทับ config ของ server**: `config/database.php`, `config/customer_mysql.php`, `config/inventory_mysql.php`, `config/env.local.php`, `config/*.local.php`, `config/*.json` — สคริปต์ไม่ใส่ไฟล์เหล่านี้ในชุดอยู่แล้ว (ยกเว้น `config/settings_pin.local.php` = hash รหัสล็อกหน้าตั้งค่า ใส่ให้ครั้งแรกเท่านั้น ถ้า server ยังไม่มี)
2. **ห้ามตั้ง `session_name` บน server** (ต้องแชร์ session กับ bitlogin) — ตั้งเฉพาะ localhost
3. **ห้ามใส่รหัสผ่าน / token / กุญแจ ลงในไฟล์ที่อยู่ใน git** (repo เป็น public) — สคริปต์ยกเลิก build ถ้าเจอไฟล์ลับในชุด
4. **mark ได้เฉพาะหลังผู้ใช้แจ้งว่าอัปโหลดแล้วจริง** — AI ห้าม mark เองล่วงหน้า
5. **ใช้ฐานจริง `biton_maintenance` เท่านั้น** — เลิกใช้ฐานทดสอบ biton_maintenance_test แล้ว (ตั้งแต่ 2026-11-30) ยกเว้นดึงค่าตั้ง checklist ครั้งแรก (ข้อ 1.3)
6. ก่อน build ให้ commit งานก่อน (MANIFEST เก็บเลข commit — ย้อนดูได้ว่าเวอร์ชันนี้คือโค้ดไหน)

---

## 1. อัปโหลดครั้งแรก (2026-11-30-p1)

server ยังไม่เคยใช้ระบบเวอร์ชัน → เทียบกับสำเนาที่โหลดจาก server (`DB-project/maintenance30_11_2569`)
ผลเทียบ: ไฟล์ใหม่ 115, แก้ไข 79, เหมือนเดิมไม่ต้องอัป 143, ไฟล์บน server ที่ไม่ใช้แล้ว 19

```
php tools/release_prod.php build 2026-11-30-p1 --baseline-dir="DB-project/maintenance30_11_2569"
```

### 1.1 สำรอง (ทำก่อนทุกอย่าง)
- phpMyAdmin → `biton_maintenance` → Export (SQL) เก็บไว้ในเครื่อง
- File Manager → โฟลเดอร์ `maintenance` → Compress เป็น zip → ดาวน์โหลดเก็บไว้ = จุดย้อนกลับ

### 1.2 ปิดช่องโหว่: โฟลเดอร์ `database/` บน server
บน server มี `maintenance/database/` เก็บ `maintenance.mdb`, `maintenance.sql`, `mdb_import_data.sql`, `import_chunks/*.sql` (ข้อมูลลูกค้าทั้งระบบ)
`.htaccess` เดิมไม่ได้ปิดไว้ → **ใครรู้ URL ก็ดาวน์โหลดได้**
- ดาวน์โหลดเก็บไว้ในเครื่อง (ถ้ายังต้องใช้) แล้ว **ลบโฟลเดอร์ `database/` ออกจาก server**
- ลบ `AGENTS.md`, `.gitignore`, `.cursor/` ด้วย (ไม่ใช่ไฟล์ระบบ)
- `.htaccess` ใหม่ในชุดนี้ปิด 403 ให้: `database/ docs/ tools/ deploy/ config/ storage/` และไฟล์ `.sql .mdb .md .log .json .bak .zip`

### 1.3 ฐานข้อมูล: ฐานจริง biton_maintenance + ค่าตั้ง checklist จากระบบทดลอง
ตรวจกับ dump ฐานจริง 2026-11-30 11:38 แล้ว:
- ตารางเดิม 36 ตาราง โครงสร้างตรงกับที่โค้ดใหม่ใช้ทุกคอลัมน์ → **ไม่ต้องแก้โครงตาราง**
- ตารางใหม่ (`cl_*`, `product_warranty`) ยังไม่มีในฐานจริง → ตารางข้อมูลงานระบบสร้างเองตอนเปิดหน้าครั้งแรก
- ใช้ฐานจริงต่อจากนี้ ฐานทดสอบ biton_maintenance_test ใช้แค่เป็นที่มาของค่าตั้ง checklist ครั้งนี้ครั้งเดียว

**ค่าตั้ง checklist (ผู้ใช้เลือก 2026-11-30: ใช้ของที่ทีมทำไว้ในระบบทดลอง)**
1. สร้างไฟล์ (ดึงค่าล่าสุดจาก test-tom ผ่าน checklist_export — ไม่ต้องเข้า phpMyAdmin ฐานทดสอบ):
   ```
   php tools/export_checklist_settings_sql.php
   ```
   ได้ `deploy/prod/checklist_settings_<วันเวลา>.sql` มี 8 ตาราง:
   `cl_product, cl_symptom, cl_group, cl_item, cl_rate_bundle, cl_rate_reason, cl_setting, product_warranty`
   (ค่าตั้งล้วน ไม่มีข้อมูลใบงาน/รูป ไม่มี hash รหัสล็อก) — ทีมแก้ค่าบน test-tom เพิ่มก่อนวันอัป ให้รันใหม่ใกล้วันอัป
2. phpMyAdmin → `biton_maintenance` (ฐานจริง) → Import ไฟล์นั้น
   - ไฟล์ใช้ DROP + CREATE แทนที่ทั้ง 8 ตาราง ตารางอื่นไม่ถูกแตะ
   - ทำครั้งเดียวตอนอัปครั้งแรก **ห้าม import ซ้ำหลังทีมเริ่มแก้ค่าตั้งในระบบจริง** (ค่าที่แก้จะหาย)
- `logistics_carrier` ไม่ย้าย (ฐานจริงมีข้อมูลขนส่งของตัวเอง)
- ไม่ย้ายข้อมูลใบงานทดลอง: `cl_job_*`, `cl_photo*`, `cl_drive_*`, `cl_pdf_edit`, `cl_spare_event`, `cl_firm_reason`, `cl_repair_warranty`, `cl_training_*`
- รหัสล็อกหน้าตั้งค่า: มาจาก `config/settings_pin.local.php` ในชุด (เก็บแค่ hash)

### 1.4 config เพิ่มบน server (ไม่บังคับ)
หลักฐานวันที่ซื้อ / ประวัติประกันจาก setupsystem ต้องอ่านข้ามฐาน ถ้าบัญชี DB ของระบบซ่อมอ่านข้ามฐานไม่ได้ ให้คัด `config/env.local.server.example.php` (มากับชุดอัปโหลด) เป็น `config/env.local.php` แล้วกรอก user / password ของบัญชีอ่านอย่างเดียว (บล็อกที่ยังเป็น CHANGE_ME ระบบข้ามให้) — เนื้อหาเท่ากับ:
```php
<?php
return array(
    'setup_mysql'      => array('host' => 'localhost', 'user' => '...', 'password' => '...', 'name' => 'biton_setup'),
    'stockparts_mysql' => array('host' => 'localhost', 'user' => '...', 'password' => '...', 'name' => 'biton_stockparts'),
    'production_mysql' => array('host' => 'localhost', 'user' => '...', 'password' => '...', 'name' => 'biton_production'),
);
```
- **ห้ามใส่** `database`, `customer_mysql`, `address_mysql`, `inventory_mysql`, `session_name` ในไฟล์นี้ (บัญชีจริงอยู่ใน `config/database.php` ฯลฯ เดิมบน server)
- **ห้ามคัด `env.local.example.php` ทั้งไฟล์มาเป็น env.local.php** — แม่แบบมีบล็อก `database` = root / CHANGE_ME / maintenance จะไปทับบัญชีจริง
  (เคยเกิด 2026-11-30: "Access denied for user 'root'" — ตั้งแต่ p1 โค้ดข้ามบล็อกที่ยังเป็น CHANGE_ME ให้แล้ว แต่ยังห้ามทำ)
- ไม่ใส่ไฟล์นี้เลยก็ได้ ระบบใช้ได้ปกติ แค่หลักฐานวันที่ซื้อจากฐานอื่นอาจไม่ขึ้น
- Google Drive (รูปขึ้น Drive): ไม่ตั้ง = รูปเก็บบน server อย่างเดียว ตั้งตาม `config/google_drive.example.php` ภายหลังได้

### 1.5 อัปโหลด + ตรวจ
ทำตาม `deploy/prod/2026-11-30-p1/DEPLOY.txt` (ข้อ 2–4)
- รหัสเข้าหน้าตั้งค่า: ชุดนี้มี `config/settings_pin.local.php` (เก็บแค่ hash) ใช้รหัสเดียวกับระบบทดลอง เปลี่ยนได้ที่หน้าตั้งค่า

### 1.6 แจ้งว่าอัปแล้ว
```
php tools/release_prod.php mark 2026-11-30-p1 --deleted
```
(`--deleted` = ลบไฟล์ใน DELETE_ON_SERVER.txt แล้ว) จากนั้น commit `docs/deploy/`

---

## 2. อัปโหลดครั้งต่อไป (เฉพาะไฟล์ที่แก้ไข)

```
php tools/release_prod.php status                 # server อยู่เวอร์ชันไหน รออัปกี่ไฟล์
```
1. เขียนหัวข้อ `## <เวอร์ชันใหม่>` ใน `docs/RELEASES.md` (สิ่งที่เปลี่ยน / ฐานข้อมูล / config)
2. commit งาน
3. `php tools/release_prod.php build <เวอร์ชันใหม่>` → ได้เฉพาะไฟล์ใหม่ + แก้ไข เทียบกับ `server_state.txt`
4. ส่งโฟลเดอร์ `deploy/prod/<เวอร์ชัน>/` ให้ผู้ใช้ อัปตาม DEPLOY.txt
5. แก้โค้ดเพิ่มก่อนอัป → `build <เวอร์ชันเดิม> --rebuild` (ได้เฉพาะชุดที่ยังไม่ mark)
6. ผู้ใช้แจ้ง "อัปแล้ว" → `php tools/release_prod.php mark <เวอร์ชัน>` → commit `docs/deploy/` + RELEASES.md (แก้สถานะเป็น "อัปโหลดแล้ว")

ไม่แน่ใจว่า server ตรงกับที่บันทึก (มีคนแก้บน server ตรง ๆ): ให้ผู้ใช้โหลดโฟลเดอร์จาก server มาใหม่ แล้ว build ด้วย `--baseline-dir=<โฟลเดอร์นั้น>`

## 3. ย้อนกลับ
- วาง zip สำรองจากข้อ 1.1 / DEPLOY.txt ข้อ 1 ทับ → กลับเวอร์ชันก่อนหน้า
- ตารางที่ระบบสร้างเองปล่อยไว้ได้ โค้ดเก่าไม่ใช้
- ไม่ต้อง mark — บันทึกใน RELEASES.md ว่า "ย้อนกลับ ปปปป-ดด-วว เพราะ ..."

## 4. ขั้นตอนพัฒนาร่วมกัน (ทุก AI)

```
แก้โค้ด (ตาม .cursor/rules/maintenance-php-sql.mdc)
  → ทดสอบบน localhost
  → (ถ้าต้องให้ทีมลอง) ชุดทดลอง: php tools/build_test_tom_full_package.php <ปปปป-ดด-วว-fN>
  → commit
  → เขียน docs/RELEASES.md
  → php tools/release_prod.php build <ปปปป-ดด-วว-pN>
  → ผู้ใช้อัปโหลด → แจ้ง → mark → commit docs/deploy/
```
- เปลี่ยนโครงตาราง: ใช้ `CREATE TABLE IF NOT EXISTS` / ตรวจคอลัมน์ก่อน `ALTER` ในโค้ด (ระบบสร้างเองตอนใช้งาน) และเขียนใน RELEASES.md บรรทัด "ฐานข้อมูล"
- ต้องทำมือในฐาน / config บน server: เขียนขั้นตอนใน RELEASES.md ของเวอร์ชันนั้นให้ครบ
- เพิ่มโฟลเดอร์/ไฟล์ที่ไม่ควรขึ้น server: แก้ `tools/deploy_rules.php` ที่เดียว
- เครื่องมือเดิม `tools/build_deploy_maintenance_package.php` + `deploy/LAST_UPLOADED.txt` เลิกใช้แล้ว (เป็นชุดเฉพาะเรื่อง inventory 2026-11-12/16)
