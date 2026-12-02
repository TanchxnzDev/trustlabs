<?php

declare(strict_types=1);

namespace Apps\public_site\Support;

/**
 * Questions and answers for /faq and its FAQPage structured data (the same text in both, as Google
 * requires). Each answer names TRUST LAB THAILAND and stands on its own, so search and AI answers can
 * quote one answer without the rest of the page. Facts here must match the Services, Verify and
 * Contact pages; change them together.
 */
final class Faq
{
    /** @return list<array{q: string, a: string}> */
    public static function items(string $lang): array
    {
        return $lang === 'en' ? self::EN : self::TH;
    }

    private const TH = [
        ['q' => 'TRUST LAB THAILAND คืออะไร',
            'a' => 'TRUST LAB THAILAND เป็นห้องปฏิบัติการตรวจสอบสินค้าแบรนด์เนมอิสระ (Independent Third-Party Authentication Laboratory) ตั้งอยู่ที่ศูนย์การค้าสยามสแควร์วัน กรุงเทพฯ ให้บริการตรวจสอบความแท้และออกใบรับรองที่ตรวจสอบออนไลน์ได้ TRUST LAB ไม่รับซื้อ ไม่ขายสินค้า และไม่เกี่ยวข้องหรือเป็นตัวแทนของแบรนด์ใด'],
        ['q' => 'TRUST LAB ตรวจสอบสินค้าประเภทใดบ้าง',
            'a' => 'TRUST LAB ตรวจสอบสินค้าแบรนด์เนม 5 ประเภท ได้แก่ กระเป๋า (Bag) นาฬิกา (Watch) เสื้อผ้า (Clothes) รองเท้า (Shoes) และเครื่องประดับหรืออุปกรณ์เสริม (Accessories) จากแบรนด์อย่าง Chanel, Hermès, Louis Vuitton, Dior, Gucci, Celine, Prada, Rolex, Patek Philippe และ Cartier'],
        ['q' => 'ค่าบริการตรวจสอบสินค้าแบรนด์เนมราคาเท่าไร',
            'a' => 'ตรวจจากรูปถ่าย (Photo Review) เริ่มต้น 500 บาทต่อชิ้น ไม่มีใบรับรอง ส่วนการตรวจสินค้าชิ้นจริงพร้อมใบรับรองเริ่มต้น 1,000 บาทต่อชิ้นสำหรับใบรับรองอายุ 15 วัน และ 3,000 บาทสำหรับใบรับรองอายุ 90 วัน ราคาจริงขึ้นกับประเภทสินค้า แบรนด์ และระดับสมาชิก ดูรายละเอียดได้ที่ trustlabthailand.com/services'],
        ['q' => 'TRUST LAB ตรวจสอบสินค้าอย่างไร',
            'a' => 'สินค้าทุกชิ้นถูกตรวจกว่า 100 จุดใน 5 หมวด คือ วัสดุและรอยเย็บ ฮาร์ดแวร์และการสลักตรา โครงสร้างภายใน เลขซีเรียลและรหัสระบุตัวตน และการตรวจขั้นสูงด้วยกล้องไมโครสโคป เช่น เส้นใย รูเข็ม คราบกาว และชิป RFID/NFC โดยผู้เชี่ยวชาญของ TRUST LAB'],
        ['q' => 'ผลการตรวจของ TRUST LAB มีกี่แบบ',
            'a' => 'มี 3 แบบ: AUTHENTIC (ผ่านเกณฑ์การรับรองความแท้), NOT AUTHENTICATED (ไม่ผ่านเกณฑ์การรับรองความแท้) และ UNABLE TO AUTHENTICATE (ข้อมูลหรือผลตรวจไม่เพียงพอที่จะสรุป) ซึ่งใช้เมื่อสินค้าถูกดัดแปลง ซ่อมแซม หรือไม่มีข้อมูลอ้างอิงเพียงพอ'],
        ['q' => 'ตรวจสอบใบรับรอง TRUST LAB ออนไลน์ได้อย่างไร',
            'a' => 'สแกน QR Code บนใบรับรองหรือแท็ก หรือกรอก Certificate ID ที่ trustlabthailand.com/verify ระบบจะแสดงผลตรวจ แบรนด์ รุ่น วันที่ตรวจ รูปถ่ายสินค้า และวันหมดอายุของใบรับรองจากฐานข้อมูลของ TRUST LAB ได้ตลอด 24 ชั่วโมง'],
        ['q' => 'ทำไมใบรับรองของ TRUST LAB จึงมีอายุ',
            'a' => 'ใบรับรองสะท้อนสภาพของสินค้า ณ วันที่ส่งตรวจเท่านั้น จึงมีอายุการตรวจสอบออนไลน์ 15 วันหรือ 90 วันตามแพ็กเกจ ใบรับรองที่หมดอายุหรือถูกระงับจะแสดงสถานะนั้นในหน้าตรวจสอบ TRUST LAB แนะนำให้ตรวจซ้ำหากใบรับรองมีอายุเกิน 6 เดือนก่อนซื้อขาย'],
        ['q' => 'ใบรับรองของ TRUST LAB เป็นการรับประกันจากแบรนด์หรือไม่',
            'a' => 'ไม่ใช่ ใบรับรองของ TRUST LAB เป็นความเห็นวิชาชีพอิสระของห้องปฏิบัติการตามมาตรฐานการตรวจของ TRUST LAB ไม่ใช่การรับประกันหรือการรับรองกรรมสิทธิ์จากแบรนด์ผู้ผลิต'],
        ['q' => 'จองคิวตรวจสอบสินค้ากับ TRUST LAB ได้อย่างไร',
            'a' => 'จองออนไลน์ได้ที่ trustlabthailand.com/booking โดยเลือกบริการ วัน และเวลา หรือนำสินค้ามาที่สาขาสยามสแควร์วันได้โดยตรง หลังตรวจเสร็จรับสินค้าคืนที่สาขาหรือเลือกจัดส่งคืนทางพัสดุ'],
        ['q' => 'TRUST LAB อยู่ที่ไหน เปิดกี่โมง',
            'a' => 'TRUST LAB THAILAND อยู่ชั้น 1 ห้อง MS1107 ศูนย์การค้าสยามสแควร์วัน 388 ถนนพระราม 1 แขวงปทุมวัน เขตปทุมวัน กรุงเทพฯ 10330 เปิดทุกวัน 11:30–20:30 น. โทร 064-067-8666 หรือ LINE @trustlab'],
        ['q' => 'ร้านค้าสินค้าแบรนด์เนมร่วมงานกับ TRUST LAB ได้อย่างไร',
            'a' => 'ร้านค้า ร้านรับซื้อ ร้านฝากขาย และโรงประมูลสมัครโปรแกรมพาร์ทเนอร์ได้ที่ trustlabthailand.com/partner เพื่อรับอัตราค่าตรวจสำหรับร้านค้าและใบรับรองที่ลูกค้าของร้านตรวจสอบออนไลน์ได้'],
    ];

    private const EN = [
        ['q' => 'What is TRUST LAB THAILAND?',
            'a' => 'TRUST LAB THAILAND is an independent third-party luxury authentication laboratory at Siam Square One, Bangkok. It inspects luxury goods and issues certificates that can be verified online. TRUST LAB does not buy or sell goods and is not affiliated with or endorsed by any brand.'],
        ['q' => 'What items does TRUST LAB authenticate?',
            'a' => 'TRUST LAB authenticates five categories of luxury goods: bags, watches, clothes, shoes and accessories, from brands such as Chanel, Hermès, Louis Vuitton, Dior, Gucci, Celine, Prada, Rolex, Patek Philippe and Cartier.'],
        ['q' => 'How much does luxury authentication cost at TRUST LAB?',
            'a' => 'A photo review starts at 500 THB per item and has no certificate. In-person authentication with a certificate starts at 1,000 THB per item for a 15-day certificate and 3,000 THB for a 90-day certificate. The exact price depends on category, brand and membership level; see trustlabthailand.com/services.'],
        ['q' => 'How does TRUST LAB authenticate an item?',
            'a' => 'Every item is checked at more than 100 points in five groups: material and stitching, hardware and engravings, interior construction, serial numbers and identity codes, and advanced microscope inspection of fibres, needle holes, glue residue and RFID/NFC chips, by TRUST LAB specialists.'],
        ['q' => 'What results can a TRUST LAB inspection give?',
            'a' => 'There are three outcomes: AUTHENTIC (meets the authenticity criteria), NOT AUTHENTICATED (does not meet the criteria) and UNABLE TO AUTHENTICATE (not enough information to conclude, for example after alteration or restoration).'],
        ['q' => 'How do I verify a TRUST LAB certificate online?',
            'a' => 'Scan the QR code on the certificate or tag, or enter the Certificate ID at trustlabthailand.com/verify. The page shows the result, brand, model, inspection date, product photos and the certificate expiry date from the TRUST LAB database, 24 hours a day.'],
        ['q' => 'Why do TRUST LAB certificates expire?',
            'a' => 'A certificate reflects the item\'s condition on the inspection date only, so online verification lasts 15 or 90 days depending on the package. Expired or revoked certificates show that status on the verification page. TRUST LAB recommends re-inspection if a certificate is older than six months before a sale.'],
        ['q' => 'Is a TRUST LAB certificate a brand guarantee?',
            'a' => 'No. A TRUST LAB certificate is the independent professional opinion of the laboratory under its own inspection standards. It is not a manufacturer guarantee or proof of ownership.'],
        ['q' => 'How do I book an inspection with TRUST LAB?',
            'a' => 'Book online at trustlabthailand.com/booking by choosing a service, date and time, or bring the item to the Siam Square One branch. After inspection, collect the item at the branch or choose return shipping.'],
        ['q' => 'Where is TRUST LAB and when is it open?',
            'a' => 'TRUST LAB THAILAND is at Unit MS1107, Floor 1, Siam Square One, 388 Rama I Road, Pathum Wan, Bangkok 10330. It is open daily from 11:30 to 20:30. Phone +66 64 067 8666 or LINE @trustlab.'],
        ['q' => 'How can a luxury resale shop work with TRUST LAB?',
            'a' => 'Resale shops, buyers, consignment stores and auction houses can apply to the Partner Program at trustlabthailand.com/partner for shop inspection rates and certificates their customers can verify online.'],
    ];
}
