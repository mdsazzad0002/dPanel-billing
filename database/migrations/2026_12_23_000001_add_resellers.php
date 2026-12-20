<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Percent off every plan. Null: not a reseller.
            $table->unsignedTinyInteger('reseller_discount')->nullable();
            // The reseller who brought this customer.
            $table->foreignId('reseller_id')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('services', function (Blueprint $table) {
            // Who pays for it, when that is not the customer.
            $table->foreignId('reseller_id')->nullable()->after('user_id')->constrained('users')->restrictOnDelete();
            // What the customer pays the reseller each cycle.
            $table->unsignedBigInteger('resale_amount')->nullable()->after('amount');
        });
        Schema::table('orders', function (Blueprint $table) {
            // Ordered by a reseller for this customer.
            $table->foreignId('customer_id')->nullable()->after('user_id')->constrained('users')->restrictOnDelete();
        });
        Schema::table('order_items', fn (Blueprint $table) => $table->unsignedBigInteger('resale_amount')->nullable()->after('amount'));
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('resale_amount'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('customer_id'));
        Schema::table('services', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reseller_id');
            $table->dropColumn('resale_amount');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reseller_id');
            $table->dropColumn('reseller_discount');
        });
    }
};
