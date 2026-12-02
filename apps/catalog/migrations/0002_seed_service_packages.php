<?php

declare(strict_types=1);

use Apps\catalog\Models\CheckoutPolicy;
use Apps\catalog\Models\ServicePackage;
use Core\Migrations\Migration;
use Core\Migrations\Schema;

// Same data as the old Django migration 0016_seed_service_packages.
return new class extends Migration {
    public function up(Schema $schema): void
    {
        foreach ([
            ['cert_15d', 'ตรวจสินค้า + แท็ก + ใบรับรอง 15 วัน', 15, 1],
            ['cert_90d', 'ตรวจสินค้า + แท็ก + ใบรับรอง 90 วัน', 90, 2],
            ['photo_review', 'ตรวจผ่านรูปภาพ — 500 บาท ไม่มีใบรับรอง', 0, 3],
        ] as [$code, $name, $days, $order]) {
            ServicePackage::objects()->getOrCreate(['code' => $code], ['name' => $name, 'validity_days' => $days, 'sort_order' => $order]);
        }
        CheckoutPolicy::objects()->getOrCreate(['pk' => 1], ['id' => 1, 'approved' => false]);
    }
};
