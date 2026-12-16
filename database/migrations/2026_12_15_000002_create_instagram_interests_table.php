<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quem comentou no Instagram da loja (digitado pelo vendedor). Não é cliente nem lead ainda:
        // vira lead quando chama no WhatsApp com o código do link.
        Schema::create('instagram_interests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_offer_id')->nullable()->constrained('store_offers')->nullOnDelete();
            $table->string('username', 64);
            $table->text('comment_text')->nullable();
            $table->string('post_url', 500)->nullable();
            $table->string('status', 16)->default('new');
            $table->text('suggested_message')->nullable();
            $table->string('suggested_by', 16)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('dismissed_at')->nullable();
            $table->foreignId('whatsapp_chat_id')->nullable()->constrained('whatsapp_chats')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['store_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_interests');
    }
};
