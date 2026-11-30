<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Joueurs d'une partie.
 *
 * `active` distingue un joueur dont on attend l'action d'un joueur qui a
 * quitte la table : seuls les actifs bloquent la resolution d'un tour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->enum('role', ['hote', 'joueur'])->default('joueur');
            $table->boolean('active')->default(true);
            $table->timestamp('last_seen_at')->nullable();

            $table->timestamps();

            $table->unique(['campaign_id', 'user_id']);
            $table->index(['campaign_id', 'active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_user');
    }
};
