<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->timestampTz('whatsapp_opt_out_at')->nullable()->after('notes');
            $table->string('whatsapp_opt_out_reason')->nullable()->after('whatsapp_opt_out_at');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_opt_out_at', 'whatsapp_opt_out_reason']);
        });
    }
};
