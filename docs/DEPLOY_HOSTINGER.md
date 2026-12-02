# ขึ้นระบบบน Hostinger (Business plan)

คู่มือนี้ใช้กับ Hostinger แผน Business (มี SSH, Composer, Git) + MySQL และ PHP 8.5
ระบบทดสอบบนเครื่องด้วย PHP 8.5.13 แล้ว คำสั่งทั้งหมดรันผ่าน SSH ยกเว้นที่บอกว่าทำใน hPanel

ตัวอย่างใช้โดเมน `trustlabthailand.com` และโฟลเดอร์ `~/domains/trustlabthailand.com/` ถ้าโดเมนจริงต่างไปให้เปลี่ยนตาม

---

## 1. ตั้งค่าใน hPanel (ทำครั้งเดียว)

1. **PHP version**: Websites → Advanced → PHP Configuration → เลือก **PHP 8.5**
2. **PHP extensions** (แท็บ PHP extensions): เปิดให้ครบ `pdo_mysql`, `mbstring`, `bcmath`, `gd`, `zip`, `fileinfo`, `intl`, `json`
3. **PHP options** (แท็บ PHP options):

   | ค่า | ตั้งเป็น | เหตุผล |
   |---|---|---|
   | `upload_max_filesize` | `64M` | รูปสินค้าและสลิป |
   | `post_max_size` | `64M` | อัปโหลดรูปได้สูงสุด 30 MB ต่อครั้ง (ส่งเป็น base64 จึงใหญ่ขึ้นราว 1.4 เท่า) |
   | `memory_limit` | `512M` | สร้าง PDF ใบรับรองและ ZIP รูป |
   | `max_execution_time` | `120` | ส่งออกรูปเป็น ZIP |

4. **ฐานข้อมูล**: Databases → MySQL Databases → สร้างฐานข้อมูลและผู้ใช้ จดชื่อฐาน ชื่อผู้ใช้ และรหัสผ่านไว้ใส่ใน `.env`
   (hPanel จะเติมคำนำหน้าให้ เช่น `u123456789_trustlab`)
5. **SSL**: Security → SSL ให้เปิดใช้งานกับโดเมน และเปิด Force HTTPS
6. **SSH**: Advanced → SSH Access → เปิดใช้ แล้วจด host, port และ username

---

## 2. วางโค้ด

ให้โค้ดอยู่**นอก** `public_html` แล้วให้เว็บชี้มาที่โฟลเดอร์ `public/` เท่านั้น ไฟล์อย่าง `.env`, `vendor/`, `storage/` จะได้เปิดจากเว็บไม่ได้

```bash
cd ~/domains/trustlabthailand.com
git clone <url ของ repo> trustlab        # หรืออัปโหลด zip แล้วแตกไฟล์เป็นโฟลเดอร์ trustlab
cd trustlab
php -v                                     # ต้องเป็น 8.5.x (ถ้าไม่ใช่ ให้ตรวจข้อ 1.1 อีกครั้ง)
composer install --no-dev --optimize-autoloader
```

ชี้เว็บมาที่ `public/` ด้วย symlink (เก็บ `public_html` เดิมไว้ก่อน):

```bash
cd ~/domains/trustlabthailand.com
mv public_html public_html.bak
ln -s ~/domains/trustlabthailand.com/trustlab/public public_html
```

> ถ้าใช้ symlink ไม่ได้ ให้แตกโค้ดทั้งโฟลเดอร์ลงใน `public_html` แทน ไฟล์ `.htaccess` ที่ราก
> โปรเจกต์จะส่งทุก request ไปที่ `public/` และบล็อก `.env`, `vendor/`, `storage/`, `apps/`, `config/`
> และโฟลเดอร์ระบบอื่นไว้แล้ว (ทดสอบตามข้อ 6 ว่าเปิด `/.env` แล้วได้ 403)

Bootstrap 5.3.8, ไอคอน และฟอนต์อยู่ใน `public/static/` แล้ว ไม่ต้องใช้ CDN

---

## 3. ไฟล์ `.env`

```bash
cp .env.example .env
chmod 600 .env
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"   # ใช้เป็น SECRET_KEY
nano .env
```

ค่าที่ต้องแก้สำหรับเว็บจริง:

| คีย์ | ค่า |
|---|---|
| `DEBUG` | `false` (ห้ามเปิดบนเว็บจริง จะแสดงรายละเอียด error) |
| `SECRET_KEY` | ค่าที่สุ่มจากคำสั่งด้านบน (อย่างน้อย 32 ตัวอักษร) |
| `ALLOWED_HOSTS` | `trustlabthailand.com,www.trustlabthailand.com` |
| `CSRF_TRUSTED_ORIGINS` | `https://trustlabthailand.com,https://www.trustlabthailand.com` |
| `SITE_URL`, `PUBLIC_SITE_URL` | `https://www.trustlabthailand.com` |
| `SESSION_COOKIE_SECURE` | `true` |
| `SECURE_HSTS_SECONDS` | `31536000` (หลังตรวจว่า HTTPS ใช้ได้ทุกหน้าแล้ว) |
| `DB_HOST` | `localhost` |
| `DB_NAME`, `DB_USER`, `DB_PASSWORD` | จากข้อ 1.4 |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USER`, `MAIL_PASSWORD`, `MAIL_FROM` | อีเมลที่สร้างใน Hostinger (เช่น `smtp.hostinger.com`, พอร์ต `587` หรือ `465`) |
| `LINE_CHANNEL_ID`, `LINE_CHANNEL_SECRET` | LINE Login channel (สำหรับปุ่ม "เข้าสู่ระบบด้วย LINE") |
| `LINE_CALLBACK_URL` | `https://www.trustlabthailand.com/login/line-callback` (ต้องตรงกับที่ตั้งใน LINE Developers) |
| `LINE_CHANNEL_ACCESS_TOKEN`, `LINE_GROUP_ID` | Messaging API (ส่งใบรับรองทาง LINE / แจ้งเตือนกลุ่ม) |
| `PROMPTPAY_RECEIVER_ID`, `PAYMENT_BANK_NAME`, `PAYMENT_ACCOUNT_NAME`, `PAYMENT_ACCOUNT_NUMBER` | ข้อมูลรับโอนที่แสดงให้ลูกค้า |
| `PAYMENT_DRIVER`, `WECHAT_DRIVER` | คงเป็น `null` (ยังเป็นโครง ไม่ได้เชื่อมผู้ให้บริการ) |

ตั้ง LINE Developers ให้ตรงกัน: Callback URL ของ LINE Login = `LINE_CALLBACK_URL`
และ Webhook URL ของ Messaging API = `https://www.trustlabthailand.com/api/notifications/line/webhook`
จากนั้นใส่ LINE User ID ให้พนักงานแต่ละคนที่หน้า Settings → Users (ช่อง "LINE User ID")

---

## 4. ฐานข้อมูลและข้อมูลเดิม

```bash
php manage.php check                        # ตรวจ extension, โฟลเดอร์ที่ต้องเขียนได้, การต่อฐานข้อมูล
php manage.php migrate                      # สร้างตาราง
php manage.php import_legacy <dump.sql> --media=<โฟลเดอร์รูปเดิม>
php manage.php createsuperuser --username=<ชื่อ> --email=<อีเมล>   # ถ้าต้องการบัญชีผู้ดูแลเพิ่ม
```

- `import_legacy` อ่าน dump จาก PostgreSQL ตัวเดิมโดยตรง และจะรายงานจำนวนแถว ยอดเงิน และรูปที่หาไม่เจอ
  ให้เก็บรายงานนี้ไว้เทียบกับระบบเดิม
- พนักงานล็อกอินด้วยรหัสผ่านเดิมได้ (รูปแบบ hash ของ Django ใช้ได้ตรง)
- อัปโหลด dump และรูปไปไว้นอก `public_html` (เช่น `~/imports/`) แล้วลบออกเมื่อย้ายเสร็จ

---

## 5. สิทธิ์โฟลเดอร์

```bash
chmod -R u+rwX,go-rwx storage
ls storage    # cache  logs  media  sessions
```

`storage/media` เก็บรูปทั้งหมด (เว็บเปิดผ่าน `/media/...` โดยตัวแอปตรวจ path ให้) ต้องสำรองโฟลเดอร์นี้พร้อมฐานข้อมูลเสมอ

---

## 6. ตรวจหลังขึ้นระบบ (smoke test)

| ตรวจ | ผลที่ต้องได้ |
|---|---|
| เปิด `https://www.trustlabthailand.com/` | หน้าแรก รูปและฟอนต์ครบ |
| เปิด `https://www.trustlabthailand.com/.env` และ `/vendor/autoload.php` | 403 หรือ 404 (ห้ามเห็นเนื้อหา) |
| `/login` ล็อกอินพนักงาน | เข้า Walk-in ได้ |
| `/verify` ใส่เลขใบรับรองเก่า 5 ใบ | ข้อมูลและรูปตรงกับระบบเดิม |
| เปิด PDF ใบรับรองเก่า 1 ใบ | หน้าตาเหมือนเดิม |
| สร้างงานทดสอบ Walk-in 1 งาน → อนุมัติ → ส่งใบรับรองทางอีเมล | อีเมลถึงจริง แล้วระงับ/ลบงานทดสอบ |
| Reports → ดาวน์โหลด PDF | ได้ไฟล์ PDF |
| `storage/logs/` | ไม่มี error ใหม่ |

---

## 6.1 SEO หลังขึ้นระบบ

| ทำ | วิธี |
|---|---|
| ตรวจว่าบีบอัดไฟล์ทำงาน | `curl -sI -H "Accept-Encoding: gzip, br" https://www.trustlabthailand.com/static/css/tl.css` ต้องเห็น `content-encoding: br` หรือ `gzip` (ถ้าไม่เห็น เปิด compression ใน hPanel → Advanced → Cache Manager / LiteSpeed) |
| ส่ง sitemap | Google Search Console → Sitemaps → `https://www.trustlabthailand.com/sitemap.xml` |
| ตรวจ structured data | https://search.google.com/test/rich-results ใส่หน้าแรก, `/services`, `/faq` |
| วัด Core Web Vitals จริง | https://pagespeed.web.dev ใส่หน้าแรกแบบ Mobile (ข้อมูลจากผู้ใช้จริงจะขึ้นใน Search Console หลังมีคนเข้าราว 28 วัน) |
| เปลี่ยนรูปหน้าแรก | วางรูปใหม่ทับชื่อเดิม แล้วรัน `php tools/seo/optimize_images.php` เพื่อสร้างไฟล์ WebP ใหม่ |
| แก้ราคา เวลาเปิด ที่อยู่ | แก้ให้ตรงกันทุกที่: หน้าเว็บ, `templates/partials/jsonld.html.twig`, `apps/public_site/Support/Faq.php`, `apps/public_site/Support/Seo.php`, `public/llms.txt`, `public/llms-full.txt` |

## 7. อัปเดตโค้ดครั้งถัดไป

```bash
cd ~/domains/trustlabthailand.com/trustlab
git pull
composer install --no-dev --optimize-autoloader
php manage.php migrate
```

## 8. สำรองข้อมูล

- ฐานข้อมูล: hPanel → Databases → phpMyAdmin → Export หรือ `mysqldump` ผ่าน SSH ทุกวัน
- รูป: `storage/media/` (เช่น `tar czf ~/backups/media-$(date +%F).tar.gz storage/media`)
- Hostinger Business มี backup รายสัปดาห์ให้อยู่แล้ว แต่ควรมีสำเนารายวันของตัวเองด้วย

## 9. ถ้าต้องถอยกลับ (rollback)

ดูหัวข้อ 10 ใน `docs/MIGRATION_PLAN.md` สรุปคือชี้ DNS กลับไประบบเดิม และคีย์งานที่เกิดในระบบใหม่ช่วงนั้นกลับเอง
ถ้าเป็นปัญหาของเวอร์ชันโค้ด ให้ `git checkout <commit ก่อนหน้า>` แล้วรัน `composer install` ใหม่
