<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Decisão F1 (2026-12-09): vendas sem telefone NÃO entram em
        // after_sale_contacts (customer_id é obrigatório lá). Elas vão
        // para esta tabela separada, consultável no painel, para a equipe
        // saber quem são esses clientes e poder recontatá-los depois.
        // client_name/seller_name são snapshot da própria sales, que já
        // tem esses campos mesmo sem customers correspondente.
        Schema::create('after_sale_unreachable', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->string('client_name')->nullable();
            $table->string('seller_name')->nullable();
            $table->date('sale_date');
            $table->string('product_name')->nullable();
            $table->enum('reason', ['sem_telefone', 'sem_cadastro'])->default('sem_telefone');
            $table->enum('status', ['pendente', 'resolvido', 'ignorado'])->default('pendente');
            $table->timestampTz('resolved_at')->nullable();
            $table->text('resolved_note')->nullable();
            $table->timestampsTz();
            $table->unique('sale_id');
            $table->index(['store_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('after_sale_unreachable');
    }
};
