<?php

declare(strict_types=1);

namespace Apps\customers\Services;

use Apps\accounts\Models\StaffUser;
use Apps\catalog\Services\Pricing;
use Apps\customers\Models\CreditEntry;
use Apps\customers\Models\Customer;
use Core\Db\DB;
use Core\Forms\ValidationError;
use Core\Support\Decimal;

/** commerce.change_credit(): idempotent ledger write, one reference = one entry. */
final class Credit
{
    public static function change(Customer $customer, string $amount, string $reference, string $reason, ?StaffUser $actor): CreditEntry
    {
        return DB::atomic(function () use ($customer, $amount, $reference, $reason, $actor): CreditEntry {
            $locked = Customer::objects()->filter(['pk' => $customer->pk])->selectForUpdate()->get();
            $existing = CreditEntry::objects()->filter(['reference' => $reference])->first();
            if ($existing !== null) {
                if ($existing->customer_id !== $locked->pk || Decimal::cmp($existing->amount, $amount) !== 0) {
                    throw new ValidationError('รหัสรายการซ้ำกับธุรกรรมอื่น');
                }
                return $existing;
            }
            $balance = Pricing::money(bcadd($locked->credit_balance, $amount, 10));
            if (Decimal::cmp($balance, '0') < 0) {
                throw new ValidationError('ยอดเครดิตสะสมไม่เพียงพอ');
            }
            $locked->credit_balance = $balance;
            $locked->save(['credit_balance']);
            $customer->credit_balance = $balance;
            return CreditEntry::create([
                'customer' => $locked, 'amount' => $amount, 'balance_after' => $balance,
                'reference' => $reference, 'reason' => $reason, 'actor' => $actor,
            ]);
        });
    }
}
