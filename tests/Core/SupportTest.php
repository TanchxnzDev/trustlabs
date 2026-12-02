<?php

declare(strict_types=1);

namespace Tests\Core;

use Core\Auth\Pbkdf2Hasher;
use Core\Forms\Form;
use Core\Forms\FormField;
use Core\Forms\ValidationError;
use Core\Support\Decimal;
use PHPUnit\Framework\TestCase;

final class SupportTest extends TestCase
{
    public function testDecimalMath(): void
    {
        $this->assertSame('12.50', Decimal::add('10.50', 2));
        $this->assertSame('0.30', Decimal::add(0.1, 0.2));
        $this->assertSame('10.01', Decimal::round('10.005'));
        $this->assertSame('-10.01', Decimal::round('-10.005'));
        $this->assertSame('70.00', Decimal::mul('1000', '0.07'));
        $this->assertSame('934.58', Decimal::div('1000', '1.07'));
        $this->assertSame('1,234,567.80', Decimal::format('1234567.8'));
        $this->assertSame('-1,000.00', Decimal::format('-1000'));
        $this->assertSame(-1, Decimal::cmp('99.99', '100'));
        $this->assertSame('0.00', Decimal::round('-0.001'));
        $this->assertFalse(Decimal::isValid('12a'));
    }

    public function testDjangoHashIsAccepted(): void
    {
        // Reference value computed with Python hashlib.pbkdf2_hmac (what Django stores).
        $django = 'pbkdf2_sha256$870000$Kx9TzQp2LmN4$1BES23ab9hkexqHoowhaULlOtbrCnUlFyzvlEFF1TL8=';
        $hasher = new Pbkdf2Hasher(1000);
        $this->assertTrue($hasher->verify('TrustLab#2026', $django));
        $this->assertFalse($hasher->verify('trustlab#2026', $django));
        $this->assertTrue($hasher->needsRehash($django));
        $this->assertFalse($hasher->verify('x', '!unusable'));
        $made = $hasher->make('secret-pass');
        $this->assertStringStartsWith('pbkdf2_sha256$1000$', $made);
        $this->assertTrue($hasher->verify('secret-pass', $made));
        $this->assertFalse($hasher->needsRehash($made));
    }

    public function testFormValidation(): void
    {
        $form = new class (['name' => '  สมชาย ', 'price' => '100.5', 'qty' => 'x', 'kind' => 'bag', 'agree' => 'on']) extends Form {
            protected function fields(): array
            {
                return [
                    'name' => FormField::char(max: 10),
                    'price' => FormField::decimal(min: '0'),
                    'qty' => FormField::integer(min: 1),
                    'kind' => FormField::choice(['bag' => 'กระเป๋า', 'watch' => 'นาฬิกา']),
                    'agree' => FormField::bool(),
                    'note' => FormField::text(),
                ];
            }

            protected function clean_name(string $v): string
            {
                if ($v === 'admin') {
                    throw new ValidationError('ห้ามใช้ชื่อนี้');
                }
                return $v;
            }
        };
        $this->assertFalse($form->isValid());
        $this->assertSame(['qty'], array_keys($form->errors));

        $ok = new (get_class($form))(['name' => 'สมชาย', 'price' => '100.5', 'qty' => '2', 'kind' => 'watch']);
        $this->assertTrue($ok->isValid());
        $this->assertSame(['name' => 'สมชาย', 'price' => '100.50', 'qty' => 2, 'kind' => 'watch', 'agree' => false, 'note' => ''], $ok->cleanedData);

        $bad = new (get_class($form))(['name' => 'admin', 'price' => '1.234', 'qty' => '1', 'kind' => 'shoe']);
        $this->assertFalse($bad->isValid());
        $this->assertSame(['name', 'price', 'kind'], array_keys($bad->errors));
        $this->expectException(ValidationError::class);
        $bad->validated();
    }
}
