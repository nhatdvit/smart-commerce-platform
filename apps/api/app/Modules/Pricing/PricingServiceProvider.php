<?php

declare(strict_types=1);

namespace App\Modules\Pricing;

use App\Modules\Pricing\Domain\Contract\CouponRedemptionLedger;
use App\Modules\Pricing\Domain\Contract\CouponRepository;
use App\Modules\Pricing\Domain\Entity\Coupon;
use App\Modules\Pricing\Infrastructure\Persistence\EloquentCouponRedemptionLedger;
use App\Modules\Pricing\Infrastructure\Persistence\EloquentCouponRepository;
use App\Modules\Pricing\Presentation\Policy\CouponPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Pricing module wiring.
 *
 * Pricing owns promotions, fees and server-authoritative totals (CLAUDE.md
 * section 5). What exists today is discount codes: a store defines and retires
 * them, and checkout applies them through {@see Application\Action\ApplyCoupon},
 * the one class other modules call.
 *
 * The policy is registered against the DOMAIN entity, so authorization is
 * expressed over the business object the use cases work with (section 16).
 */
final class PricingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CouponRepository::class, EloquentCouponRepository::class);
        $this->app->singleton(CouponRedemptionLedger::class, EloquentCouponRedemptionLedger::class);
    }

    public function boot(): void
    {
        Gate::policy(Coupon::class, CouponPolicy::class);
    }
}
