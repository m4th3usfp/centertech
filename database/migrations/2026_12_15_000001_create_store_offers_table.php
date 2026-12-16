<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Preço de venda confirmado por uma pessoa: única fonte de preço para legenda, resposta e orçamento.
        Schema::create('store_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('product_name');
            $table->string('storage', 32)->nullable();
            $table->unsignedInteger('price_cents');
            $table->unsignedInteger('compare_at_cents')->nullable();
            $table->unsignedTinyInteger('installment_count')->nullable();
            $table->unsignedInteger('installment_cents')->nullable();
            $table->string('stock_status', 16)->default('unknown');
            $table->string('status', 16)->default('draft');
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('confirmed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->index(['store_id', 'status']);
        });

        Schema::create('store_offer_price_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_offer_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('old_price_cents')->nullable();
            $table->unsignedInteger('new_price_cents');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_offer_price_history');
        Schema::dropIfExists('store_offers');
    }
};
