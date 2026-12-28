<?php

use App\Models\PlatformCoupon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_coupons', function (Blueprint $table) {
            if (! Schema::hasColumn('platform_coupons', 'grant_billing_period')) {
                $table->string('grant_billing_period', 16)
                    ->nullable()
                    ->after('plan_id');
            }
        });

        if (Schema::hasColumn('platform_coupons', 'grant_billing_period')) {
            DB::table('platform_coupons')
                ->where('type', PlatformCoupon::TYPE_PLAN_GRANT)
                ->whereNull('grant_billing_period')
                ->update(['grant_billing_period' => 'monthly']);
        }
    }

    public function down(): void
    {
        Schema::table('platform_coupons', function (Blueprint $table) {
            if (Schema::hasColumn('platform_coupons', 'grant_billing_period')) {
                $table->dropColumn('grant_billing_period');
            }
        });
    }
};