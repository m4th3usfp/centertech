<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // A inbox passou a espelhar também os grupos. A migration antiga marcava todo grupo
        // como ignorado por padrão; reativa uma vez para os grupos existentes aparecerem.
        DB::table('whatsapp_chats')->where('kind', 'group')->update(['ignored' => false]);
    }

    public function down(): void
    {
        // Sem volta: não dá pra distinguir o que era ignorado de propósito.
    }
};
