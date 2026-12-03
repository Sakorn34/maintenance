# AGENTS — โปรเจกต์ maintenance

## มาตรฐานหลัก (บังคับ)

งานที่แก้หรือเพิ่มใน **รากโปรเจกต์นี้** (สคริปต์ PHP, HTML, CSS, JS ที่ไม่อยู่ใน `old_system/`) ให้ยึดตามไฟล์กฎ:

**`.cursor/rules/maintenance-php-sql.mdc`**

ครอบคลุมลำดับ `require_auth` / bootstrap DB, SQL (prepared, JOIN, ลด `SELECT *`), การ escape ข้อความ, ลำดับ CSS ธีม **mn-***, โครง `body` / `header` / `mn-workspace`, URL ภายในโดยไม่ใส่นามสกุล `.php` และตาราง mapping หน้า ↔ CSS

## ขอบเขต

- **`old_system/`** — เก็บเป็นต้นฉบับ/อ้างอิงเวลา refactor ไม่ต้องดึงให้ย้อนไปใช้ `connect.php` + `css.css` ในรากโปรเจกต์
- **สคริปต์ราก delegate** — บาง URL (เช่น `check_history_repair`, `add_rate`, `status_onsite`) มีไฟล์ `.php` ที่รากเป็น bridge เข้า `old_system/` เพื่อให้ลิงก์แบบไม่มีนามสกุลใช้ได้จนกว่าจะย้าย logic มาราก (อธิบายในกฎข้อ 7 ของหมวดโครงสร้างหน้า)
- **ไลบรารีบุคคลที่สาม** (เช่น `TCPDF-main`) — ไม่บังคับให้เปลี่ยนให้เข้าธีม mn

## Git — commit แล้ว push GitHub (บังคับ)

รายละเอียดเต็ม: **`.cursor/rules/git-commit-push.mdc`**

- เมื่อ **commit สำเร็จ** ให้ **push ขึ้น GitHub ต่อทันที** (`git push` หรือครั้งแรก `git push -u origin HEAD`) ยกเว้นผู้ใช้สั่งไม่ push
- Push = อัปโค้ดบน GitHub เท่านั้น — **ไม่ใช่** deploy ขึ้น server production (ดูหัวข้อ Deploy ด้านล่าง)

## สำหรับ Cursor / AI

เมื่อสร้างหน้าใหม่หรือ refactor จาก `old_system/` ให้อ่านและทำตาม `maintenance-php-sql.mdc` ก่อน แล้วอัปเดตตาราง mapping ในกฎเมื่อมีหน้า/CSS ใหม่

## สรุปหลังแก้ไข (บังคับ)

เมื่อแก้หรือเพิ่มไฟล์ในรอบงานใด ๆ **ต้องแจ้งผู้ใช้ท้ายคำตอบเสมอ** ด้วยหัวข้อชัดเจน เช่น **ไฟล์ที่แก้ไข** แล้วรายการ path แบบ relative จากรากโปรเจกต์ (หนึ่งบรรทัดต่อไฟล์)

- รวมไฟล์ **สร้างใหม่** และ **แก้ไข**; ไม่ต้องรายการไฟล์ที่เปิดอ่านอย่างเดียว
- ถ้าไม่มีการเปลี่ยนไฟล์ (ตอบคำถามอย่างเดียว) ให้ระบุสั้น ๆ ว่าไม่ได้แก้ไฟล์
- อธิบายสั้นในตารางหรือ bullet ได้ถ้าช่วยให้เข้าใจ แต่ **ต้องมีรายชื่อ path ครบ**

## Deploy ขึ้น server (บังคับ ทุก AI)

ทำตาม **`docs/DEPLOY_PRODUCTION.md`** เท่านั้น ห้ามคัดไฟล์เองหรือเขียนสคริปต์ build ใหม่

- production: `php tools/release_prod.php status | build <ปปปป-ดด-วว-pN> | mark <เวอร์ชัน>`
- ชุดทดลอง test-tom: `php tools/build_test_tom_full_package.php <ปปปป-ดด-วว-fN>`
- กติกาไฟล์ที่ขึ้น server ได้อยู่ที่ `tools/deploy_rules.php` ที่เดียว (ใช้ร่วมกันทั้งสองสาย)
- เขียนหัวข้อเวอร์ชันใน `docs/RELEASES.md` ก่อน build ทุกครั้ง
- `mark` ได้เฉพาะเมื่อผู้ใช้แจ้งว่าอัปโหลดแล้วจริง แล้ว commit `docs/deploy/`
- ห้ามทับ config ของ server (`config/database.php`, `customer_mysql.php`, `inventory_mysql.php`, `env.local.php`) และห้ามตั้ง `session_name` บน server
