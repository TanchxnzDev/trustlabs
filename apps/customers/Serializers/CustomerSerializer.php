<?php

declare(strict_types=1);

namespace Apps\customers\Serializers;

use Apps\customers\Models\Customer;
use Apps\jobs\Models\Job;

/** The old CustomerSerializer output. */
final class CustomerSerializer
{
    public static function toArray(Customer $c): array
    {
        $first = Job::objects()->filter(['customer' => $c])->exclude(['status' => 'cancelled'])->orderBy('created_at')->valuesList('created_at')[0] ?? null;
        return [
            'id' => $c->id,
            'full_name' => $c->full_name,
            'phone_number' => $c->phone_number,
            'line_id' => $c->line_id,
            'email' => $c->email,
            'membership_level' => $c->membership_level_id,
            'membership_level_name' => $c->membership_level?->level_name,
            'discount_pct' => $c->membership_level?->discount_pct,
            'credit_balance' => $c->credit_balance,
            'account_type' => $c->account_type,
            'postpaid_enabled' => $c->postpaid_enabled,
            'credit_limit' => $c->credit_limit,
            'note' => $c->note,
            'created_at' => $c->created_at,
            'first_service_at' => $first,
        ];
    }
}
