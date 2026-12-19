<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'fcm_token')) {
                $table->text('fcm_token')->nullable()->after('active');
            }

            if (! Schema::hasColumn('users', 'device_id')) {
                $table->string('device_id')->nullable()->after('fcm_token');
            }
        });
    }

    public function down(): void
    {
        // Keep the columns; they are required for push delivery.
    }
};
