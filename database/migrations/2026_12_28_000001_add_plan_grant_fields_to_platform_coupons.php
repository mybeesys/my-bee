<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_coupons', function (Blueprint $table) {
            if (! Schema::hasColumn('platform_coupons', 'plan_id')) {
                $table->foreignId('plan_id')->nullable()->after('type')->constrained('plans')->nullOnDelete();
            }

            if (! Schema::hasColumn('platform_coupons', 'granted_months')) {
                $table->unsignedTinyInteger('granted_months')->nullable()->after('plan_id');
            }
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            if (! Schema::hasColumn('subscriptions', 'coupon_granted_months')) {
                $table->unsignedTinyInteger('coupon_granted_months')->nullable()->after('discount_amount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            if (Schema::hasColumn('subscriptions', 'coupon_granted_months')) {
                $table->dropColumn('coupon_granted_months');
            }
        });

        Schema::table('platform_coupons', function (Blueprint $table) {
            if (Schema::hasColumn('platform_coupons', 'plan_id')) {
                $table->dropConstrainedForeignId('plan_id');
            } elseif (Schema::hasColumn('platform_coupons', 'granted_months')) {
                $table->dropColumn('granted_months');
            }
        });
    }
};