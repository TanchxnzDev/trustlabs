<?php

declare(strict_types=1);

namespace Apps\notifications\Services;

use Apps\bookings\Models\Booking;
use Core\Http\Kernel;
use Core\Support\AfterResponse;
use Core\Support\Decimal;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Port of api/emails.py (SMTP, sent after the response). Without MAIL_HOST/MAIL_USER the message
 * is written to storage/logs/mail-*.log instead, like Django's console email backend.
 */
final class Mailer
{
    /** @var list<array{to:string,subject:string,html:string}> sent messages (tests) */
    public static array $outbox = [];

    public static function send(string $subject, string $to, string $html): void
    {
        $to = trim($to);
        if ($to === '' || !str_contains($to, '@')) {
            return;
        }
        AfterResponse::run(static function () use ($subject, $to, $html): void {
            self::$outbox[] = compact('to', 'subject', 'html');
            $cfg = (array) settings('MAIL', []);
            if (($cfg['host'] ?? '') === '' || ($cfg['user'] ?? '') === '') {
                $dir = (string) settings('LOG_DIR', base_path('storage/logs'));
                @file_put_contents($dir . '/mail-' . date('Y-m-d') . '.log', "To: {$to}\nSubject: {$subject}\n\n" . strip_tags($html) . "\n\n", FILE_APPEND);
                return;
            }
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $cfg['host'];
            $mail->Port = (int) ($cfg['port'] ?? 465);
            $mail->SMTPAuth = true;
            $mail->Username = $cfg['user'];
            $mail->Password = (string) ($cfg['password'] ?? '');
            $mail->SMTPSecure = $mail->Port === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
            $mail->CharSet = 'UTF-8';
            $from = (string) ($cfg['from'] ?: 'TRUST LAB THAILAND <noreply@trustlabthailand.com>');
            if (preg_match('/^(.*)<(.+)>$/', $from, $m)) {
                $mail->setFrom(trim($m[2]), trim($m[1]));
            } else {
                $mail->setFrom($from);
            }
            $mail->addAddress($to);
            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body = $html;
            $mail->AltBody = trim(html_entity_decode(strip_tags($html)));
            try {
                $mail->send();
            } catch (\Throwable $e) {
                Kernel::log($e);
            }
        });
    }

    public static function layout(string $title, string $subtitle, string $body): string
    {
        $site = e((string) settings('PUBLIC_SITE_URL'));
        return <<<HTML
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$title}</title>
<style>
  body { margin:0; padding:0; background-color:#f3f4f6; font-family:'Helvetica Neue', Helvetica, Arial, sans-serif; -webkit-font-smoothing:antialiased; }
  table { border-collapse:collapse; }
  .container { max-width:600px; margin:0 auto; background-color:#ffffff; border-radius:12px; overflow:hidden; box-shadow:0 4px 15px rgba(0,0,0,0.06); }
  .header { background-color:#111827; padding:32px 24px; text-align:center; }
  .brand { color:#D4AF37; font-size:22px; font-weight:800; letter-spacing:3px; margin:0; text-transform:uppercase; }
  .slogan { color:#9CA3AF; font-size:9px; font-weight:700; letter-spacing:2px; margin-top:4px; text-transform:uppercase; }
  .subhead { color:#E5E7EB; font-size:14px; margin-top:12px; font-weight:500; }
  .content { padding:32px 28px; color:#1F2937; line-height:1.6; font-size:14px; }
  .card { background-color:#F9FAFB; border:1px solid #E5E7EB; border-radius:10px; padding:20px; margin:20px 0; }
  .label { color:#6B7280; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:2px; }
  .value { color:#111827; font-size:14px; font-weight:700; }
  .btn { display:inline-block; background-color:#111827; color:#ffffff !important; font-size:13px; font-weight:700; text-decoration:none; padding:14px 28px; border-radius:8px; text-transform:uppercase; letter-spacing:1px; margin-top:16px; text-align:center; }
  .footer { background-color:#F9FAFB; border-top:1px solid #E5E7EB; padding:24px; text-align:center; color:#9CA3AF; font-size:11px; line-height:1.5; }
  .badge-authentic { display:inline-block; background-color:#ECFDF5; color:#047857; border:1px solid #A7F3D0; font-size:12px; font-weight:800; padding:6px 14px; border-radius:20px; text-transform:uppercase; }
  .badge-fake { display:inline-block; background-color:#FEF2F2; color:#B91C1C; border:1px solid #FECACA; font-size:12px; font-weight:800; padding:6px 14px; border-radius:20px; text-transform:uppercase; }
  .badge-inconclusive { display:inline-block; background-color:#FFFBEB; color:#B45309; border:1px solid #FDE68A; font-size:12px; font-weight:800; padding:6px 14px; border-radius:20px; text-transform:uppercase; }
</style>
</head>
<body>
<div style="background-color:#f3f4f6; padding:24px 12px;">
  <div class="container">
    <div class="header">
      <h1 class="brand">TRUST LAB THAILAND</h1>
      <div class="slogan">VERIFY · INSPECT · ASSURE</div>
      <div class="subhead">{$subtitle}</div>
    </div>
    <div class="content">
      {$body}
    </div>
    <div class="footer">
      <strong style="color:#4B5563;">TRUST LAB THAILAND</strong><br>
      สถาบันตรวจวิเคราะห์และออกใบรับรองความแท้สินค้าแบรนด์เนมมาตรฐานสากล<br>
      Siam Square One ชั้น 1 กรุงเทพมหานคร · เว็บไซต์: <a href="{$site}" style="color:#111827;text-decoration:underline;">www.trustlabthailand.com</a>
    </div>
  </div>
</div>
</body>
</html>
HTML;
    }

    /** emails.send_payment_confirmation_email(booking). Customer text is HTML-escaped (the old code was not). */
    public static function paymentConfirmation(Booking $booking): void
    {
        $customer = $booking->customer;
        $email = (string) ($customer?->email ?? '');
        if ($email === '') {
            return;
        }
        $name = e($customer?->full_name ?: 'ลูกค้าผู้มีอุปการคุณ');
        $bookingNo = 'BK-' . $booking->pk;
        $brand = e($booking->brand_name ?: '-');
        $model = e($booking->model ?: '-');
        $amount = Decimal::of($booking->price_snapshot['total'] ?? 0);
        if (Decimal::cmp($amount, '0') < 0) {
            throw new \RuntimeException('Invalid payment confirmation total');
        }
        $total = Decimal::format($amount);
        $method = e([
            'cash' => 'เงินสด', 'transfer' => 'โอนเงิน', 'credit_card' => 'บัตรเครดิต',
            'promptpay' => 'PromptPay QR', 'wallet' => 'เครดิตสะสม (Wallet)',
        ][$booking->payment_method] ?? $booking->payment_method);
        $site = e((string) settings('PUBLIC_SITE_URL'));
        $body = <<<HTML

      <p style="margin-top:0;">เรียน คุณ <strong>{$name}</strong>,</p>
      <p>สถาบัน TRUST LAB THAILAND ได้รับยอดชำระเงินสำหรับบริการตรวจสินค้าเรียบร้อยแล้ว รายละเอียดรายการชำระเงินดังนี้:</p>

      <div class="card">
        <table width="100%" cellpadding="6" cellspacing="0">
          <tr>
            <td width="40%"><div class="label">รหัสการจอง (Booking ID)</div><div class="value">{$bookingNo}</div></td>
            <td width="60%"><div class="label">ยอดชำระทั้งสิ้น</div><div class="value" style="color:#047857;font-size:16px;">฿{$total} บาท</div></td>
          </tr>
          <tr>
            <td style="padding-top:12px;"><div class="label">สินค้า</div><div class="value">{$brand} {$model}</div></td>
            <td style="padding-top:12px;"><div class="label">ช่องชำระเงิน</div><div class="value">{$method}</div></td>
          </tr>
        </table>
      </div>

      <p style="font-size:13px;color:#4B5563;">สินค้าของท่านเข้าสู่กระบวนการตรวจโดยผู้เชี่ยวชาญเรียบร้อยแล้ว ท่านสามารถติดตามสถานะการตรวจได้ตลอดเวลาผ่านทางระบบออนไลน์</p>

      <div style="text-align:center;margin-top:24px;">
        <a href="{$site}" class="btn" target="_blank">เข้าสู่ระบบติดตามงานตรวจ</a>
      </div>

HTML;
        self::send(
            "[TRUST LAB] ยืนยันการชำระเงินเรียบร้อยแล้ว - รหัส {$bookingNo}",
            $email,
            self::layout('ยืนยันการชำระเงิน - TRUST LAB', 'ยืนยันการรับชำระเงิน (PAYMENT CONFIRMED)', $body),
        );
    }

    /** emails.send_inspection_result_email(job): sent when an inspection is marked completed. */
    public static function inspectionResult(\Apps\jobs\Models\Job $job): void
    {
        $customer = $job->customer;
        $email = (string) ($customer?->email ?? '');
        if ($email === '') {
            return;
        }
        $name = e($customer->full_name ?: 'ลูกค้าผู้มีอุปการคุณ');
        $jobNo = 'JOB-' . $job->pk; // the old Job model had no job_id attribute
        $brandRaw = $job->brand ?: '-';
        $modelRaw = $job->model ?: '-';
        [$brand, $model] = [e($brandRaw), e($modelRaw)];
        $badge = match ($job->result ?? '') {
            'authentic' => '<span class="badge-authentic">AUTHENTIC – ผ่านเกณฑ์</span>',
            'fake' => '<span class="badge-fake">NOT AUTHENTICATED – ไม่ผ่านเกณฑ์การรับรองความแท้</span>',
            default => '<span class="badge-inconclusive">UNABLE TO AUTHENTICATE – ข้อมูลหรือผลตรวจไม่เพียงพอที่จะสรุป</span>',
        };
        $cert = \Apps\certificates\Models\Certificate::objects()->filter(['job' => $job])->first();
        $certCode = $job->tag_code ?: ($cert?->cert_code ?: '-');
        $site = (string) settings('PUBLIC_SITE_URL');
        $verify = e($certCode !== '-' ? $site . '/verify?id=' . $certCode : $site);
        $certCode = e($certCode);
        $expert = e($job->expert_source ?: 'Specialist Team');
        $body = <<<HTML

      <p style="margin-top:0;">เรียน คุณ <strong>{$name}</strong>,</p>
      <p>ผู้เชี่ยวชาญสถาบัน TRUST LAB THAILAND ได้ทำการตรวจวิเคราะห์สินค้าของท่านเสร็จสิ้นสมบูรณ์แล้ว รายละเอียดผลการตรวจสอบมีดังนี้:</p>

      <div class="card" style="text-align:center;padding:24px;">
        <div class="label" style="margin-bottom:8px;">ผลการตรวจวิเคราะห์ (INSPECTION RESULT)</div>
        <div style="margin-bottom:16px;">{$badge}</div>

        <table width="100%" cellpadding="6" cellspacing="0" style="text-align:left;margin-top:12px;border-top:1px solid #E5E7EB;padding-top:12px;">
          <tr>
            <td width="50%"><div class="label">รหัสงานตรวจ (Job ID)</div><div class="value">{$jobNo}</div></td>
            <td width="50%"><div class="label">สินค้า</div><div class="value">{$brand} {$model}</div></td>
          </tr>
          <tr>
            <td style="padding-top:10px;"><div class="label">หมายเลขใบรับรอง</div><div class="value">{$certCode}</div></td>
            <td style="padding-top:10px;"><div class="label">ผู้ตรวจวิเคราะห์</div><div class="value">{$expert}</div></td>
          </tr>
        </table>
      </div>

      <p style="font-size:13px;color:#4B5563;">ท่านสามารถกดปุ่มด้านล่างเพื่อตรวจสอบรายละเอียดใบรับรอง และรายงานจุดตรวจทางออนไลน์ได้ทันที</p>

      <div style="text-align:center;margin-top:24px;">
        <a href="{$verify}" class="btn" target="_blank">ตรวจสอบผลการตรวจออนไลน์</a>
      </div>

HTML;
        self::send(
            "[TRUST LAB] แจ้งผลการตรวจสอบสินค้า {$jobNo} ({$brandRaw} {$modelRaw})",
            $email,
            self::layout('แจ้งผลการตรวจสอบ - TRUST LAB', 'แจ้งผลการตรวจสินค้า (INSPECTION COMPLETE)', $body),
        );
    }

    /** emails.send_certificate_email(cert, recipient): certificate links (web + PDF). */
    public static function certificate(\Apps\certificates\Models\Certificate $cert, ?string $recipient = null): bool
    {
        $job = $cert->job;
        $to = $recipient ?: (string) ($job?->customer?->email ?? '');
        if ($to === '') {
            return false;
        }
        $codeRaw = (string) $cert->cert_code;
        $brandRaw = $job ? (string) $job->brand : '-';
        $modelRaw = $job ? (string) $job->model : '-';
        $status = (string) $cert->cert_status;
        $statusText = $status === 'authentic' ? 'AUTHENTIC – ผ่านเกณฑ์'
            : (in_array($status, ['fake', 'unauthentic'], true) ? 'NOT AUTHENTICATED – ไม่ผ่านเกณฑ์การรับรองความแท้' : strtoupper($status));
        $site = (string) settings('PUBLIC_SITE_URL');
        $verify = e($site . '/verify?id=' . $codeRaw);
        $pdf = e(settings('API_BASE_URL') . '/certificates/' . $codeRaw . '/pdf');
        [$code, $brand, $model, $statusText] = [e($codeRaw), e($brandRaw), e($modelRaw), e($statusText)];
        $days = e((string) $cert->validity_days);
        $body = <<<HTML

      <p style="margin-top:0;">เรียน ท่านลูกค้าผู้มีอุปการคุณ,</p>
      <p>สถาบัน TRUST LAB THAILAND ขอนำส่งเอกสารใบรับรองสินค้าอิเล็กทรอนิกส์ (E-Certificate) สำหรับสินค้า <strong>{$brand} {$model}</strong> รหัสใบรับรอง: <strong>{$code}</strong></p>

      <div class="card">
        <table width="100%" cellpadding="6" cellspacing="0">
          <tr>
            <td width="50%"><div class="label">หมายเลขใบรับรอง (Certificate ID)</div><div class="value" style="color:#D4AF37;font-size:16px;">{$code}</div></td>
            <td width="50%"><div class="label">สถานะการรับรอง</div><div class="value">{$statusText}</div></td>
          </tr>
          <tr>
            <td style="padding-top:12px;"><div class="label">ยี่ห้อ / รุ่น</div><div class="value">{$brand} {$model}</div></td>
            <td style="padding-top:12px;"><div class="label">ระยะเวลาคุ้มครองออนไลน์</div><div class="value">{$days} วัน</div></td>
          </tr>
        </table>
      </div>

      <p style="font-size:13px;color:#4B5563;">ท่านสามารถดูรายละเอียดใบรับรองบนเว็บไซต์ หรือดาวน์โหลดไฟล์ PDF ใบรับรองได้จากปุ่มด้านล่าง:</p>

      <div style="text-align:center;margin-top:24px;display:flex;gap:12px;justify-content:center;">
        <a href="{$verify}" class="btn" target="_blank" style="margin-right:8px;">เปิดดูใบเซอร์ออนไลน์</a>
        <a href="{$pdf}" class="btn" target="_blank" style="background-color:#047857;">ดาวน์โหลดไฟล์ PDF</a>
      </div>

HTML;
        self::send(
            "[TRUST LAB] ใบรับรองสินค้าและผลการตรวจ {$codeRaw} ({$brandRaw} {$modelRaw})",
            $to,
            self::layout('ใบรับรองสินค้า - TRUST LAB', 'เอกสารใบรับรองสินค้า (E-CERTIFICATE ISSUED)', $body),
        );
        return true;
    }
}
