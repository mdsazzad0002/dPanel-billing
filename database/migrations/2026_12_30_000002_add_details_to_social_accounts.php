<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the provider said about the person at the last login.
        Schema::table('social_accounts', function (Blueprint $table) {
            $table->string('name')->nullable()->after('provider_id');
            $table->string('email')->nullable()->after('name');
            $table->string('avatar', 2048)->nullable()->after('email');
            $table->string('phone', 20)->nullable()->after('avatar');
            $table->string('gender', 20)->nullable()->after('phone');
            $table->string('country', 2)->nullable()->after('gender');
        });
    }

    public function down(): void
    {
        Schema::table('social_accounts', function (Blueprint $table) {
            $table->dropColumn(['name', 'email', 'avatar', 'phone', 'gender', 'country']);
        });
    }
};
