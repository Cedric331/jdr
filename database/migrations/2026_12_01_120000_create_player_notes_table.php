<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le carnet d'un joueur, pour une partie.
 *
 * Ce que chacun griffonne pendant une seance : le nom d'un aubergiste, une
 * piste, un soupcon. Rien de tout cela n'est du jeu : c'est une memoire
 * PERSONNELLE, et elle n'est partagee avec personne, pas meme avec le MJ.
 *
 * **Jamais envoye a l'IA**, au meme titre que le canal hors-jeu : ce texte
 * n'est charge nulle part dans `ContextBuilder`. Un joueur doit pouvoir y
 * ecrire « je crois que le forgeron ment » sans que le MJ l'apprenne.
 *
 * Une ligne par joueur et par partie : le carnet n'a pas d'historique, il
 * se reecrit. C'est un brouillon, pas un journal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('player_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->longText('content')->nullable();

            $table->timestamps();

            $table->unique(['campaign_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('player_notes');
    }
};
