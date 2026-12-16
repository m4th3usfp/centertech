<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_stickers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_account_id')->constrained()->cascadeOnDelete();
            $table->char('sha256', 64);
            $table->string('storage_disk', 32);
            $table->string('storage_path', 500);
            $table->string('mime_type', 127)->default('image/webp');
            $table->string('filename')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('source', 32)->default('history');
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampsTz();

            $table->unique(['whatsapp_account_id', 'sha256']);
            $table->index(['whatsapp_account_id', 'last_used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_stickers');
    }
};
