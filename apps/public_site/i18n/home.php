<?php

declare(strict_types=1);

// Home page sections (old HeroBanner, WhyTrustLab, CheckpointsCarousel, ProcessSteps, BrandsProducts).
$eyebrowEn = 'PROFESSIONAL LUXURY AUTHENTICATION LABORATORY';
$eyebrowTh = 'ห้องปฏิบัติการตรวจสอบสินค้าแบรนด์เนมระดับมืออาชีพ';

return [
    'en' => [
        'hero' => [
            'slides' => [
                ['image' => '/images/hero/hero-01.jpg', 'eyebrow' => $eyebrowEn, 'description' => 'Every luxury item is inspected by internationally experienced authentication specialists through a professional, transparent, and reliable authentication process.'],
                ['image' => '/images/hero/hero-02.jpg', 'eyebrow' => $eyebrowEn, 'description' => 'Every inspection follows a standardized process with over 100 authentication checkpoints to ensure consistent and reliable results.'],
                ['image' => '/images/hero/hero-03.jpg', 'eyebrow' => $eyebrowEn, 'description' => 'Receive an Authentication Certificate with a unique Certificate ID and QR Code for online verification and traceability.'],
                ['image' => '/images/hero/hero-04.jpg', 'eyebrow' => $eyebrowEn, 'description' => 'Precision Beyond the Naked Eye. Our international authentication specialists utilize high-magnification microscopes and professional inspection equipment to examine details invisible to the naked eye'],
            ],
            'bookAuth' => 'Book Authentication',
            'verifyCert' => 'Verify Certificate',
            'becomePartner' => 'Become a Partner',
        ],
        'why' => [
            'heading' => 'Why TRUST LAB',
            'subHeading' => 'Every authentication follows internationally recognized standards, ensuring accurate, transparent, and reliable results.',
            'features' => [
                ['key' => 'experts', 'title' => 'International Experts', 'description' => 'Every item is examined by internationally experienced authentication specialists with over 10 years of expertise in luxury authentication.'],
                ['key' => 'checkpoints', 'title' => '100+ Authentication Checkpoints', 'description' => 'Every authentication follows a standardized process with over 100 inspection checkpoints for accurate and consistent results.'],
                ['key' => 'equipment', 'title' => 'Advanced Equipment', 'description' => 'High-magnification microscopes and professional inspection equipment reveal details beyond the naked eye.'],
                ['key' => 'service', 'title' => 'Fast & Reliable Service', 'description' => 'Receive authentication results within 15–30 minutes, along with an Authentication Certificate and online QR verification.'],
            ],
        ],
        'checkpoints' => [
            'headline' => '100+ AUTHENTICATION<br>CHECKPOINTS',
            'subHeadline' => 'Verified by Experts. Assured by Science.',
            'description' => 'TRUST LAB’s authentication protocol includes over 100 authentication checkpoints, with inspection criteria tailored to each brand, model, product category, and production period to ensure accurate, transparent, and reliable authentication results.',
            'button' => 'VIEW ALL INSPECTION CATEGORIES',
            'categories' => [
                ['key' => 'material', 'title' => 'MATERIAL & LEATHER', 'description' => 'Examine the leather structure, texture, softness, smell, and overall weight of the material in detail.', 'image' => '/images/authen/material.jpg'],
                ['key' => 'hardware', 'title' => 'HARDWARE', 'description' => 'Verify metals, zippers, engravings, weight, shine, and depth of brand engravings.', 'image' => '/images/authen/hardware.jpg'],
                ['key' => 'interior', 'title' => 'INTERIOR', 'description' => 'Inspect lining fabric, inner stamp stamps, pocket layout, and stitching alignment carefully.', 'image' => '/images/authen/interior.jpg'],
                ['key' => 'serial', 'title' => 'SERIAL & AUTHENTICITY', 'description' => 'Check date code stickers, serial numbers, holograms, and brand-specific font typography.', 'image' => '/images/authen/serial.jpg'],
                ['key' => 'advanced', 'title' => 'ADVANCED INSPECTION', 'description' => 'Analyze fibers, needle holes, adhesive residues, and RFID/NFC chips under high microscopic magnification.', 'image' => '/images/authen/advanced.jpg'],
            ],
        ],
        'process' => [
            'heading' => 'AUTHENTICATION PROCESS',
            'subHeading' => 'Our transparent 5-step authentication process explained for your peace of mind.',
            'steps' => [
                ['key' => 'submit', 'number' => '01', 'title' => 'SUBMIT ITEM', 'description' => 'Submit Item', 'info' => 'Bring your item to our laboratory or send it by delivery.'],
                ['key' => 'inspection', 'number' => '02', 'title' => 'INSPECTION', 'description' => 'Inspection', 'info' => 'Detailed inspection through over 100 authentication checkpoints by our specialists.'],
                ['key' => 'authentication', 'number' => '03', 'title' => 'AUTHENTICATION', 'description' => 'Authentication', 'info' => 'Our specialists analyze the inspection results and confirm the final authentication outcome.'],
                ['key' => 'certificate', 'number' => '04', 'title' => 'CERTIFICATE', 'description' => 'Certificate', 'info' => 'Issue an Authentication Certificate with Certificate ID, QR Code, and digital inspection record.'],
                ['key' => 'return', 'number' => '05', 'title' => 'RETURN ITEM', 'description' => 'Return Item', 'info' => 'Return your item securely with appropriate protective packaging.'],
            ],
        ],
        'brands' => [
            'brandsTitle' => 'BRANDS WE AUTHENTICATE',
            'brandsSub' => 'Search the luxury brands we can authenticate.',
            'searchPlaceholder' => 'Search brands…',
            'viewAllBrands' => 'VIEW ALL BRANDS',
            'noBrandsFound' => 'No brands found matching your search.',
            'productsTitle' => 'PRODUCTS WE AUTHENTICATE',
            'productsSub' => 'Luxury product categories we authenticate in our laboratory.',
            'viewAllCategories' => 'VIEW ALL CATEGORIES',
            'categories' => [
                'handbags' => 'Bag', 'wallets' => 'Wallets', 'walletsSub' => '& SMALL LEATHER GOODS', 'watches' => 'watch',
                'jewelry' => 'Accessories', 'sunglasses' => 'Sunglasses', 'sneakers' => 'Shoes', 'apparel' => 'Clothes', 'luggage' => 'Luggage',
            ],
        ],
    ],
    'th' => [
        'hero' => [
            'slides' => [
                ['image' => '/images/hero/hero-01.jpg', 'eyebrow' => $eyebrowTh, 'description' => 'ทุกชิ้นงานได้รับการตรวจสอบโดยผู้เชี่ยวชาญระดับสากล ผ่านกระบวนการตรวจสอบที่เป็นมาตรฐาน โปร่งใส และเชื่อถือได้'],
                ['image' => '/images/hero/hero-02.jpg', 'eyebrow' => $eyebrowTh, 'description' => 'ทุกชิ้นผ่านมาตรฐานการตรวจสอบกว่า 100 จุด เพื่อผลการตรวจที่แม่นยำ และน่าเชื่อถือ'],
                ['image' => '/images/hero/hero-03.jpg', 'eyebrow' => $eyebrowTh, 'description' => 'รับใบรับรองการตรวจสอบ พร้อม Certificate ID และ QR Code สำหรับยืนยันและตรวจสอบผลการตรวจออนไลน์'],
                ['image' => '/images/hero/hero-04.jpg', 'eyebrow' => $eyebrowTh, 'description' => 'แม่นยำในรายละเอียดที่ตามองไม่เห็น ผู้เชี่ยวชาญระดับสากลใช้อุปกรณ์ตรวจสอบเฉพาะทางและกล้องไมโครสโคปกำลังขยายสูง เพื่อวิเคราะห์รายละเอียดสำคัญของสินค้าอย่างแม่นยำ'],
            ],
            'bookAuth' => 'จองคิวตรวจสอบ',
            'verifyCert' => 'ตรวจสอบใบรับรอง',
            'becomePartner' => 'สมัครเป็นพาร์ทเนอร์',
        ],
        'why' => [
            'heading' => 'ทำไมต้อง TRUST LAB',
            'subHeading' => 'ทุกขั้นตอนของการตรวจสอบดำเนินการตามมาตรฐานระดับสากล เพื่อผลการตรวจที่แม่นยำ โปร่งใส และเชื่อถือได้',
            'features' => [
                ['key' => 'experts', 'title' => 'ผู้เชี่ยวชาญระดับสากล', 'description' => 'สินค้าทุกชิ้นได้รับการตรวจสอบโดยผู้เชี่ยวชาญด้านการตรวจสอบสินค้าแบรนด์เนม ที่มีประสบการณ์มากกว่า 10 ปี และผ่านการฝึกอบรมตามมาตรฐานระดับสากล'],
                ['key' => 'checkpoints', 'title' => 'มาตรฐานการตรวจสอบกว่า 100 จุด', 'description' => 'ทุกชิ้นผ่านกระบวนการตรวจสอบมากกว่า 100 จุด ครอบคลุมรายละเอียดสำคัญของสินค้า เพื่อผลการตรวจที่แม่นยำและเป็นมาตรฐานเดียวกัน'],
                ['key' => 'equipment', 'title' => 'เทคโนโลยีการตรวจสอบระดับมืออาชีพ', 'description' => 'ใช้อุปกรณ์ตรวจสอบเฉพาะทางและกล้องไมโครสโคปกำลังขยายสูง เพื่อวิเคราะห์รายละเอียดที่ไม่สามารถมองเห็นได้ด้วยตาเปล่า'],
                ['key' => 'service', 'title' => 'รวดเร็ว แม่นยำ และเชื่อถือได้', 'description' => 'ทราบผลการตรวจภายใน 15–30 นาที พร้อมใบรับรองการตรวจสอบ (Authentication Certificate) และระบบตรวจสอบผลออนไลน์ผ่าน Certificate ID และ QR Code'],
            ],
        ],
        'checkpoints' => [
            'headline' => '100+ จุดตรวจสอบมาตรฐาน',
            'subHeadline' => 'ตรวจสอบโดยผู้เชี่ยวชาญ ด้วยมาตรฐานระดับห้องปฏิบัติการ',
            'description' => 'ระบบการตรวจสอบของ TRUST LAB ครอบคลุมมากกว่า 100 จุดตรวจสอบ โดยใช้เกณฑ์การตรวจสอบที่ปรับให้เหมาะสมตาม แบรนด์ รุ่น ประเภทสินค้า และช่วงการผลิต เพื่อมอบผลการตรวจสอบที่แม่นยำ และเชื่อถือได้',
            'button' => 'ดูมาตรฐานการตรวจสอบทั้งหมด',
            'categories' => [
                ['key' => 'material', 'title' => 'วัสดุและหนัง', 'description' => 'ตรวจสอบโครงสร้างและคุณสมบัติของหนัง ความนุ่ม กลิ่น และน้ำหนักอย่างละเอียด', 'image' => '/images/authen/material.jpg'],
                ['key' => 'hardware', 'title' => 'ฮาร์ดแวร์', 'description' => 'ตรวจสอบโลหะ อะไหล่ ซิป ตราประทับ น้ำหนัก ความเงา และความลึกของสลักแบรนด์', 'image' => '/images/authen/hardware.jpg'],
                ['key' => 'interior', 'title' => 'ภายในและโครงสร้าง', 'description' => 'ตรวจสอบผ้าบุ ซับใน ตราแสตมป์ การจัดแบ่งสัดส่วนกระเป๋าด้านในอย่างรอบคอบ', 'image' => '/images/authen/interior.jpg'],
                ['key' => 'serial', 'title' => 'ซีเรียลและการระบุอัตลักษณ์', 'description' => 'ตรวจสอบสติกเกอร์รหัสปี เลขซีเรียล แผ่นโฮโลแกรม และแบบอักษรฟอนต์ประจำปี', 'image' => '/images/authen/serial.jpg'],
                ['key' => 'advanced', 'title' => 'การตรวจสอบทางวิทยาศาสตร์ขั้นสูง', 'description' => 'สแกนระดับไมโครสโคป วิเคราะห์เส้นใยด้าย รูเข็ม คราบกาว และแผ่นชิป RFID/NFC', 'image' => '/images/authen/advanced.jpg'],
            ],
        ],
        'process' => [
            'heading' => 'ขั้นตอนการตรวจสอบ',
            'subHeading' => 'อธิบายขั้นตอนการตรวจสอบสินค้า 5 ขั้นตอนให้คุณเข้าใจอย่างโปร่งใสก่อนส่งมอบ',
            'steps' => [
                ['key' => 'submit', 'number' => '01', 'title' => 'SUBMIT ITEM', 'description' => 'ส่งสินค้าตรวจสอบ', 'info' => 'ส่งทางไปรษณีย์ หรือเดินทางมาส่งด้วยตนเองที่สาขา'],
                ['key' => 'inspection', 'number' => '02', 'title' => 'INSPECTION', 'description' => 'ตรวจสอบสินค้า', 'info' => 'ผู้เชี่ยวชาญตรวจสอบสินค้าผ่านมาตรฐานการตรวจสอบกว่า 100 จุด อย่างละเอียดในทุกองค์ประกอบสำคัญ'],
                ['key' => 'authentication', 'number' => '03', 'title' => 'AUTHENTICATION', 'description' => 'สรุปผลการตรวจสอบ', 'info' => 'ผู้เชี่ยวชาญวิเคราะห์ผลการตรวจสอบ และยืนยันผลการตรวจสอบอย่างเป็นทางการ'],
                ['key' => 'certificate', 'number' => '04', 'title' => 'CERTIFICATE', 'description' => 'ออกใบรับรอง', 'info' => 'ออกใบรับรองการตรวจสอบ พร้อม Certificate ID, QR Code และบันทึกผลการตรวจสอบในระบบออนไลน์'],
                ['key' => 'return', 'number' => '05', 'title' => 'RETURN ITEM', 'description' => 'ส่งคืนสินค้า', 'info' => 'บรรจุและจัดส่งสินค้าคืนอย่างปลอดภัย ด้วยมาตรฐานการดูแลของ TRUST LAB'],
            ],
        ],
        'brands' => [
            'brandsTitle' => 'แบรนด์ที่ให้บริการตรวจสอบ',
            'brandsSub' => 'เสิร์ชแบรนด์หรูที่เราสามารถให้การตรวจสอบได้อย่างเป็นสากล',
            'searchPlaceholder' => 'ค้นหาแบรนด์…',
            'viewAllBrands' => 'ดูแบรนด์ทั้งหมด',
            'noBrandsFound' => 'ไม่พบแบรนด์ที่คุณค้นหา',
            'productsTitle' => 'ประเภทสินค้าที่ให้บริการตรวจสอบ',
            'productsSub' => 'ประเภทสินค้าลักชัวรีที่พร้อมให้บริการ',
            'viewAllCategories' => 'ดูหมวดหมู่ทั้งหมด',
            'categories' => [
                'handbags' => 'กระเป๋า', 'wallets' => 'กระเป๋าสตางค์', 'walletsSub' => '& สินค้าเครื่องหนังขนาดเล็ก', 'watches' => 'นาฬิกา',
                'jewelry' => 'เครื่องประดับ', 'sunglasses' => 'แว่นตากันแดด', 'sneakers' => 'รองเท้า', 'apparel' => 'เสื้อผ้า', 'luggage' => 'กระเป๋าเดินทาง',
            ],
        ],
    ],
];
