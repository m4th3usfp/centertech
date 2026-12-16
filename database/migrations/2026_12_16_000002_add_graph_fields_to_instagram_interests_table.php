<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instagram_interests', function (Blueprint $table) {
            $table->string('kind', 16)->default('comment')->after('store_offer_id');
            $table->string('source', 16)->default('manual')->after('kind');
            $table->foreignId('instagram_post_id')->nullable()->after('source')->constrained('instagram_posts')->nullOnDelete();
            $table->string('ig_interaction_id', 128)->nullable()->after('instagram_post_id');
            $table->timestampTz('occurred_at')->nullable()->after('ig_interaction_id');
            $table->text('profile_note')->nullable()->after('occurred_at');

            // Evita duplicar a mesma pessoa no mesmo post (comentário ou curtida). No MariaDB
            // vários NULL são permitidos, então os registros manuais (sem post) seguem livres.
            $table->unique(['store_id', 'kind', 'username', 'instagram_post_id'], 'instagram_interests_dedup_unique');
        });
    }

    public function down(): void
    {
        Schema::table('instagram_interests', function (Blueprint $table) {
            $table->dropUnique('instagram_interests_dedup_unique');
            $table->dropConstrainedForeignId('instagram_post_id');
            $table->dropColumn(['kind', 'source', 'ig_interaction_id', 'occurred_at', 'profile_note']);
        });
    }
};
