<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Uma conversa do assistente (o drawer do canto da tela): agrupa as perguntas
        // e respostas em turnos, para o agente lembrar do assunto anterior.
        Schema::create('agent_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'id']);
        });

        Schema::table('agent_runs', function (Blueprint $table) {
            // Nullable: as perguntas antigas (página do assistente) continuam válidas sem conversa.
            $table->foreignId('conversation_id')->nullable()->after('user_id')
                ->constrained('agent_conversations')->nullOnDelete();
            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('agent_runs', function (Blueprint $table) {
            $table->dropForeign(['conversation_id']);
            $table->dropIndex(['conversation_id', 'id']);
            $table->dropColumn('conversation_id');
        });

        Schema::dropIfExists('agent_conversations');
    }
};
