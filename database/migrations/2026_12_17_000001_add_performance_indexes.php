<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            // Relatório do dia: filtra por sent_at entre início e fim do dia.
            $table->index('sent_at');
            // Nota dos leads (últimas recebidas) e busca por direção dentro do chat.
            $table->index(['whatsapp_chat_id', 'direction', 'sent_at']);
        });

        Schema::table('whatsapp_chats', function (Blueprint $table) {
            // Inbox (ignored=false ordenado pelo último contato) e detecção de conversas paradas.
            $table->index(['ignored', 'last_message_at']);
        });

        Schema::table('leads', function (Blueprint $table) {
            // Painel: lista por loja/status ordenada pelo último contato (e visão de dono/admin sem loja).
            $table->index(['store_id', 'status', 'last_contact_at']);
            $table->index(['status', 'last_contact_at']);
            // Substituído pelo índice composto acima (mesmas colunas de prefixo).
            $table->dropIndex(['store_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->index(['store_id', 'status']);
            $table->dropIndex(['status', 'last_contact_at']);
            $table->dropIndex(['store_id', 'status', 'last_contact_at']);
        });

        Schema::table('whatsapp_chats', function (Blueprint $table) {
            $table->dropIndex(['ignored', 'last_message_at']);
        });

        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->dropIndex(['whatsapp_chat_id', 'direction', 'sent_at']);
            $table->dropIndex(['sent_at']);
        });
    }
};
