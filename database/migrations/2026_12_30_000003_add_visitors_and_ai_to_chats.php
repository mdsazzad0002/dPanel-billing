<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            $table->string('ip', 45)->nullable()->after('email')->index();
            $table->char('country', 2)->nullable()->after('ip')->index();
            $table->string('device', 10)->nullable()->after('country');
            $table->string('browser', 20)->nullable()->after('device');
            $table->string('platform', 20)->nullable()->after('browser');
            $table->string('page')->nullable()->after('platform');
            $table->string('referrer', 100)->nullable()->after('page');
            // A person took over, or has to: the AI keeps quiet until the chat is closed.
            $table->boolean('needs_human')->default(false)->after('status');
            $table->index('created_at');
        });
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->boolean('is_ai')->default(false)->after('is_staff');
            $table->index(['is_ai', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropIndex(['is_ai', 'created_at']);
            $table->dropColumn('is_ai');
        });
        Schema::table('chats', function (Blueprint $table) {
            $table->dropIndex(['ip']);
            $table->dropIndex(['country']);
            $table->dropIndex(['created_at']);
            $table->dropColumn(['ip', 'country', 'device', 'browser', 'platform', 'page', 'referrer', 'needs_human']);
        });
    }
};
