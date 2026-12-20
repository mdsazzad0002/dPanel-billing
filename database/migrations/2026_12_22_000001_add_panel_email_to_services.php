<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // dPanel has one account for each email, so a second one on the same server needs another email.
        Schema::table('services', fn (Blueprint $table) => $table->string('panel_email')->nullable()->after('panel_user_id'));
    }

    public function down(): void
    {
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('panel_email'));
    }
};
