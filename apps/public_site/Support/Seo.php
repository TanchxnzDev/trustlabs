<?php

declare(strict_types=1);

namespace Apps\public_site\Support;

/**
 * Per-page search metadata for the public site: title, description, robots and breadcrumb.
 * The old site used one title and description for every page; Google and AI search show these, so
 * each page now describes itself. Pages not listed keep the site-wide defaults.
 */
final class Seo
{
    public const SITE = 'https://www.trustlabthailand.com';

    private const PAGES = [
        '/' => [
            'title' => null, // site title
            'description' => 'TRUST LAB THAILAND ห้องปฏิบัติการตรวจสอบสินค้าแบรนด์เนมอิสระที่สยามสแควร์วัน ตรวจกระเป๋า นาฬิกา และสินค้าหรูกว่า 100 จุด ออกใบรับรองพร้อม Certificate ID และ QR Code ตรวจสอบออนไลน์ได้ 24 ชั่วโมง',
        ],
        '/about' => [
            'title' => 'เกี่ยวกับเรา (About Us)',
            'description' => 'รู้จัก TRUST LAB THAILAND สถาบันตรวจสอบสินค้าแบรนด์เนมอิสระ ไม่รับซื้อ ไม่ขาย และไม่มีส่วนได้เสียกับการซื้อขาย ตรวจด้วยเกณฑ์กว่า 100 จุดโดยผู้เชี่ยวชาญ',
            'crumb' => 'About Us',
        ],
        '/services' => [
            'title' => 'บริการและราคา ตรวจสอบสินค้าแบรนด์เนม (Services & Pricing)',
            'description' => 'ราคาบริการตรวจสอบความแท้สินค้าแบรนด์เนม: ตรวจจากรูปเริ่มต้น 500 บาท, ตรวจสินค้าจริงพร้อมใบรับรองเริ่มต้น 1,000 บาท (อายุ 15 วัน) หรือ 3,000 บาท (อายุ 90 วัน) พร้อมโปรแกรมสมาชิก',
            'crumb' => 'Services & Pricing',
        ],
        '/authentication-process' => [
            'title' => 'ขั้นตอนการตรวจสอบความแท้ 100+ จุด (Authentication Process)',
            'description' => 'วิธีที่ TRUST LAB ตรวจสอบสินค้าแบรนด์เนม: วัสดุและรอยเย็บ ฮาร์ดแวร์และการสลัก โครงสร้างภายใน เลขซีเรียล และการตรวจขั้นสูงด้วยกล้องไมโครสโคป รวมกว่า 100 จุดตรวจ',
            'crumb' => 'Authentication Process',
        ],
        '/verify' => [
            'title' => 'ตรวจสอบใบรับรองออนไลน์ (Certificate Verification)',
            'description' => 'กรอก Certificate ID หรือสแกน QR Code บนใบรับรอง TRUST LAB เพื่อดูผลตรวจ รูปถ่ายสินค้า และสถานะใบรับรองจากฐานข้อมูลของสถาบัน ได้ตลอด 24 ชั่วโมง',
            'crumb' => 'Certificate Verification',
        ],
        '/booking' => [
            'title' => 'จองคิวตรวจสอบสินค้าแบรนด์เนมออนไลน์ (Book Authentication)',
            'description' => 'จองคิวตรวจสอบความแท้สินค้าแบรนด์เนมกับ TRUST LAB THAILAND ออนไลน์ เลือกบริการ วันและเวลา รับสินค้าที่สาขาสยามสแควร์วันหรือจัดส่งคืนทางพัสดุ',
            'crumb' => 'Book Authentication',
        ],
        '/contact' => [
            'title' => 'ติดต่อเรา (Contact)',
            'description' => 'ติดต่อ TRUST LAB THAILAND ชั้น 1 ห้อง MS1107 สยามสแควร์วัน ถนนพระราม 1 ปทุมวัน กรุงเทพฯ โทร 064-067-8666 LINE @trustlab เปิดทุกวัน 11:30–20:30 น.',
            'crumb' => 'Contact',
        ],
        '/partner' => [
            'title' => 'โปรแกรมพาร์ทเนอร์สำหรับร้านค้า (Partner Program)',
            'description' => 'โปรแกรมพาร์ทเนอร์ของ TRUST LAB สำหรับร้านค้าสินค้าแบรนด์เนมมือสอง รับอัตราค่าตรวจพิเศษและใบรับรองที่ลูกค้าตรวจสอบออนไลน์ได้ สมัครได้ทางเว็บไซต์',
            'crumb' => 'Partner Program',
        ],
        '/faq' => [
            'title' => 'คำถามที่พบบ่อย (FAQ)',
            'description' => 'คำตอบเรื่องการตรวจสอบสินค้าแบรนด์เนมกับ TRUST LAB: ตรวจอะไรได้บ้าง ราคา ระยะเวลา ใบรับรองและการตรวจสอบออนไลน์ ผลตรวจ 3 แบบ ที่ตั้งและเวลาทำการ',
            'crumb' => 'FAQ',
        ],
        '/terms' => [
            'title' => 'ข้อกำหนดการให้บริการ (Terms of Service)',
            'description' => 'ข้อกำหนดและเงื่อนไขการใช้บริการตรวจสอบสินค้าแบรนด์เนมและใบรับรองของ TRUST LAB THAILAND',
            'crumb' => 'Terms of Service',
        ],
        '/privacy-policy' => [
            'title' => 'นโยบายความเป็นส่วนตัว (Privacy Policy)',
            'description' => 'นโยบายคุ้มครองข้อมูลส่วนบุคคล (PDPA) และการใช้งานคุกกี้ของ TRUST LAB THAILAND',
            'crumb' => 'Privacy Policy',
        ],
    ];

    /** Pages that should not appear in search results (accounts, results of one booking, sign-in). */
    private const NOINDEX = ['/member', '/login', '/booking/result', '/pos-display'];

    /** @return array{title: ?string, description: ?string, robots: string, breadcrumb: ?array} */
    public static function for(string $path): array
    {
        $path = '/' . trim($path, '/');
        $page = self::PAGES[$path] ?? null;
        $noindex = false;
        foreach (self::NOINDEX as $p) {
            if ($path === $p || str_starts_with($path, $p . '/')) {
                $noindex = true;
            }
        }
        $crumb = null;
        if ($page !== null && isset($page['crumb'])) {
            $crumb = [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => self::SITE . '/'],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => $page['crumb'], 'item' => self::SITE . $path],
                ],
            ];
        }
        return [
            'title' => $page['title'] ?? null,
            'description' => $page['description'] ?? null,
            'robots' => $noindex ? 'noindex, follow' : 'index, follow',
            'breadcrumb' => $crumb,
        ];
    }

    /** Paths listed in sitemap.xml. */
    public static function sitemapPaths(): array
    {
        return array_keys(self::PAGES);
    }
}
