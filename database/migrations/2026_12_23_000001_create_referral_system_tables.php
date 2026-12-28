<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('referral_links')) {
            Schema::create('referral_links', function (Blueprint $table) {
                $table->id();
                $table->string('code', 64)->unique();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('owner_name');
                $table->string('phone')->nullable()->index();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('share_points_reward')->nullable();
                $table->unsignedInteger('signup_points_reward')->nullable();
                $table->unsignedInteger('daily_share_cap')->nullable();
                $table->unsignedBigInteger('total_shares')->default(0);
                $table->unsignedBigInteger('total_signups')->default(0);
                $table->bigInteger('points_balance')->default(0);
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('referral_events')) {
            Schema::create('referral_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('referral_link_id')->constrained('referral_links')->restrictOnDelete();
                $table->string('event_type', 32)->index();
                $table->foreignId('referred_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('visitor_hash')->index();
                $table->string('ip_hash')->nullable();
                $table->string('user_agent_hash')->nullable();
                $table->string('status', 32)->default('pending')->index();
                $table->string('rejection_reason')->nullable();
                $table->json('utm_params')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['referral_link_id', 'event_type', 'created_at'], 'referral_events_link_type_created_idx');
            });
        }

        if (! Schema::hasTable('point_transactions')) {
            Schema::create('point_transactions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('referral_link_id')->constrained('referral_links')->restrictOnDelete();
                $table->foreignId('referral_event_id')->nullable()->constrained('referral_events')->nullOnDelete();
                $table->bigInteger('points');
                $table->string('entry_type', 32)->index();
                $table->string('idempotency_key')->unique();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('note')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'referred_by_link_id')) {
            Schema::table('users', function (Blueprint $table) {
                $column = $table->foreignId('referred_by_link_id')->nullable();

                if (Schema::hasColumn('users', 'referral_code')) {
                    $column->after('referral_code');
                }

                $column->constrained('referral_links')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'referred_by_link_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropConstrainedForeignId('referred_by_link_id');
            });
        }

        Schema::dropIfExists('point_transactions');
        Schema::dropIfExists('referral_events');
        Schema::dropIfExists('referral_links');
    }
};
