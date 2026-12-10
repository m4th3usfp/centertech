<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('after_sale_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('whatsapp_chat_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('status', [
                'candidate', 'draft_ready', 'approved', 'sent',
                'replied', 'handed_off', 'closed', 'dismissed',
            ])->default('candidate');
            $table->enum('classification', [
                'SATISFEITO', 'DUVIDA', 'RECLAMACAO', 'GARANTIA',
                'INTERESSE_COMPRA', 'SEM_INTERESSE', 'ATENDIMENTO_HUMANO',
                'ENCERRADO', 'ENCERRADO_SEM_RESPOSTA',
            ])->nullable();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->text('suggested_message')->nullable();
            $table->text('handoff_reason')->nullable();
            $table->text('handoff_summary')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('first_sent_at')->nullable();
            $table->timestampTz('followup_sent_at')->nullable();
            $table->timestampTz('replied_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('dismissed_at')->nullable();
            $table->timestampsTz();
            // Trava física contra mensagem duplicada (Etapa 2, regra 2):
            // uma venda só tem um contato de pós-venda; o follow-up D+5
            // atualiza esta mesma linha, não cria outra.
            $table->unique('sale_id');
            $table->index(['store_id', 'status']);
            $table->index(['status', 'classification']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('after_sale_contacts');
    }
};
