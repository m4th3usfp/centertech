<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Posts recentes das contas do Instagram das lojas (sincronizados pela Graph API).
        // Guarda as contagens e as métricas agregadas devolvidas pela API; a API não lista
        // quem apenas visualizou o post.
        Schema::create('instagram_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('ig_media_id', 64);
            $table->text('caption')->nullable();
            $table->string('media_type', 32)->nullable();
            $table->string('permalink', 500)->nullable();
            $table->timestampTz('posted_at')->nullable();
            $table->unsignedInteger('like_count')->default(0);
            $table->unsignedInteger('comments_count')->default(0);
            $table->unsignedInteger('reach')->nullable();
            $table->unsignedInteger('views')->nullable();
            $table->unsignedInteger('saved')->nullable();
            $table->unsignedInteger('shares')->nullable();
            $table->timestampTz('insights_checked_at')->nullable();
            $table->timestampTz('synced_at')->nullable();
            $table->timestampsTz();

            $table->unique(['store_id', 'ig_media_id']);
            $table->index(['store_id', 'posted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_posts');
    }
};
