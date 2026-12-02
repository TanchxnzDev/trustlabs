# แผนย้ายระบบ TRUST LAB → PHP 8 MVC + MySQL + Bootstrap 5

> ร่างครั้งแรก: 1 ธ.ค. 2569 · สถานะ: **เฟส 0–9 เสร็จ, เฟส 10 เตรียมเอกสารแล้ว รอ UAT กับพนักงานและวันย้ายจริง (2 ธ.ค. 2569)** — ตกลง D1–D5 ตามข้อเสนอแล้ว ส่วน D6–D8 ยังรอคำตอบจากลูกค้า
>
> **ความคืบหน้า**
> - เฟส 0: เปิด `gd zip intl` (สำรอง `php.ini` ไว้ที่ `C:\xampp\php\php.ini.bak-20261201`), ติดตั้ง Composer 2.11, ไลบรารีครบ, ฐาน `trustlab` / `trustlab_test` + ผู้ใช้ DB `trustlab`, Bootstrap 5.3.8 + รูปเว็บเดิม + ไอคอน lucide (sprite 82 ไอคอนที่เว็บเดิมใช้) + ฟอนต์ Garuda (ตัวเดียวกับ Docker เดิม)
> - เฟส 1: `core/` ครบ (Router, Middleware, Session, CSRF, Auth+PBKDF2 แบบ Django, ORM/QuerySet, Migrations, Twig, Forms, Messages, `manage.php`), PHPUnit 30 tests ผ่าน
> - เฟส 2: Model ครบ 23 ตัวใน 7 app + migrations, `php manage.php compare_schema <dump.sql>` ยืนยันว่าคอลัมน์ ชนิด NULL และ UNIQUE ตรงกับ PostgreSQL ทุกตาราง, `php manage.php import_legacy <dump.sql> --media=<dir> --replace` นำเข้า dump 1 ธ.ค. ได้ จำนวนแถวและยอดเงินตรง 100% (เทียบทีละ field อีก 655 แถว ไม่มีจุดต่าง), id ใหม่ต่อจาก sequence เดิม รายงานเก็บที่ `storage/logs/import-*.txt` · test รวม 33 ผ่าน
>   - ข้อค้นพบ: ข้อมูลเดิมมีแบรนด์ "Hermes" และ "Hermès" แยกกัน จึงตั้งตารางเป็น `utf8mb4_bin` (เทียบค่าแบบตรงตัวเหมือน PostgreSQL) และให้ ORDER BY ข้อความเรียงตามภาษาด้วย `utf8mb4_unicode_ci`
>   - รหัสผ่านพนักงานเดิมเป็น `pbkdf2_sha256` 1,500,000 รอบ (Django 6.1) ระบบใหม่ใช้ค่าเดียวกัน
>   - ยังขาดรูป 344 ไฟล์ (13–29 พ.ย.) ในชุดสำรอง ต้องได้ชุดใหม่ก่อนย้ายจริง
> - เฟส 3: PDF ใบรับรอง (`apps/certificates/Pdf/CertificatePdf.php`) พอร์ตทีละบรรทัดผ่าน `core/Pdf/Canvas.php` (canvas แบบ ReportLab บน TCPDF) · endpoint `GET /api/certificates/<pk>/pdf` URL เดิม · เทียบกับ PDF จากโค้ด Python เดิมด้วยข้อมูลจริง 10 กรณี ต่างกัน 0.001% ของ pixel (ดู `tools/pdf_parity/README.md`, ภาพเทียบใน `docs/previews/cert-parity-*.png`) · QR ตรงกับ python-qrcode ทุกโมดูล (พอร์ตการเลือก mask และการแบ่ง segment มาด้วย)
>   - ตามข้อ D3: ข้อความไทยบนป้าย REVOKED และตัวอักษรไทยในข้อมูล (เช่นเลขซีเรียล) ใช้ฟอนต์ Garuda แทนสี่เหลี่ยมดำของเดิม
> - เฟส 4: หน้าสาธารณะครบ 9 หน้า (หน้าแรก, about, services, authentication-process, terms, privacy-policy, contact, partner, verify) บน Bootstrap 5 + `tl.css` / `tl-pages.css` · เทียบภาพกับเว็บเดิม (`tools/ui_parity/shoot.mjs`) desktop 1440 และมือถือ 375 ทั้ง EN/TH: ต่างกัน 0.00–0.01% ความสูงหน้าเท่ากันทุก pixel (หน้า verify ที่มีผลตรวจ layout ตรงกัน ต่างเฉพาะรูปที่ Next.js เดิมโหลดจาก localhost ไม่ได้ตอนทดสอบ) · API `public/verify/<pk>`, `public/contacts`, `public/partners` path เดิม · test รวม 44 ผ่าน
>   - เปลี่ยนจากเดิม: ฟอร์มติดต่อ/พาร์ทเนอร์เดิม "แกล้งส่ง" (ตั้งเวลา 1.5 วิ ไม่บันทึกอะไร) ตอนนี้บันทึกลงตาราง contacts / partners จริง · ตัดใบรับรองตัวอย่างปลอม TL2500001/TL2500002 (รูป Unsplash) ออกจากหน้า verify · ภาษาเก็บทั้ง localStorage และ cookie `lang` เพื่อ render ฝั่ง server
>   - เนื้อหาที่ควรให้ลูกค้ายืนยัน (คงไว้เหมือนเดิมก่อน): ที่อยู่/เบอร์/แผนที่ในหน้า contact เป็นข้อมูลตัวอย่างที่ไม่ตรงกับ footer, วิดีโอรีวิวเป็นคลิป YouTube ตัวอย่าง, คะแนน Google/Trustpilot เป็นตัวเลขตายตัว, ข้อความหน้า verify ยังอ้างถึงเลขใบรับรองตัวอย่าง
> - เฟส 5: ระบบจอง + Walk-in + ราคา
>   - เสร็จแล้ว: พอร์ต `commerce.py` (Pricing), workflow จอง/รับของ/รับเงิน/Walk-in/QR/ใบเสร็จ (`BookingFlow`), API path เดิม 15 เส้น, หน้า `/booking` 7 ขั้น และ `/booking/result` · เทียบภาพทุกขั้น (`tools/ui_parity/booking_steps.mjs`) ความสูงตรงทุกขั้น ต่างกัน 0–1% (ส่วนใหญ่คือตำแหน่ง header ที่ติดค้างในภาพ) · test เพิ่ม 27 เคส รวม 71 ผ่าน · ทดลองจองจริงผ่านหน้าเว็บสำเร็จ (ลบข้อมูลทดสอบแล้ว)
>   - API ตอบ `{"data": ...}` เหมือน EnvelopedJSONRenderer เดิม, เวลาใน JSON เป็นเวลาไทยแบบ DRF
>   - test เดิมใน `tests_workflows.py` 5 เคสล้าสมัย (ระบบเดิมเองก็ไม่ผ่าน เช่น แบรนด์ที่ไม่มีราคาใช้ราคา default) จึงเขียนให้ตรงพฤติกรรมจริงของระบบเดิม
>   - แก้จากเดิมเล็กน้อย: ค้นหาสมาชิกเมื่อไม่ได้ล็อกอินแสดงข้อความแทนการเด้งไปหน้า login · ป้ายระดับสมาชิกแสดงชื่อแทนเลข id · เปลี่ยนเป็น PromptPay หลังคำนวณราคาแล้วสร้าง QR ให้ (เดิมค้าง "กำลังสร้าง QR") · พิมพ์โค้ดส่วนลดแล้ว error ไม่ยิง API วนไม่หยุดแบบเดิม
>   - layout หลังบ้าน (sidebar/header/drawer, กันคนไม่ใช่ staff เหมือนเดิม: ไม่ล็อกอิน → /login, ลูกค้า → /member) + หน้า Walk-in ครบทุกส่วน (ฟอร์มขาย, ค้นลูกค้า, ราคาพิเศษ, รับเงิน, QR, แก้ไขรายการ, TrustLab Cam, ประวัติ, พิมพ์ใบรับ) · เทียบภาพ 7 สถานะ × desktop/มือถือ (`tools/ui_parity/walkin_states.mjs`) ต่าง 0.00–0.02% · payload ที่ส่งตอนสร้างงานตรงกับหน้าเดิมทุก key
>   - API `bookings/<id>/payment-review` (ผู้ดูแลอนุมัติ/ปฏิเสธสลิป) และ `public/invoice/preview` (ใบกำกับภาษี A4 2 ชุด + ใบเสร็จ 80mm) — HTML ตรงกับ view เดิมทุกบรรทัด ต่างแค่ฟอนต์ IBM Plex Sans Thai โหลดจากเครื่องแทน Google Fonts และ escape ข้อความ (เดิมใส่ HTML ดิบ)
>   - แบนเนอร์คุกกี้ขึ้นในหลังบ้านด้วยเหมือนเดิม (มาจาก root layout เดิม)
>   - ทดสอบจริงแบบล็อกอิน (บัญชีทดสอบ admin ในฐานข้อมูล dev): ขายจ่ายเงินสดทันที, ขายค้างชำระแล้วรับเงินภายหลัง + QR PromptPay, แก้ไขรายการ, ใบกำกับภาษี/ใบเสร็จ — ผ่านทั้งหมด ข้อมูลทดสอบลบแล้ว · ลิงก์เมนู/ปุ่มที่ไปหน้าอื่น (jobs, operations, /pos-display, /trustlabcam) ยังไม่มีหน้า จะมาตามเฟส 6–9 (/pos-display ไม่มีในระบบเดิมด้วย)
> - เฟส 6 (1 ธ.ค. 2569): งานตรวจ + ใบรับรอง + Lab Cam + Expert
>   - API path เดิม: `jobs` (รายการ/กรองสถานะ), `jobs/<id>` (บันทึกขั้นตอน/ผลตรวจ/ผู้ตรวจ/แท็ก ออกใบรับรองอัตโนมัติ, ล็อกเมื่อมีใบรับรองแล้ว, ส่งอีเมลแจ้งผล, outbox แจ้งเตือน), `jobs/<id>/photos`, `jobs/<id>/photos-export` (ZIP), `certificates` (ออกย้อนหลัง), `certificates/<id>` (ดู/แก้เลขใบเซอร์ + อัปเดตเลขแท็ก), `/photos` (เลือกรูป 3 ภาพ), `/send` (อีเมล หรือ LINE Flex), `/send-logs`, `/revoke`, `/expire` (เฉพาะ admin), `bookings/today`, `bookings/<id>`, `public/qrcode`, `auth/login` (ล็อกอินแบบ session แทน JWT), `users` (อ่านอย่างเดียว ส่วนแก้ไขทำในเฟส 9)
>   - หน้า: `/login` ของจริง (แทนหน้าชั่วคราว), Job List + modal อนุมัติ, Queue, In Progress, Completed, QR Verification, Certificates (รายการ/รายละเอียด/ส่ง/ระงับ/หมดอายุ/พิมพ์/PDF), Expert Portal (`/authenzs/expert/jobs`), TrustLab Cam (`/trustlabcam`, `/trustlabcam/jobs`, `/trustlabcam/jobs/<id>`)
>   - เทียบภาพกับเว็บเดิม (`tools/ui_parity/inspection_pages.mjs`, `lab_pages.mjs`) 46 ภาพ desktop + มือถือ ต่าง 0.00–0.03% ความสูงเท่ากันทุกภาพ · test เพิ่ม 15 เคส (พอร์ตจาก tests_workflows.py 6 เคส) รวม 89 ผ่าน
>   - ทดสอบจริงแบบล็อกอิน: ล็อกอินผ่านหน้าใหม่ → ขายเงินสด → Lab Cam อัปโหลด 3 รูป → Job List บันทึกขั้นตอน + Approve → ใบรับรองออกเอง → เลือกรูป, แก้เลขใบเซอร์, ส่งอีเมล/LINE, ระงับ, หมดอายุ, PDF, ZIP → Expert บันทึกผล fake ได้ใบ unauthentic — ผ่านทั้งหมด ลบข้อมูลทดสอบแล้ว
>   - แก้จากเดิมเล็กน้อย: QR ตัวอย่างในหน้าใบรับรองใช้ `/api/public/qrcode` ของเราเอง (เดิมเรียก api.qrserver.com ภายนอก) · พิมพ์ใบเซอร์ใช้ URL PDF ตรง (CSP ไม่อนุญาต blob:) · ประวัติการส่งไม่หายรูปแบบหลังกดส่ง · Lab Cam ใช้วันที่ของเครื่อง (เดิมใช้วันที่ UTC ก่อน 07:00 จะเป็นเมื่อวาน) · ZIP รูปข้ามไฟล์ที่หายแทนการ error · ล็อกเอาต์กลับ `/login` (Lab Cam กลับ `/trustlabcam`)
>   - ยังไม่ทำในเฟสนี้: หน้า Booking หลังบ้าน (มีปุ่มยกเลิก ทำพร้อมการยกเลิก/คืนเงินในเฟส 7) · outbox แจ้งเตือนพนักงานยังบันทึกอย่างเดียวเหมือนระบบเดิม (ระบบเดิมก็ไม่ได้ส่งออก) · ส่ง LINE/อีเมลจริงต้องใส่ `LINE_CHANNEL_ACCESS_TOKEN` และ `MAIL_*` ใน `.env`
> - เฟส 7 (1 ธ.ค. 2569): เงินและปฏิบัติการ
>   - API path เดิม: `bookings/<id>/cancel`, `cancellations/<id>/review` (อนุมัติ/ปฏิเสธ/บันทึกคืนเงิน), `bookings/<id>/cancel-review`, `jobs/<id>/shipping`, `jobs/<id>/label` (PDF), `operations`, `customer/topup/initiate` + `submit-slip`, `topups/<id>/review`, `members/credit`, `members/transactions`, `settings/checkout`, ช่องทางจ่ายเงินภายนอก (`payments/charge`, `payments/promptpay/webhook`, `customer/topup/charge-card`) เป็น stub ตอบ 409 เหมือนเดิม
>   - ใบปะหน้า PDF (`apps/jobs/Pdf/ReturnLabelPdf.php`) พอร์ตการตัดบรรทัดของ ReportLab (`dumbSplit`) มาทั้งหมด เทียบกับ PDF จากโค้ดเดิม 3 กรณี (`tools/pdf_parity/render_label_*.{py,php}`) ตำแหน่งทุกบรรทัดตรงกัน ต่าง 0.006–0.066% (วรรณยุกต์วางต่ำไม่ทับสระ แบบเดียวกับใบรับรอง)
>   - หน้า Operations & Delivery และ Booking List เทียบภาพ 10 ภาพ ต่าง 0.00–0.01% · test เพิ่ม 12 เคส รวม 101 ผ่าน · ทดสอบจริง: ยกเลิก booking จากหน้า Booking List, ส่งคืนพัสดุครบทุกขั้น + ดาวน์โหลดใบปะหน้า ผ่าน ลบข้อมูลทดสอบแล้ว
>   - แก้บั๊กของระบบเดิม: (1) หน้า Operations เดิมอ่านข้อมูล booking ผิดที่ ชื่อลูกค้า/สินค้า/ที่อยู่จึงว่างและปุ่มจัดส่งพัสดุไม่เคยขึ้น ตอนนี้จับคู่จากข้อมูลที่ API ส่งมาอยู่แล้ว (2) ปุ่ม "บันทึกเลขพัสดุ" เดิมไม่บันทึกจริง (3) ตั้งค่าราคา/ค่าส่ง/อนุมัติราคาเดิมไม่ถูก save ลงฐานข้อมูล (4) `bookings/<id>/cancel` เดิมเปิดให้ทุกคนยกเลิก booking ใครก็ได้ (รวมถึงสั่ง `direct_cancel`) ตอนนี้ต้องล็อกอิน ลูกค้ายกเลิกได้เฉพาะของตัวเอง และ `direct_cancel` ใช้ได้เฉพาะพนักงาน
>   - ส่วนหน้าจอเติมเครดิต/ตรวจสลิปเติมเครดิต (TopupReview) อยู่ในหน้า Membership ทำพร้อมเฟส 9 · ฝั่งสมาชิก (เติมเครดิต/ขอยกเลิก) ทำพร้อมเฟส 8 — API พร้อมแล้ว
>   - เตรียมขึ้น Hostinger (Business, PHP 8.5, MySQL): งานหลังตอบหน้าเว็บรองรับ LiteSpeed แล้ว · query เวลาไทยใช้ `+07:00` อยู่แล้ว ไม่ต้องมีตาราง time zone ใน MySQL
> - เฟส 8 (2 ธ.ค. 2569): สมาชิก
>   - API path เดิม: `auth/customer/register`, `customer/dashboard`, `customer/profile`, `public/customer-lookup`, `members`, `auth/line-login` + `auth/line/callback` (LINE Login), `notifications/line/webhook`
>   - หน้า: `/member/login`, `/member/register`, `/member` (เครดิต, เติมเครดิต + ส่งสลิป, ตรวจใบเซอร์, ประวัติจอง + ขอยกเลิก), `/member/profile` (บัตรสมาชิก, แก้ชื่อ/อีเมล/รหัสผ่าน), `/login/line-callback` · `/authenzs/administator` พาไปหน้า Walk-in (เดิมไม่มีหน้านี้ ขึ้น 404)
>   - เทียบภาพ 18 ภาพ (`tools/ui_parity/member_pages.mjs`) ต่าง 0.00–0.16% ยกเว้นหน้าโปรไฟล์บน desktop 1.5% (ตำแหน่งตรงทุกจุด ต่างแค่การลบเหลี่ยมตัวอักษรบนบัตรสมาชิกที่มีพื้นไล่สี) · test เพิ่ม 5 เคส รวม 106 ผ่าน
>   - ทดสอบจริง: สมัครสมาชิก → เข้า Dashboard → เติมเครดิต 1,000 + ส่งสลิป → แก้ชื่อและรหัสผ่าน (ยังล็อกอินอยู่) → ออก → ล็อกอินด้วยรหัสใหม่ → admin อนุมัติสลิป เครดิตเข้า 1,000 (กดซ้ำไม่บวกซ้ำ) ผ่านทั้งหมด ลบข้อมูลทดสอบแล้ว
>   - แก้บั๊กของระบบเดิม: (1) สมัครสมาชิกแล้วไม่เคยล็อกอินให้ (หน้าอ่าน token ผิดที่) ตอนนี้เข้า Dashboard ตามที่ตั้งใจ (2) LINE Login เดิมใช้ไม่ได้เลย (มีฟังก์ชันชื่อซ้ำ ตัวที่ใช้จริงไม่คืน token) และถ้าไม่ได้ตั้งคีย์จะเชื่อโปรไฟล์ปลอม ตอนนี้แลก code กับ LINE จริง จับคู่พนักงานด้วย `line_user_id` (ลูกค้าใช้ไม่ได้) และตรวจค่า `state` กันการปลอมลิงก์ ต้องใส่ `LINE_CHANNEL_ID` / `LINE_CHANNEL_SECRET` ใน `.env` และผูก `line_user_id` ให้พนักงาน
>   - คงเหมือนเดิม: QR ในหน้าเติมเครดิตเป็นรูป `QR.png` คงที่ (ไม่มียอดเงินในตัว) · ปุ่มบัตรเครดิตปิดไว้ "ยังไม่เปิดให้บริการ" · ไม่มีระดับสมาชิกชื่อ General ในข้อมูลจริง สมาชิกใหม่จึงได้ระดับแรกในตาราง (Silver) เหมือนโค้ดเดิม — ควรให้ลูกค้ายืนยันว่าต้องการแบบนี้หรือไม่
> - เฟส 9 (2 ธ.ค. 2569): หลังบ้าน
>   - API path เดิม: `reports/daily` (วัน / ช่วงวันที่ / เดือน) + `reports/daily/pdf`, `users` + `users/<id>` (เพิ่ม/แก้/ลบ, ลบตัวเองไม่ได้), `services`, `brands` (เพิ่ม/ลบ), `brands/pricing`, `membership-pricing`, `public/booking-availability`, `promo-codes` + `validate` + `<id>` (โค้ดที่ถูกใช้แล้วจะปิดแทนการลบ), `customers` (สร้างลูกค้า walk-in), `contacts`, `partners`, `notifications/wechat/trigger` (stub ตอบ mock)
>   - PDF รายงานประจำวัน (`apps/jobs/Pdf/DailyReportPdf.php`) เทียบกับโค้ดเดิม (`tools/pdf_parity/render_report*.{py,php}`) ต่าง 0.000%
>   - หน้า: Dashboard, Analytics, Reports, Customers, Membership (+ เติมเครดิตหน้าร้าน + ตรวจสลิป), Partners & Contacts, Settings: Users, Services & Pricing, Promo Codes, System · `settings/checkout` พาไป Services & Pricing เหมือนเดิม
>   - เทียบภาพ 38 ภาพ (`tools/ui_parity/admin_more_pages.mjs`) ต่าง 0.00–0.06% ยกเว้น 2 จุดที่ตั้งใจเปลี่ยน (ด้านล่าง) · test เพิ่ม 5 เคส รวม 111 ผ่าน
>   - ทดสอบจริงแบบล็อกอิน: Dashboard/Analytics/System, รายงานรายเดือน + ดาวน์โหลด PDF, รายชื่อลูกค้า, เติมเครดิต 500 ผ่าน modal (ยอดและประวัติขึ้นถูก), ข้อความติดต่อ (อ่าน/ลบ), ใบสมัครพาร์ทเนอร์ (อนุมัติ/ลบ), เพิ่ม/แก้/ลบพนักงานพร้อม LINE User ID, เพิ่ม/ลบแบรนด์และราคา, บันทึกค่าส่งแล้วคืนค่าเดิม, โค้ดส่วนลด (สร้าง/ปิด/แก้/ลบ) — ผ่าน 40 ข้อ ไม่มี error ใน console ลบข้อมูลทดสอบแล้ว
>   - แก้บั๊กของระบบเดิม: (1) Dashboard อ่านรายงานผิดที่ การ์ด "รายได้รวมวันนี้" จึงแสดงยอดชำระสะสมทั้งหมด ตอนนี้แสดงยอดวันนี้จริง (2) หน้า Membership แสดงรายการเติมเครดิตทุกรายการเป็นยอดลบสีแดง (API ส่งประเภท `topup` แต่หน้าเช็ก `add`) (3) หน้า Partners & Contacts อ่านชื่อ field ผิด (`contact_id`, `partner_id`, `company_name`, `subject`) ปุ่มอ่าน/อนุมัติ/ลบจึงใช้ไม่ได้และชื่อร้านว่าง ตอนนี้ใช้ field จริง หัวข้อใช้บรรทัดแรกของข้อความ (ตาราง contacts ไม่มีช่องหัวข้อ) ส่วน "ลิงก์เว็บไซต์" แสดง `-` เพราะไม่มีข้อมูลนี้ (4) หน้า Services & Pricing บนมือถือเดิมล้นจอ (ตารางดันทั้งหน้าให้กว้างเกินจอ) ตอนนี้ตารางเลื่อนซ้ายขวาในกรอบ
>   - เพิ่มจากเดิม: ช่อง "LINE User ID" ในฟอร์มพนักงาน ใช้ผูกบัญชีสำหรับ LINE Login ของพนักงาน
>   - คงเหมือนเดิม: ป้ายสถานะในตารางพนักงานว่างเปล่า (API เดิมไม่มี field `status`) · รายงานนับรายได้ตามวันที่รับชำระ ข้อมูลเก่าที่ไม่มีประวัติรับชำระนับตามวันรับงาน
> - เฟส 10 (เตรียมแล้ว 2 ธ.ค. 2569): คู่มือขึ้น Hostinger `docs/DEPLOY_HOSTINGER.md` (PHP 8.5, extension, ค่า upload, `.env`, LINE, smoke test, สำรองข้อมูล) · รายการ UAT ให้พนักงาน `docs/UAT_CHECKLIST.md` · test ของระบบเดิม (`tests_workflows.py` 38 เคส) พอร์ตครบทุกเคส บางเคสเขียนตามพฤติกรรมจริงของโค้ดเดิม · ที่เหลือ: UAT กับพนักงาน, ซ้อมย้ายข้อมูลบน Hostinger, วันย้ายจริงตามหัวข้อ 10
> - ฟอนต์หน้าเว็บ: เว็บเดิมประกาศ Inter แต่ไม่ได้โหลดไฟล์ฟอนต์จริง ผู้ใช้จึงเห็นฟอนต์ของระบบ (Segoe UI / San Francisco + ฟอนต์ไทยของเครื่อง) ระบบใหม่ใช้ font stack เดียวกันเพื่อให้หน้าตาเหมือนเดิม
>
> **รันบนเครื่อง:** `php manage.php runserver` แล้วเปิด http://localhost:8000 · ทดสอบ: `php vendor/bin/phpunit`
>
> ระบบเดิม: `D:\trustlab` (Next.js 16 + Django 6.1 + PostgreSQL 16)
> ข้อมูลสำรอง: `D:\tr_backup` (dump 1 ธ.ค. 2569 + รูปภาพ)
> ระบบใหม่: `C:\xampp\htdocs\trustlab`

---

## 1. เป้าหมายและขอบเขต

| เรื่อง | ข้อกำหนด |
|---|---|
| ภาษา / สถาปัตยกรรม | PHP 8 (เครื่อง dev เป็น 8.5) แบบ MVC ภาษาเดียวทั้งระบบ ไม่มี Node.js และ Python |
| ฐานข้อมูล | MySQL 8 / MariaDB 10.11 (InnoDB, `utf8mb4`) |
| หน้าตา | Bootstrap **5.3.8** ที่มีอยู่ใน `bootstrap-5.3.8-dist/` **ห้ามใช้ CDN** ฟอนต์ ไอคอน และ JS ทุกไฟล์ต้องอยู่บนเซิร์ฟเวอร์เอง |
| ฟังก์ชัน | ทำงานเหมือนเดิมทุกขั้นตอน และคง **URL เดิม** ไว้ โดยเฉพาะ `/verify?id=...` ที่พิมพ์ลง QR ใบรับรองไปแล้ว |
| PDF | ใบรับรอง, Label ส่งคืน และรายงานรายวัน ต้อง **layout เดิม** (ตำแหน่ง ขนาด สี ฟอนต์) |
| ธีม | ขาว ดำ เทา และทอง แบบเดิม |
| หลักการแบบ Django | มี ORM, Migrations, CSRF, Session/Auth, Template ที่ escape อัตโนมัติ, Forms/Validation, Middleware, Messages และคำสั่ง CLI (`manage.php`) |
| **ทำแค่โครง (stub)** | ระบบรับเงินภายนอก (EasySlip, Omise, PromptPay webhook) และ WeChat มีแค่ interface กับ driver เปล่า เปิดใช้จริงภายหลังได้ด้วยการเปลี่ยน config |
| เชื่อมต่อจริง | LINE Login, LINE Messaging และอีเมล (SMTP) |

### ไม่อยู่ในขอบเขตรอบนี้
- Django Admin (`/admin/`): ระบบเดิมมีหน้าหลังบ้านของตัวเองครบอยู่แล้ว
- ฟีเจอร์ใหม่ เช่น Corporate Postpaid, AI ตรวจของ, Audit Trail ยกยอดไปรอบถัดไป

---

## 2. ภาพรวมสถาปัตยกรรม

```
Browser (Bootstrap 5 + Vanilla JS, ไฟล์ทั้งหมด local)
   │  HTML (render ฝั่ง server)  +  fetch JSON สำหรับหน้าโต้ตอบ
   ▼
public/index.php  ──►  Middleware stack
                         Security headers → Session → CSRF → Auth → Role
                    ──►  Router (config/urls.php + apps/*/urls.php)
                    ──►  Controller (เทียบ Django view)
                           ├─ Forms / Validators
                           ├─ Services (workflows, commerce, pdf, line ...)
                           └─ Models (ORM) ──► MySQL
                    ──►  Twig template  หรือ  JsonResponse  หรือ  PDF
```

**แนวทาง:** หน้าเว็บ render ฝั่ง server เป็นหลัก ส่วนหน้าที่โต้ตอบเยอะ (Booking Wizard, Walk-in/POS, Lab Cam, Queue) ใช้ JS ธรรมดาเรียก JSON endpoint ภายใต้ `/api/...` เส้นทางเดิม ซึ่งตรวจสิทธิ์ด้วย session และ CSRF ชุดเดียวกับหน้าเว็บ ไม่ใช้ JWT ใน localStorage อีกต่อไป

### โครงสร้างโฟลเดอร์ (แบ่งเป็น app แบบ Django)

```
trustlab/
├── public/                  # document root ของ Apache (เปิดเฉพาะโฟลเดอร์นี้)
│   ├── index.php            #   front controller
│   ├── .htaccess
│   └── static/
│       ├── bootstrap/       #   คัดลอกจาก bootstrap-5.3.8-dist
│       ├── fonts/           #   Inter + ฟอนต์ไทย (woff2) แบบ local
│       ├── icons/           #   ไอคอน SVG (ชุดเดียวกับ lucide ที่ระบบเดิมใช้)
│       ├── css/theme.css    #   override ตัวแปร Bootstrap ให้เป็นธีมเดิม
│       ├── js/              #   core.js (fetch + CSRF), booking.js, walkin.js, labcam.js ...
│       └── img/
├── core/                    # "mini Django" (framework ของเราเอง)
│   ├── Http/                #   Request, Response, JsonResponse, Redirect, UploadedFile
│   ├── Routing/             #   Router, path converters <int:pk> <str:pk>, reverse()
│   ├── Middleware/          #   Security, Session, Csrf, Auth, RoleRequired
│   ├── Db/                  #   Connection, Model, Manager, QuerySet, Fields, Q, F, transaction
│   ├── Migrations/          #   Migration, Schema builder, Runner, ตาราง core_migrations
│   ├── Auth/                #   PBKDF2 hasher (เข้ากับ Django), login/logout, permissions
│   ├── Forms/               #   Form, Field, ValidationError, clean()
│   ├── Template/            #   ตั้งค่า Twig + filters (date ไทย, money, static, url, csrf)
│   ├── Messages/            #   flash messages
│   ├── Storage/             #   media storage (ตรวจไฟล์ ขนาด และนามสกุล)
│   └── Console/             #   คำสั่ง manage.php
├── apps/
│   ├── accounts/            #   StaffUser, login, users, LINE login
│   ├── catalog/             #   Brand, BrandPricing, ServiceType, ServicePackage, PackagePrice, MembershipLevel, Branch
│   ├── customers/           #   Customer, members, credit (CreditEntry), topup
│   ├── bookings/            #   Booking, BookingPhoto, walk-in, check-in, quote, promo
│   ├── jobs/                #   Job, queue, Lab Cam, expert results, photos export
│   ├── certificates/        #   Certificate, send logs, revoke/expire, verify สาธารณะ
│   ├── operations/          #   cancellations, refunds, shipping, labels
│   ├── payments/            #   ** stub ** gateway interface + NullGateway
│   ├── notifications/       #   LINE (จริง), WeChat (** stub **), StaffNotification, email
│   ├── reports/             #   dashboard, analytics, daily report + PDF
│   ├── pdf/                 #   CertificatePdf, ReturnLabelPdf, DailyReportPdf
│   └── public_site/         #   หน้าแรก, about, services, contact, partner, terms, privacy
│       (แต่ละ app มี Models/ Controllers/ Forms/ Services/ templates/ urls.php migrations/)
├── config/                  # settings.php (อ่าน .env), urls.php, middleware.php
├── storage/                 # media/ (รูปลูกค้า), logs/, cache/twig  ← ไม่อยู่ใต้ public
├── tests/                   # PHPUnit (พอร์ตจาก tests_workflows.py 23 เคส + เพิ่มเติม)
├── tools/legacy_import/     # สคริปต์ย้ายข้อมูลจาก PostgreSQL dump
├── vendor/                  # Composer (commit เก็บไว้ หรือ deploy พร้อมกัน ไม่ใช้ CDN)
├── manage.php
├── composer.json
└── .env.example
```

---

## 3. ส่วนที่ยกมาจาก Django (และวิธีทำใน PHP)

| Django | ระบบใหม่ | หมายเหตุ |
|---|---|---|
| `models.Model` + fields | `core/Db/Model` + `CharField`, `DecimalField`, `JSONField`, `ForeignKey`, `DateTimeField` ... | ประกาศ field ในคลาส ใช้ทั้งสร้าง migration และ cast ค่า |
| `Model.objects.filter(...)` | `Job::objects()->filter(['status' => 'done', 'created_at__gte' => $d])->orderBy('-id')` | รองรับ lookup ที่ระบบเดิมใช้: `exact iexact contains icontains in gt gte lt lte isnull startswith date` |
| `Q`, `F`, `select_related`, `prefetch_related`, `aggregate`, `annotate(Count/Sum)` | ทำเฉพาะเท่าที่โค้ดเดิมใช้จริง | ตรวจจาก `views.py`/`workflows.py` ก่อนเขียน |
| `transaction.atomic()` + `select_for_update()` | `DB::atomic(fn() => ...)` + `->selectForUpdate()` | ใช้กับ credit, payment review และ check-in กันงานซ้ำ |
| `Decimal` | สตริงตัวเลข + **bcmath** (มีใน PHP แล้ว) | **ห้ามใช้ float กับเงิน** |
| migrations + `migrate` | `php manage.php migrate` / `makemigration <app> <name>` | ตาราง `core_migrations` เก็บว่ารันอะไรไปแล้ว |
| CSRF middleware + `{% csrf_token %}` | `CsrfMiddleware` + `{{ csrf_field() }}`, header `X-CSRFToken` สำหรับ fetch | ตรวจทุก POST/PUT/PATCH/DELETE ยกเว้น webhook ที่ระบุ `#[CsrfExempt]` (ใช้ signature ของผู้ให้บริการแทน) |
| sessions + `auth` | session cookie `HttpOnly; Secure; SameSite=Lax` และ regenerate id ตอนล็อกอิน | แทน JWT ใน localStorage ซึ่งปลอดภัยกว่าเดิม |
| `PBKDF2PasswordHasher` | `Pbkdf2Hasher` อ่านรูปแบบ `pbkdf2_sha256$iter$salt$hash` | พนักงาน 6 คนล็อกอินด้วยรหัสเดิมได้เลย |
| `@login_required`, DRF permissions | middleware `auth`, `role:admin,staff,expert,customer` ผูกที่ route | ยึดสิทธิ์ตาม `api/permissions.py` เดิม |
| Django templates (autoescape) | **Twig 3** (syntax `{% extends %}` `{% block %}` `{{ }}` แทบเหมือน Django) | escape อัตโนมัติ กัน XSS |
| Forms / DRF serializers | `Form` classes + `clean_<field>()` / `clean()` | ใช้ร่วมกันระหว่างหน้า HTML และ JSON endpoint |
| `messages` | `Messages::success()` ... แสดงเป็น Toast | |
| settings + env | `config/settings.php` อ่าน `.env` | |
| management commands | `manage.php` เช่น `migrate`, `createsuperuser`, `import_legacy`, `reset_test_data`, `check` | |
| `SecurityMiddleware` | headers: CSP (self เท่านั้น), X-Frame-Options, nosniff, Referrer-Policy, HSTS | CSP บังคับ "ห้าม CDN" ไปในตัว |

**ทำไมเขียน ORM เอง ไม่ใช้ Eloquent หรือ Doctrine:** ลูกค้าต้องการแนวคิดแบบ Django โดยตรง ระบบมีแค่ 23 โมเดลและ query ไม่ซับซ้อน ORM ขนาดเล็กที่ใช้ API แบบ Django จะพอร์ต `views.py` และ `workflows.py` ได้แทบทีละบรรทัด ทีมที่เคยอ่านโค้ดเดิมจึงอ่านโค้ดใหม่ได้ทันที แลกกับการต้องเขียน test ของ ORM ให้แน่น (อยู่ในเฟส 1)

---

## 4. เครื่องมือและไลบรารี

ติดตั้งผ่าน Composer แล้วเก็บไว้ใน `vendor/` บนเซิร์ฟเวอร์เอง ไม่มีการโหลดจาก CDN ตอนใช้งาน

| ไลบรารี | ใช้ทำ |
|---|---|
| `twig/twig` | template engine |
| `tecnickcom/tcpdf` | PDF ทั้ง 3 แบบ (วาดตามพิกัด มี QR ในตัว และรองรับฟอนต์ TTF ไทย) |
| `chillerlan/php-qrcode` | รูป QR บนหน้าเว็บ (`public/qrcode`, PromptPay QR) |
| `phpmailer/phpmailer` | ส่งอีเมล SMTP |
| `vlucas/phpdotenv` | อ่าน `.env` |
| `phpunit/phpunit` (dev) | ทดสอบ |

**สิ่งที่ต้องเตรียมในเครื่อง/เซิร์ฟเวอร์**
- ติดตั้ง Composer
- เปิด extension ใน `php.ini`: `gd`, `zip`, `intl` (ตอนนี้ปิดอยู่) ส่วนที่มีแล้ว ได้แก่ `pdo_mysql`, `mbstring`, `curl`, `openssl`, `fileinfo`, `bcmath`, `exif`
- เปิด `mod_rewrite` ของ Apache และชี้ document root ไปที่ `public/`

---

## 5. ฐานข้อมูล MySQL

### หลักการ
- **ใช้ชื่อตารางและคอลัมน์เดิม** (`customers`, `bookings`, `jobs`, `certificates`, `api_workflowevent` ...) เพื่อให้สคริปต์ย้ายข้อมูลตรงไปตรงมา และเทียบกับระบบเดิมได้ง่าย
- ไม่ย้ายตารางภายในของ Django ได้แก่ `django_*`, `auth_permission`, `auth_group*`, `staff_users_groups` และ `staff_users_user_permissions` (ตารางกลุ่ม/สิทธิ์ว่างทั้งหมด)
- `ENGINE=InnoDB`, `utf8mb4_unicode_ci` และสร้าง foreign key ตามเดิม

### การแปลงชนิดข้อมูล

| PostgreSQL | MySQL | จำนวน/หมายเหตุ |
|---|---|---|
| `bigint` identity | `BIGINT UNSIGNED AUTO_INCREMENT` | ตั้งค่า `AUTO_INCREMENT` ต่อจาก id สูงสุดเดิม |
| `numeric(p,2)` | `DECIMAL(p,2)` | เงินทุกคอลัมน์ |
| `timestamp with time zone` | `DATETIME(6)` เก็บเป็น **UTC** | 33 คอลัมน์ แปลงเป็นเวลาไทยตอนแสดงผล |
| `jsonb` | `JSON` | `price_snapshot` ×2, `selected_photos`, `payload`, `detail` |
| `uuid` | `CHAR(36)` | `bookings.request_key` |
| `boolean` | `TINYINT(1)` | |
| `varchar`/`text` | เหมือนเดิม | ตรวจ index ยาวเกิน 3072 bytes ของ utf8mb4 |
| CHECK constraint (`package_rate_nonnegative`) | `CHECK` (MySQL 8.0.16+/MariaDB รองรับ) + ตรวจใน Form ด้วย | |

### ข้อมูลที่ต้องย้าย (จาก dump 1 ธ.ค. 2569)
ปริมาณน้อย: ตารางใหญ่สุดคือ `booking_photos` 780 แถว, workflow events/notifications ~440 แถว, bookings/jobs/certificates ~60 แถว, customers 43, staff 6

### สคริปต์ย้ายข้อมูล `php manage.php import_legacy <file.sql> --media=<dir>`
1. อ่าน block `COPY ... FROM stdin` จากไฟล์ `.sql` โดยตรง (ไม่ต้องติดตั้ง PostgreSQL) และแปลง escape (`\N`, `\t`, `\\`)
2. แปลงค่าตามตารางด้านบน แล้ว insert ตามลำดับ foreign key ภายใน transaction เดียว
3. คัดลอกไฟล์รูปไปที่ `storage/media/` ตาม path เดิม
4. **รายงานตรวจสอบ:** จำนวนแถวต่อตาราง, ผลรวมคอลัมน์เงิน (`credit_balance`, `jobs.price`, `vat_amount` ...), id สูงสุด, รูปที่ฐานข้อมูลอ้างถึงแต่ไม่มีไฟล์ และไฟล์ที่ไม่มีใครอ้างถึง
5. รันซ้ำได้ (ล้างแล้ว import ใหม่) เพื่อซ้อมหลายรอบก่อนย้ายจริง

> ⚠️ ชุดสำรองปัจจุบัน: รูป 344 ไฟล์ (13–29 พ.ย.) ยังไม่มีในโฟลเดอร์ media ต้องสำรองรูปชุดล่าสุดจากเซิร์ฟเวอร์มาก่อนซ้อมย้ายจริง

---

## 6. หน้าตาและธีม (Bootstrap 5.3.8)

### ธีมเดิมที่ต้องคงไว้ (วิเคราะห์จากโค้ด Tailwind)
- สีหลักโทนขาวดำ: `black`, `white` และเทาโทน neutral (50, 100, 200, 300, 400, 500, 700, 900)
- สีเน้นทอง: `#D4AF37`, `#B8860B` สีสถานะ: เขียว `#10b981` (พื้น `#e6f7ed`) และแดง
- ปุ่ม LINE: `#06C755` / `#05B34C`
- ฟอนต์ Inter สำหรับตัวอักษรละติน และฟอนต์ไทยแบบ local (เสนอ **Noto Sans Thai** หรือ **Sarabun**, OFL) ทั้งหมดเป็นไฟล์ woff2 ใน `static/fonts/`

### วิธีทำ
- `theme.css` override CSS variables ของ Bootstrap (`--bs-body-font-family`, `--bs-primary` = ดำ, `--bs-border-color` = neutral-200, `--bs-border-radius` ...) และเพิ่ม utility เล็กๆ ที่ Bootstrap ไม่มี เช่น `text-neutral-400` เพื่อให้ map จาก Tailwind ได้ตรง
- ไอคอน: คัดลอก SVG ชุด lucide (license ISC) เฉพาะที่ใช้ มาไว้ใน `static/icons/` ไอคอนจึงเหมือนเดิม
- Component เดิมที่ต้องทำใหม่เป็น Twig partial: Header, Footer, HeroBanner, CheckpointsCarousel (ใช้ Bootstrap Carousel), ProcessSteps, BrandsProducts, WhyTrustLab, TrusteeSection, CookieConsent, IntakeForm, RecordFilters, CustomerContact, CustomerDates, TopupReview
- Sidebar หลังบ้าน (Admin/Expert) ใช้ Offcanvas บนมือถือ

### หน้าที่ต้องเขียน JS เฉพาะ
| หน้า | ความสามารถที่ต้องคง |
|---|---|
| Booking Wizard (`/booking`) | หลายขั้นตอน, อัปโหลดรูป, quote ราคาจาก server, promo code |
| Walk-in / POS (`/authenzs/administator/walk-in`) | ฟอร์มรับงาน, quote, ชำระเงินหน้าร้าน (ดูหัวข้อ 8) |
| POS Display (`/pos-display`) | ซิงก์ข้ามแท็บกับหน้า Walk-in (localStorage/BroadcastChannel แบบเดิม) |
| Lab Cam (`/trustlabcam/...`) | กล้องหรือเลือกรูปจากเครื่อง, อัปโหลดหลายรูป, Toast |
| Queue / Jobs / Certificates | กรอง ค้นหา modal ยืนยัน และคัดลอกลิงก์ verify (ใช้โดเมนจริง ไม่ hardcode localhost) |

### เกณฑ์ตรวจรับ
แคปหน้าจอระบบเดิมกับระบบใหม่ทีละหน้า ทั้ง desktop 1440px และมือถือ 375px แล้ววางเทียบกัน

---

## 7. PDF (ต้องเหมือนเดิม)

| เอกสาร | ระบบเดิม | ระบบใหม่ |
|---|---|---|
| ใบรับรอง (Certificate of Authenticity) | ReportLab canvas, A4, Helvetica, QR, รูปสินค้า, watermark, ป้าย REVOKED/EXPIRED, กล่อง Important Notice | `CertificatePdf` บน TCPDF |
| Label ส่งคืน | ReportLab platypus, ฟอนต์ไทยจาก `THAI_FONT_PATH` | `ReturnLabelPdf` + ฟอนต์ไทยที่ฝังในโปรเจกต์ |
| รายงานรายวัน | ReportLab canvas, A4 | `DailyReportPdf` |

### วิธีพอร์ตให้ตรง
- ใช้หน่วย **pt** และกระดาษ A4 (595.28×841.89) เหมือนเดิม ReportLab มีจุดเริ่มต้นที่มุม**ล่าง**ซ้าย ส่วน TCPDF ที่มุม**บน**ซ้าย จึงทำ helper `y(ค่าเดิม) = 841.89 - ค่าเดิม` แล้วยกพิกัดเดิมมาได้ทั้งหมด
- `drawCentredString` ใช้ `Cell(..., align='C')` คำนวณจากความกว้างข้อความ
- สี `setFillColorRGB(0.08, ...)` แปลงเป็น `SetFillColor(20, ...)` (คูณ 255)
- `Paragraph` (Important Notice) ใช้ `MultiCell` หรือ `writeHTMLCell` ความกว้างเท่าเดิม
- QR ใช้ `write2DBarcode(..., 'QRCODE,L')` ตำแหน่งและขนาดเดิม (82×82 และ 30×30)
- watermark หมุนองศาใช้ `StartTransform()` + `Rotate()` และ `SetAlpha()`
- รูปสินค้า: กรณีไม่มีรูปให้แสดงกล่อง "NO IMAGE" แบบเดิม

### เกณฑ์ตรวจรับ (ทำอัตโนมัติ)
1. เตรียมชุดข้อมูลตัวอย่าง (แท้, ปลอม, revoked, expired, ไม่มีรูป และข้อความยาว)
2. สร้าง PDF จาก `pdf_generator.py` เดิม (Python ที่มีในเครื่อง) และจากระบบใหม่ ด้วยข้อมูลชุดเดียวกัน
3. แปลงทั้งสองเป็นภาพแล้วเทียบ pixel เพื่อดูจุดที่ต่าง ยอมรับความต่างเล็กน้อยจากการ render ฟอนต์

> ⚠️ ข้อสังเกต: ใบรับรองเดิมเขียน "ใบรับรองนี้ถูกยกเลิกแล้ว" ด้วยฟอนต์ Helvetica ซึ่งไม่มีตัวอักษรไทย ข้อความนี้จึงน่าจะแสดงผลผิดในระบบเดิม ต้องตัดสินใจว่าจะ**คงไว้แบบเดิม** หรือ**แก้ให้ใช้ฟอนต์ไทย** (ดูหัวข้อ 11)

---

## 8. ระบบชำระเงินและ WeChat (ทำแค่โครง)

### Payment
```
interface PaymentGateway {
    createCharge(Money $amount, array $meta): PaymentResult;     // Omise บัตร
    verifySlip(UploadedFile $slip, Money $expected): SlipResult; // EasySlip
    handleWebhook(Request $req): WebhookResult;                  // PromptPay/Omise webhook
}
NullGateway implements PaymentGateway   // คืนสถานะ "not_configured" และบันทึก log
```
- เลือก driver ด้วย `.env`: `PAYMENT_DRIVER=null` ภายหลังเพิ่ม `OmiseGateway` หรือ `EasySlipVerifier` ได้โดยไม่ต้องแก้ controller
- Endpoint เดิมยังอยู่ครบ (`payments/charge`, `payments/promptpay/webhook`, `customer/topup/charge-card` ...) แต่ตอบกลับว่า "ยังไม่เปิดใช้งาน"
- **ส่วนที่ทำจริง (เพราะเป็น workflow ภายใน ไม่ได้เชื่อมภายนอก):** สลิปรอตรวจที่ Admin อนุมัติหรือปฏิเสธเอง, รับเงินสด/EDC หน้าร้าน, สมุดบัญชีเครดิต (CreditEntry) และคำขอยกเลิก/คืนเงิน ส่วนนี้คือหัวใจของ `workflows.py` และมี test เดิมรองรับ
- PromptPay QR: การสร้าง payload (CRC16) ไม่ได้เชื่อมระบบภายนอก ใช้โค้ดสั้นๆ ไม่กี่บรรทัด เสนอให้ **ทำจริง** (ดูหัวข้อ 11)

### WeChat
- `NotificationChannel` interface มี `LineChannel` (ใช้จริง), `WeChatWorkChannel` และ `WeChatOAChannel` (stub: บันทึกลง log และ `api_staffnotification` แต่ไม่ส่งออก)
- `notifications/wechat/trigger` ยังมีอยู่ แต่ตอบกลับว่า "ยังไม่เปิดใช้งาน"

---

## 9. ลำดับการทำงาน (เฟส)

แต่ละเฟสจบด้วยสิ่งที่ตรวจได้จริง

| เฟส | งาน | เสร็จเมื่อ |
|---|---|---|
| **0. เตรียมเครื่อง** | Composer, เปิด `gd zip intl`, vhost ชี้ `public/`, git repo ใหม่, `.env.example` | หน้า "Hello" ผ่าน router และ PHPUnit รันได้ |
| **1. Core framework** | Router, Request/Response, Middleware, Session, CSRF, Auth+PBKDF2, ORM+QuerySet, transaction, Migrations, Twig, Forms, Messages, `manage.php` | unit test ของ core ผ่าน, POST ไม่มี token ได้ 403, ล็อกอินด้วย hash จาก Django ได้ |
| **2. Schema + ย้ายข้อมูล** | Model ครบ 23 ตัว + migrations, `import_legacy` | import dump 1 ธ.ค. ได้ และจำนวนแถวกับยอดเงินตรงกับต้นฉบับ 100% |
| **3. PDF ใบรับรอง (ทำก่อนเพราะเสี่ยงสุด)** | `CertificatePdf` + ระบบเทียบภาพ | ภาพเทียบกับของเดิมผ่านทุกกรณีตัวอย่าง |
| **4. หน้าสาธารณะ** | layout/theme, หน้าแรก, about, services, authentication-process, contact, partner, terms, privacy, **verify** | ภาพหน้าจอตรงกับเดิม และ verify ใบรับรองจริงที่ import มาได้ |
| **5. ราคาและการรับงาน** | `commerce.py` (quote, VAT, snapshot, promo), Booking Wizard, booking result, Walk-in, check-in กันงานซ้ำ | test เรื่อง quote/VAT/request key ผ่าน |
| **6. งานตรวจ** | Queue, Jobs, Lab Cam, Expert, บันทึกผล, ใบรับรอง (ออก/ส่ง/revoke/expire/PDF), ส่งออกรูปเป็น ZIP, แจ้งเตือน LINE | ทำได้ครบตั้งแต่รับงานจนออกใบรับรอง |
| **7. เงินและปฏิบัติการ** | payment stubs, สลิปรอตรวจ, รับเงินหน้าร้าน, เครดิต/topup, ยกเลิก/คืนเงิน, shipping, Label PDF | test เรื่องเครดิต/คืนเงิน/สิทธิ์ผ่าน |
| **8. สมาชิก** | ลงทะเบียน, ล็อกอิน, LINE Login, หน้า member/profile, ลิงก์ติดตามที่ลงลายเซ็น | ลูกค้าเห็นเฉพาะงานของตัวเอง |
| **9. หลังบ้าน** | Dashboard, Analytics, Reports + PDF รายวัน, Settings (checkout, pricing, promo, system, users), Membership, Contacts, Customers | ใช้ข้อมูลจริงทุกหน้า ไม่มีข้อมูล mock |
| **10. ทดสอบรวมและย้ายจริง** | พอร์ต test 23 เคสให้ครบ, UAT กับพนักงาน, ซ้อมย้ายข้อมูล, ย้ายจริง | ผ่าน checklist ในหัวข้อ 10 |

---

## 10. แผนวันย้ายระบบจริง (Cutover)

1. ประกาศวันและเวลาหยุดรับงานออนไลน์ชั่วคราว
2. ตั้งระบบเดิมเป็นอ่านอย่างเดียว แล้ว**สำรองฐานข้อมูลและรูปพร้อมกันในรอบเดียว**
3. รัน `import_legacy` บนเซิร์ฟเวอร์ใหม่ แล้วตรวจรายงานจำนวนแถว ยอดเงิน และรูปที่ขาด
4. Smoke test: ล็อกอินพนักงาน, verify ใบรับรองเก่า 5 ใบ, สร้าง PDF ใบเก่า และสร้างงานทดสอบหนึ่งงาน
5. สลับ DNS หรือโดเมนมาที่ระบบใหม่
6. เก็บระบบเดิมแบบอ่านอย่างเดียวไว้ช่วงหนึ่งเพื่อเทียบข้อมูลและใช้ rollback
7. **Rollback:** ถ้าเจอปัญหาร้ายแรงภายในวันแรก ให้สลับ DNS กลับไประบบเดิม (ข้อมูลที่เกิดในระบบใหม่ช่วงนั้นต้องคีย์กลับเอง จึงควรย้ายช่วงที่งานน้อย)

---

## 11. ข้อตัดสินใจที่ต้องตกลงก่อนเริ่ม

| # | เรื่อง | ข้อเสนอ |
|---|---|---|
| D1 | ORM เขียนเองแบบ Django หรือใช้ Eloquent | **เขียนเอง** (เหตุผลในหัวข้อ 3) |
| D2 | Template engine | **Twig** (syntax ใกล้ Django ที่สุด และ escape อัตโนมัติ) |
| D3 | ข้อความไทยบนป้าย REVOKED ในใบรับรอง | แก้ให้ใช้ฟอนต์ไทย ส่วนอื่นคงเดิม |
| D4 | PromptPay QR | ทำจริง (ไม่ได้เชื่อมระบบภายนอก) |
| D5 | ฟอนต์ไทย | Noto Sans Thai หรือ Sarabun (ไฟล์ local) |
| D6 | เซิร์ฟเวอร์ปลายทาง | ต้องรู้ว่าเป็น shared hosting หรือ VPS, ใช้ MySQL หรือ MariaDB และ PHP เวอร์ชันไหน เพราะมีผลต่อ CHECK constraint, JSON และ extension |
| D7 | เก็บ `vendor/` ใน git หรือรัน `composer install` ตอน deploy | ถ้าเป็น shared hosting ที่ไม่มี Composer ให้เก็บใน git |
| D8 | รูป 344 ไฟล์ที่ขาดในชุดสำรอง | สำรองชุดใหม่จากเซิร์ฟเวอร์ก่อนเฟส 2 |

---

## 12. ความเสี่ยงหลัก

| ความเสี่ยง | การป้องกัน |
|---|---|
| logic เงิน/เครดิตเพี้ยนระหว่างพอร์ต | พอร์ต test 23 เคสก่อนเขียนโค้ดแต่ละโมดูล, ใช้ bcmath, เทียบยอดหลัง import |
| PDF ไม่ตรงของเดิม | ทำเฟส 3 ก่อน และใช้การเทียบภาพอัตโนมัติ |
| ORM ที่เขียนเองมีบั๊ก | จำกัดเฉพาะความสามารถที่โค้ดเดิมใช้จริง และมี unit test ครอบคลุม |
| หน้าโต้ตอบ (Lab Cam, POS) ทำงานต่างเดิม | ทดสอบบนมือถือและเครื่องจริงตั้งแต่เฟส 5–6 |
| ข้อมูลกับรูปไม่ตรงกันตอนย้ายจริง | สำรองพร้อมกันรอบเดียว และให้รายงานของ `import_legacy` แจ้งรูปที่ขาด |
| ลิงก์ QR ใบรับรองเดิมใช้ไม่ได้ | test อัตโนมัติยิง URL เดิมทุกรูปแบบ (`/verify?id=`, `public/verify/<pk>`) |
