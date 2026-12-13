<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_chats', function (Blueprint $table) {
            $table->string('avatar_disk', 32)->nullable()->after('display_name');
            $table->string('avatar_path')->nullable()->after('avatar_disk');
            $table->timestampTz('avatar_updated_at')->nullable()->after('avatar_path');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_chats', function (Blueprint $table) {
            $table->dropColumn(['avatar_disk', 'avatar_path', 'avatar_updated_at']);
        });
    }
};
