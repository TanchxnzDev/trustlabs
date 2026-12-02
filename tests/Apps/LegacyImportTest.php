<?php

declare(strict_types=1);

namespace Tests\Apps;

use Apps\accounts\Models\StaffUser;
use Apps\bookings\Models\Booking;
use Apps\catalog\Models\Brand;
use Apps\jobs\Models\Job;
use Apps\legacy\Importer;
use Apps\legacy\PgDump;
use Core\Auth\Pbkdf2Hasher;
use Core\Db\DB;
use PHPUnit\Framework\TestCase;

/**
 * Runs the importer on a small hand-written pg_dump file against the test database.
 * (Not wrapped in a transaction: the importer does DDL, which commits in MySQL.)
 */
final class LegacyImportTest extends TestCase
{
    private static string $dir;

    public static function setUpBeforeClass(): void
    {
        self::$dir = sys_get_temp_dir() . '/tl-import-' . bin2hex(random_bytes(4));
        mkdir(self::$dir . '/media/booking_photos/2026/11/13', 0777, true);
        file_put_contents(self::$dir . '/media/booking_photos/2026/11/13/a.jpg', 'jpeg-bytes');
        file_put_contents(self::$dir . '/media/booking_photos/2026/11/13/orphan.jpg', 'x');
    }

    public static function tearDownAfterClass(): void
    {
        $conn = DB::connection();
        $conn->unprepared('SET FOREIGN_KEY_CHECKS = 0');
        foreach (\Apps\legacy\LegacyTables::models() as $m) {
            $conn->unprepared('DELETE FROM `' . $m::table() . '`');
        }
        $conn->unprepared('SET FOREIGN_KEY_CHECKS = 1');
        // Put back the rows the migrations seed, which later test classes rely on.
        (require base_path('apps/catalog/migrations/0002_seed_service_packages.php'))->up(new \Core\Migrations\Schema($conn));
    }

    private function dump(): string
    {
        $hash = 'pbkdf2_sha256$870000$Kx9TzQp2LmN4$1BES23ab9hkexqHoowhaULlOtbrCnUlFyzvlEFF1TL8=';
        $t = "\t";
        $lines = [
            'CREATE TABLE public.brands (',
            '    id bigint NOT NULL,',
            '    brand_name character varying(100) NOT NULL,',
            '    created_at timestamp with time zone NOT NULL',
            ');',
            "SELECT pg_catalog.setval('public.bookings_id_seq', 40, true);",
            'COPY public.branches (id, name, address, is_active, created_at) FROM stdin;',
            "1{$t}สาขาหลัก{$t}กรุงเทพฯ\\nชั้น 2{$t}t{$t}2026-09-01 10:00:00+07",
            '\\.',
            'COPY public.staff_users (id, password, last_login, is_superuser, username, first_name, last_name, email, is_staff, is_active, date_joined, role, branch_id, full_name, phone, line_user_id) FROM stdin;',
            "5{$t}{$hash}{$t}\\N{$t}f{$t}front1{$t}{$t}{$t}{$t}t{$t}t{$t}2026-09-01 03:00:00+00{$t}front{$t}1{$t}พนักงาน หน้าร้าน{$t}\\N{$t}\\N",
            '\\.',
            'COPY public.brands (id, brand_name, created_at) FROM stdin;',
            "1{$t}Hermes{$t}2026-09-01 03:00:00+00",
            "2{$t}Hermès{$t}2026-09-01 03:00:00+00",
            '\\.',
            'COPY public.service_types (id, service_name, service_name_th, description, price_note) FROM stdin;',
            "1{$t}Authentication{$t}ตรวจสอบ{$t}desc{$t}note",
            '\\.',
            'COPY public.customers (id, full_name, phone_number, line_id, email, credit_balance, created_at, membership_level_id, account_type, credit_limit, note, postpaid_enabled, user_id) FROM stdin;',
            "7{$t}สมชาย ใจดี{$t}0812345678{$t}\\N{$t}a@b.co{$t}150.50{$t}2026-11-13 02:30:00+00{$t}\\N{$t}standard{$t}0.00{$t}tab\\there{$t}f{$t}\\N",
            '\\.',
            'COPY public.bookings (id, booking_date, booking_time, status, created_at, branch_id, customer_id, service_type_id, brand_name, model, note, category, cancel_reason, cancelled_at, delivery_method, return_address_detail, return_address_name, return_district, return_phone, return_postal_code, return_province, return_subdistrict, shipping_fee, cancelled_by_id, payment_evidence, payment_method, payment_status, price_snapshot, service_package, request_fingerprint, request_key, promo_code_id, promo_code_str) FROM stdin;',
            "30{$t}2026-11-13{$t}14:30:00{$t}confirmed{$t}2026-11-13 02:30:00+00{$t}1{$t}7{$t}1{$t}Chanel{$t}Classic{$t}{$t}BAG{$t}\\N{$t}\\N{$t}self_pickup{$t}{$t}{$t}{$t}{$t}{$t}{$t}{$t}0.00{$t}\\N{$t}{$t}{$t}unpaid{$t}{\"total\": \"1500.00\", \"ราคา\": 1500}{$t}cert_90d{$t}{$t}9F0E6C2A-1B2C-4D3E-8F90-112233445566{$t}\\N{$t}",
            '\\.',
            'COPY public.booking_photos (id, photo, uploaded_at, booking_id, photo_type) FROM stdin;',
            "1{$t}booking_photos/2026/11/13/a.jpg{$t}2026-11-13 02:31:00+00{$t}30{$t}customer",
            "2{$t}booking_photos/2026/11/13/missing.jpg{$t}2026-11-13 02:31:00+00{$t}30{$t}staff",
            '\\.',
            'COPY public.jobs (id, category, brand, sub_category, model, color, serial_number, accessories, notes, status, result, queue_no, payment_method, payment_status, price, express_service, created_at, updated_at, booking_id, customer_id, cancel_approved_by_id, cancel_reason, cancelled_at, cancelled_by_id, shipping_status, tracking_number, vat_amount, expert_instruction, material, service_package, expert_source, price_snapshot, result_recorded_by_id, tag_code) FROM stdin;',
            "12{$t}Bag{$t}Chanel{$t}\\N{$t}Classic{$t}Black{$t}\\N{$t}{$t}\\N{$t}completed{$t}authentic{$t}A001{$t}cash{$t}paid{$t}1500.00{$t}f{$t}2026-11-13 02:40:00+00{$t}2026-11-13 03:00:00+00{$t}30{$t}7{$t}\\N{$t}\\N{$t}\\N{$t}\\N{$t}not_applicable{$t}\\N{$t}98.13{$t}\\N{$t}{$t}cert_90d{$t}{$t}{}{$t}5{$t}TAG1",
            '\\.',
        ];
        $file = self::$dir . '/dump.sql';
        file_put_contents($file, implode("\n", $lines) . "\n");
        return $file;
    }

    public function testImportKeepsIdsValuesAndReportsMedia(): void
    {
        $conn = DB::connection();
        $target = self::$dir . '/out';
        $importer = new Importer($conn, new PgDump($this->dump()), self::$dir . '/media', $target);
        if ($importer->targetHasData()) {
            $importer->wipe();
        }
        $importer->run();

        $this->assertSame(['1 referenced file(s) missing from the media backup'], $importer->problems);
        $this->assertSame(['booking_photos/2026/11/13/missing.jpg'], $importer->media['missing']);
        $this->assertSame(['booking_photos/2026/11/13/orphan.jpg'], $importer->media['unreferenced']);
        $this->assertFileExists($target . '/booking_photos/2026/11/13/a.jpg');

        $this->assertSame(2, Brand::objects()->count(), 'Hermes and Hermès stay separate like PostgreSQL');

        $user = StaffUser::objects()->get(['pk' => 5]);
        $this->assertTrue((new Pbkdf2Hasher())->verify('TrustLab#2026', $user->password), 'old Django password still works');
        $this->assertSame('พนักงาน หน้าร้าน', $user->full_name);
        $this->assertSame("กรุงเทพฯ\nชั้น 2", $user->branch->address, 'COPY escapes decoded');

        $customer = \Apps\customers\Models\Customer::objects()->get(['pk' => 7]);
        $this->assertSame('150.50', $customer->credit_balance);
        $this->assertSame("tab\there", $customer->note);

        $booking = Booking::objects()->get(['pk' => 30]);
        $this->assertSame('14:30:00', $booking->booking_time);
        $this->assertSame(['total' => '1500.00', 'ราคา' => 1500], $booking->price_snapshot);
        $this->assertSame('9f0e6c2a-1b2c-4d3e-8f90-112233445566', $booking->request_key);
        $this->assertSame('2026-11-13 09:30', localtime_of($booking->created_at)->format('Y-m-d H:i'));

        $job = Job::objects()->get(['pk' => 12]);
        $this->assertSame('98.13', $job->vat_amount);
        $this->assertSame('front1', $job->result_recorded_by->username);

        // New rows continue after the old sequence (bookings_id_seq = 40), never reusing ids.
        $next = (int) $conn->scalar("SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings'");
        $this->assertSame(41, $next);
        $this->assertSame(13, (int) $conn->scalar("SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jobs'"));
    }

    public function testJobSaveSyncsSnapshotsLikeDjango(): void
    {
        $job = Job::objects()->get(['pk' => 12]);
        $job->price = '1000';
        $job->save();
        $fresh = Job::objects()->get(['pk' => 12]);
        // 1000 - 1000/1.07 = 65.42 VAT, subtotal 934.58
        $this->assertSame('65.42', $fresh->vat_amount);
        $this->assertSame(['total' => '1000.00', 'service_amount' => '1000.00', 'subtotal' => '934.58', 'vat_amount' => '65.42'], $fresh->price_snapshot);
        $booking = Booking::objects()->get(['pk' => 30]);
        $this->assertSame('1000.00', $booking->price_snapshot['total']);
        $this->assertSame(1500, $booking->price_snapshot['ราคา'], 'other snapshot keys kept');
    }
}
