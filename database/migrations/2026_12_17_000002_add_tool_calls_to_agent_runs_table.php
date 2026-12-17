<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_runs', function (Blueprint $table) {
            // Auditoria do que o assistente consultou/propôs em cada pergunta (nomes das ferramentas e se deram erro).
            $table->jsonb('tool_calls')->nullable()->after('answer');
        });
    }

    public function down(): void
    {
        Schema::table('agent_runs', function (Blueprint $table) {
            $table->dropColumn('tool_calls');
        });
    }
};
