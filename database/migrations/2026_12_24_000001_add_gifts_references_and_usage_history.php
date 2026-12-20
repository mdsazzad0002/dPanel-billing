<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Bought for somebody else. Their account is made, if needed, when it is paid.
            $table->string('gift_name')->nullable();
            $table->string('gift_email')->nullable()->index();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('referral_code', 12)->nullable()->unique();
            $table->foreignId('referred_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('service_usage_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedBigInteger('disk_mb')->nullable();
            // Since the first of the month.
            $table->unsignedBigInteger('bandwidth_mb')->nullable();
            $table->unique(['service_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_usage_days');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referred_by');
            $table->dropUnique(['referral_code']);
            $table->dropColumn('referral_code');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['gift_email']);
            $table->dropColumn(['gift_name', 'gift_email']);
        });
    }
};
