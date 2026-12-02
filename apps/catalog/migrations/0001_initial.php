<?php

declare(strict_types=1);

use Apps\catalog\Models\Brand;
use Apps\catalog\Models\BrandPricing;
use Apps\catalog\Models\CheckoutPolicy;
use Apps\catalog\Models\MembershipLevel;
use Apps\catalog\Models\PackagePrice;
use Apps\catalog\Models\PromoCode;
use Apps\catalog\Models\ServicePackage;
use Apps\catalog\Models\ServiceType;
use Core\Migrations\Migration;
use Core\Migrations\Schema;

return new class extends Migration {
    public function up(Schema $schema): void
    {
        $schema->createModel(Brand::class);
        $schema->createModel(MembershipLevel::class);
        $schema->createModel(BrandPricing::class);
        $schema->createModel(ServiceType::class);
        $schema->createModel(ServicePackage::class);
        $schema->createModel(PackagePrice::class);
        $schema->createModel(CheckoutPolicy::class);
        $schema->createModel(PromoCode::class);
    }
};
