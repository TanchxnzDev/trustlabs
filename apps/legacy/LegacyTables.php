<?php

declare(strict_types=1);

namespace Apps\legacy;

use Apps\accounts\Models\Branch;
use Apps\accounts\Models\StaffUser;
use Apps\bookings\Models\Booking;
use Apps\bookings\Models\BookingPhoto;
use Apps\bookings\Models\CancellationRequest;
use Apps\catalog\Models\Brand;
use Apps\catalog\Models\BrandPricing;
use Apps\catalog\Models\CheckoutPolicy;
use Apps\catalog\Models\MembershipLevel;
use Apps\catalog\Models\PackagePrice;
use Apps\catalog\Models\PromoCode;
use Apps\catalog\Models\ServicePackage;
use Apps\catalog\Models\ServiceType;
use Apps\certificates\Models\Certificate;
use Apps\certificates\Models\CertificateSendLog;
use Apps\customers\Models\CreditEntry;
use Apps\customers\Models\Customer;
use Apps\customers\Models\TopupRequest;
use Apps\jobs\Models\Job;
use Apps\jobs\Models\WorkflowEvent;
use Apps\notifications\Models\StaffNotification;
use Apps\public_site\Models\Contact;
use Apps\public_site\Models\Partner;

/** Old tables to copy, in foreign-key order, and Django-internal tables we skip. */
final class LegacyTables
{
    /** @return list<class-string<\Core\Db\Model>> */
    public static function models(): array
    {
        return [
            Branch::class,
            StaffUser::class,
            Brand::class,
            MembershipLevel::class,
            BrandPricing::class,
            ServiceType::class,
            ServicePackage::class,
            PackagePrice::class,
            CheckoutPolicy::class,
            PromoCode::class,
            Customer::class,
            TopupRequest::class,
            CreditEntry::class,
            Booking::class,
            BookingPhoto::class,
            CancellationRequest::class,
            Job::class,
            WorkflowEvent::class,
            Certificate::class,
            CertificateSendLog::class,
            Contact::class,
            Partner::class,
            StaffNotification::class,
        ];
    }

    /** Django framework tables: not needed by the PHP system. */
    public const SKIPPED = [
        'auth_group', 'auth_group_permissions', 'auth_permission',
        'django_admin_log', 'django_content_type', 'django_migrations', 'django_session',
        'staff_users_groups', 'staff_users_user_permissions',
    ];

    /** Money columns whose totals must match after import. */
    public const MONEY = [
        'customers' => ['credit_balance', 'credit_limit'],
        'jobs' => ['price', 'vat_amount'],
        'bookings' => ['shipping_fee'],
        'brand_pricing' => ['base_price', 'price_5pct', 'price_15pct', 'partner_price'],
        'membership_levels' => ['certificate_price', 'discount_pct'],
        'api_creditentry' => ['amount', 'balance_after'],
        'api_cancellationrequest' => ['refund_amount'],
        'api_packageprice' => ['amount'],
        'topup_requests' => ['amount'],
        'promo_codes' => ['discount_value', 'min_spend', 'max_discount'],
    ];
}
