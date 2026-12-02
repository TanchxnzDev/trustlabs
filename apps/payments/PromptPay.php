<?php

declare(strict_types=1);

namespace Apps\payments;

use Apps\catalog\Services\Pricing;
use Core\Forms\ValidationError;
use Core\Support\QrCode;

/**
 * PromptPay QR (EMVCo payload + CRC16), port of api/promptpay.py. Works offline: no payment
 * provider is contacted. Needs PROMPTPAY_RECEIVER_ID (phone or 13-digit tax id) in .env.
 */
final class PromptPay
{
    public static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        foreach (str_split($data) as $ch) {
            $crc ^= ord($ch) << 8;
            for ($i = 0; $i < 8; $i++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }
        return sprintf('%04X', $crc);
    }

    public static function payload(string $phoneOrTaxId, ?string $amount = null): string
    {
        $target = preg_replace('/\D/', '', $phoneOrTaxId);
        if (strlen($target) === 13) {
            $merchant = "0016A0000006770101110213{$target}";
        } elseif (in_array(strlen($target), [9, 10], true)) {
            if (str_starts_with($target, '0')) {
                $target = substr($target, 1);
            }
            $merchant = '0016A0000006770101110113' . '0066' . str_pad($target, 9, '0', STR_PAD_LEFT);
        } else {
            $merchant = '0016A00000067701011103' . sprintf('%02d', strlen($target)) . $target;
        }
        $parts = ['000201', $amount === null ? '010211' : '010212', sprintf('29%02d%s', strlen($merchant), $merchant), '5303764'];
        if ($amount !== null) {
            $a = Pricing::money($amount);
            $parts[] = sprintf('54%02d%s', strlen($a), $a);
        }
        $parts[] = '5802TH';
        $partial = implode('', $parts) . '6304';
        return $partial . self::crc16($partial);
    }

    /** workflows.qr_image(): data URL of the QR for an amount, or a validation error if not set up. */
    public static function qrImage(string $amount): string
    {
        $receiver = (string) settings('PROMPTPAY_RECEIVER_ID', '');
        if ($receiver === '' || !in_array(strlen($receiver), [10, 13], true) || !ctype_digit($receiver)) {
            throw new ValidationError('ยังไม่ได้ตั้งค่าบัญชีรับเงิน PromptPay');
        }
        // qrcode.QRCode(error_correction=M, box_size=10, border=4)
        return 'data:image/png;base64,' . base64_encode(QrCode::png(self::payload($receiver, Pricing::money($amount)), 10, 4));
    }

    /** workflows.bank_transfer_details() */
    public static function bankDetails(): array
    {
        return [
            'bank_name' => (string) (env('PAYMENT_BANK_NAME') ?: 'ธนาคารกสิกรไทย (KBANK)'),
            'account_name' => (string) (env('PAYMENT_ACCOUNT_NAME') ?: 'บจก.เซอร์ติฟิเคชั่น แอนด์ อินสเปคชั่น(ไทยแลนด์)'),
            'account_number' => (string) (env('PAYMENT_ACCOUNT_NUMBER') ?: '238-344-8460'),
            'bank_logo' => '/TheDaily-K-Logo-new-K-PLUS-927x1024.webp',
            'enabled' => true,
        ];
    }
}
