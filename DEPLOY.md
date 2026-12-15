# ขั้นตอนนำขึ้นเว็บจริง

> ขึ้นเว็บจริงครั้งแรกเมื่อ 15 ธ.ค. 2026 บน PHP 8.4 และ MariaDB 10.6 คอลัมน์ `password` เป็น 255 อยู่แล้ว

ทำตามลำดับ **ห้ามแปลงรหัสผ่าน (ข้อ 6) ก่อนอัปไฟล์ใหม่ (ข้อ 4)** เพราะโค้ดเก่าอ่านรหัสที่แปลงแล้วไม่ได้ ทุกคนจะล็อกอินไม่ได้

**ห้ามทับ `public_html/db.php` ของเว็บจริง** ไฟล์นั้นเก็บรหัสฐานข้อมูลของเว็บจริง

ในเอกสารนี้ `DOMAIN` คือ `/home/<user>/domains/marthagroupsales.com` และ `<db>` คือชื่อฐานข้อมูลของเว็บจริง
เลือกช่วงที่ไม่มีคนใช้งาน และแจ้งให้หยุดบันทึกยอดขายชั่วคราว

## 1. สำรอง

เก็บไฟล์สำรองไว้นอก `public_html` เสมอ เพราะมีรหัสผ่านพนักงานแบบอ่านออก

- [ ] ไฟล์: DirectAdmin > File Manager บีบอัด `public_html` ทั้งโฟลเดอร์ แล้วดาวน์โหลดมาเก็บ
- [ ] ฐานข้อมูลทั้งหมด: phpMyAdmin > เลือกฐานข้อมูล > Export > SQL
- [ ] ตาราง `users` แยกอีกไฟล์: เลือกตาราง `users` > Export > Custom > เลือก Add DROP TABLE (ใช้ตอนย้อนกลับ)

ถ้ามี SSH ใช้คำสั่งแทนได้ (ระบบจะถามรหัส อย่าพิมพ์รหัสลงในคำสั่ง):

```
cd DOMAIN
tar czf ~/backup-public_html.tgz public_html
mysqldump -u <dbuser> -p --single-transaction --triggers <db> > ~/backup-all.sql
mysqldump -u <dbuser> -p --single-transaction <db> users > ~/backup-users.sql
```

- [ ] เปิดไฟล์สำรองดูว่าไม่ว่างและมี `INSERT INTO` ก่อนทำต่อ

## 2. ตรวจเซิร์ฟเวอร์

- [ ] PHP ของเว็บ (DirectAdmin > Select PHP Version): ระบบหลักต้อง 8.1 ขึ้นไป แต่ **นำเข้า Excel ต้อง 8.2 ขึ้นไป** ตามที่ไลบรารีใน `vendor` กำหนด แนะนำ 8.3 ซึ่งเป็นรุ่นที่ทดสอบ
- [ ] PHP extensions: `mysqli`, `mbstring`, `zip`, `gd`, `xml`, `fileinfo`
- [ ] มีโฟลเดอร์ `public_html/vendor` อยู่แล้ว (ชุดนี้ไม่ได้แก้ ไม่ต้องอัป)
- [ ] ฐานข้อมูล ใน phpMyAdmin รันคำสั่งนี้ เว็บจริงควรเป็น MariaDB 10.6 (ชุดนี้ทดสอบบน MySQL 8.0 ยังไม่ได้ทดสอบบน MariaDB):

```sql
SELECT VERSION();
```

## 3. ขยายคอลัมน์ password เป็น 255

ทำก่อนอัปไฟล์ โค้ดเก่ายังใช้ได้ตามปกติ ดูค่าปัจจุบันก่อน:

```sql
SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'password';
```

ถ้าได้น้อยกว่า 255 ให้รัน แล้วตรวจซ้ำว่าได้ 255 (ถ้าเป็น 255 อยู่แล้วข้ามได้):

```sql
ALTER TABLE users MODIFY password VARCHAR(255) NOT NULL;
```

## 4. อัปไฟล์

อัปจาก `public_html` ในเครื่องไป `DOMAIN/public_html` **เฉพาะรายการนี้** ตามลำดับ เพื่อไม่ให้หน้าใหม่เรียกไฟล์ที่ยังไม่มา

1. โฟลเดอร์และไฟล์ที่ใช้ร่วมกัน
   - `partials/` ทั้งโฟลเดอร์: `auth.php`, `head.php`, `nav.php`, `sales.php`, `year_chart.php`
   - `css/theme.css`
   - `js/charts.js`, `js/theme.js`
2. หน้าเว็บ
   - `index.php`, `dashboard.php`, `sales_products.php`, `retrospect.php`
   - `manage_users.php`, `manage_sales.php`, `sales_details.php`, `import_excel.php`
   - `employee_dashboard.php`, `view_sales.php`, `sales_details_by_year.php`
   - `employee_products_sales.php`, `sales_all_years.php`, `sales_by_month.php`, `sales_by_month_ss.php`
3. `tools/hash_passwords.php` และ `tools/set_admin_password.php` ไปที่ `DOMAIN/tools/` (ข้าง `public_html` ไม่ใช่ข้างใน)

ห้ามอัป: `db.php`, `design-handoff/`, `tests/`, `.git/` และไฟล์ `.sql` ทุกไฟล์

## 5. ลบไฟล์เก่าบนเว็บจริง

การอัปทับไม่ได้ลบไฟล์พวกนี้ ต้องลบเอง บางไฟล์แก้ข้อมูลได้โดยไม่ต้องล็อกอิน

- [ ] `public_html/topnavbar.php`
- [ ] `public_html/add_user.php`
- [ ] `public_html/edit_user.php`
- [ ] `public_html/delete_user.php`
- [ ] `public_html/delete_sale.php`
- [ ] `public_html/update_sale.php`
- [ ] `public_html/add_year.php`
- [ ] เปิดทั้ง 6 URL แล้วต้องได้ 404

## 6. แปลงรหัสผ่าน

ลองล็อกอินด้วยบัญชี admin ให้ผ่านก่อน แล้วค่อยรัน ทุกคนยังใช้รหัสเดิม

```
cd DOMAIN
php tools/hash_passwords.php          # ดูจำนวนก่อน ยังไม่แก้อะไร
php tools/hash_passwords.php --run    # แปลงจริง ถ้าตรวจไม่ผ่านแม้แต่คนเดียวจะยกเลิกทั้งหมด
php tools/hash_passwords.php          # ต้องขึ้นว่า ยังไม่ได้แปลง 0 คน
```

ไม่มี SSH: DirectAdmin > Cron Jobs ตั้งให้รันคำสั่งนี้หนึ่งครั้ง ดูผลในอีเมลของ cron แล้ว **ลบ cron ทิ้ง** (พาธของ `php` แต่ละโฮสต์ไม่เหมือนกัน ถามผู้ให้บริการได้):

```
/usr/local/bin/php DOMAIN/tools/hash_passwords.php --run
```

ถ้ารันสคริปต์ไม่ได้ ระบบยังใช้งานได้ โดยจะแปลงรหัสของแต่ละคนเองตอนล็อกอินครั้งถัดไป แต่คนที่ยังไม่ล็อกอินจะยังเก็บเป็นรหัสแบบอ่านออก

## 7. ตรวจหลังขึ้น

- [ ] เปิด `dashboard.php` โดยไม่ล็อกอิน ต้องกลับไป `index.php`
- [ ] ล็อกอิน admin และพนักงานขายอย่างน้อยอย่างละ 1 คน พนักงานขายเปิด `manage_users.php` ต้องไม่ได้
- [ ] ยอดรวมปีเดียวกันในหน้าภาพรวม สินค้า และเปรียบเทียบปีตรงกัน และตรงกับ:

```sql
SELECT year, SUM(amount) FROM sales GROUP BY year;
```

- [ ] เพิ่มพนักงานทดสอบ เพิ่ม/แก้/ลบยอดขาย และนำเข้า Excel ให้คนนั้น แล้วลบยอดขายก่อนลบพนักงาน (ลบพนักงานไม่ได้ลบยอดขายให้)
- [ ] เปิดบนมือถือจริง

### เปลี่ยนรหัสผ่านทุกคน

รหัสเดิมเคยเก็บแบบอ่านออกและอยู่ในไฟล์สำรอง จึงต้องเปลี่ยนทั้ง admin และพนักงานทุกคน ทำหลังข้อ 6 และหลังแน่ใจว่าไม่ต้องย้อนกลับ

**admin มี SSH:** พิมพ์รหัสใหม่เมื่อถูกถาม อย่าใส่รหัสในคำสั่ง

```
cd DOMAIN
php tools/set_admin_password.php
```

**admin ไม่มี SSH:** สร้าง hash ในเครื่อง แล้วนำเฉพาะ hash ไปใส่บนเว็บจริง อย่าใช้ Cron Jobs เพราะพิมพ์รหัสตอนรันไม่ได้ และการใส่รหัสในคำสั่งทำให้รหัสค้างอยู่ในระบบ

1. ในเครื่องนี้ เปิด Laragon > Terminal แล้วรันที่โฟลเดอร์โปรเจกต์ (รหัส admin ในเครื่องจะเปลี่ยนตามด้วย):
   `php tools/set_admin_password.php`
2. phpMyAdmin **ในเครื่อง**: คัดลอก hash ทั้งหมด ต้องได้ 60 ตัว ขึ้นต้นด้วย `$2y$`

   ```sql
   SELECT username, password, LENGTH(password) FROM users WHERE role = 'admin';
   ```

3. phpMyAdmin **เว็บจริง**: ดูชื่อบัญชี admin ก่อน แล้วแทนที่ `<ชื่อ admin>` และ `<hash>` ห้ามใส่รหัสที่อ่านออก และห้ามเลือกฟังก์ชัน `PASSWORD` หรือ `MD5`

   ```sql
   SELECT id, username FROM users WHERE role = 'admin';
   UPDATE users SET password = '<hash>' WHERE username = '<ชื่อ admin>' AND role = 'admin';
   ```

   ต้องขึ้นว่าแก้ไข 1 แถว

**พนักงานขาย (มีหรือไม่มี SSH ก็ทำแบบเดียวกัน):** ล็อกอิน admin > พนักงานและยอดขาย > แก้ไข > ใส่รหัสผ่านใหม่ > บันทึกการแก้ไข ทำทีละคน ใช้รหัสไม่ซ้ำกัน และส่งให้เจ้าตัวโดยตรง

- [ ] ล็อกอิน admin ด้วยรหัสใหม่ได้ และรหัสเก่าใช้ไม่ได้ (เปิดหน้าต่างใหม่แบบไม่ระบุตัวตนเพื่อลอง ก่อนออกจากระบบในหน้าต่างเดิม)
- [ ] เปลี่ยนครบทุกคนในหน้าพนักงาน
- [ ] การเปลี่ยนรหัสไม่ได้ทำให้คนที่ล็อกอินค้างอยู่หลุด แจ้งทุกคนให้ออกจากระบบแล้วเข้าใหม่
- [ ] ลบโฟลเดอร์ `DOMAIN/tools`

### ปิดงาน

- [ ] แจ้งพนักงานว่ารหัสผ่านต้องพิมพ์ตัวเล็กตัวใหญ่ให้ตรง เดิมระบบไม่สนใจ ถ้าเข้าไม่ได้ให้ admin ตั้งรหัสใหม่ในหน้าพนักงาน
- [ ] ใช้งานเรียบร้อยแล้ว ลบไฟล์สำรองที่มีรหัสแบบอ่านออก หรือเก็บในที่ที่เข้ารหัส

## ย้อนกลับ

ต้องย้อน **ทั้งไฟล์และตาราง `users`** ถ้ามีใครล็อกอินหลังอัปไฟล์แล้ว รหัสของคนนั้นถูกแปลงไปแล้วแม้จะยังไม่ได้รันข้อ 6 โค้ดเก่าจะอ่านไม่ได้

1. Export ตาราง `users` ปัจจุบันเก็บไว้ก่อน พนักงานที่เพิ่มหรือแก้หลังขึ้นระบบจะหายไปในข้อ 3 ต้องเพิ่มใหม่เอง และรหัสที่เปลี่ยนในข้อ 7 จะกลับเป็นรหัสเดิม
2. แตกไฟล์สำรอง `public_html` จากข้อ 1 ทับของเดิม (`db.php` ในไฟล์สำรองเป็นของเว็บจริงอยู่แล้ว)
3. Import ไฟล์สำรองเฉพาะตาราง `users` ใน phpMyAdmin หรือ `mysql -u <dbuser> -p <db> < ~/backup-users.sql`
4. ลองล็อกอิน admin และพนักงานขาย

**อย่า import ไฟล์สำรองทั้งฐานข้อมูล** เว้นแต่ตาราง `sales` เสียหาย เพราะยอดขายที่บันทึกหลังสำรองจะหายหมด
คอลัมน์ `password` ไม่ต้องย่อกลับ ไฟล์ใหม่ที่เหลืออยู่ (`partials/`, `js/theme.js` ฯลฯ) ไม่กระทบโค้ดเก่า
การย้อนกลับทำให้ไฟล์ที่ลบในข้อ 5 และช่องโหว่เดิมกลับมา ใช้ชั่วคราวเท่านั้น
