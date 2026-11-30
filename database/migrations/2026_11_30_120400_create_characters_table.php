<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Personnages joueurs et non joueurs.
 *
 * `sheet` est un JSON valide par le schema du systeme de regles. L'IA ne le
 * reecrit jamais en entier : elle envoie des modifications ciblees via
 * `cloturer_tour`, que le serveur valide, applique, et trace dans
 * `character_revisions`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('characters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();

            // Vide pour un PNJ.
            $table->foreignId('user_id')->nullable()
                ->constrained()->nullOnDelete();

            $table->enum('kind', ['pj', 'pnj'])->default('pj');
            $table->string('name');

            $table->json('sheet');

            // Resume d'une ligne injecte a CHAQUE tour, dans le dernier bloc
            // du prompt. Doit rester court : c'est du token plein tarif, non
            // cachable, multiplie par le nombre de personnages presents.
            $table->string('compact_line')->nullable();

            // Description physique stable, utilisee par le module images pour
            // garder une coherence d'une illustration a l'autre. Inutilisee
            // tant que le module est eteint.
            $table->text('appearance')->nullable();

            // La mort est definitive (regles, section 5). Le statut alimente
            // ensuite la Chronique du monde.
            $table->enum('status', ['vivant', 'mort', 'disparu', 'exile'])
                ->default('vivant');

            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(['campaign_id', 'kind']);
            $table->index(['campaign_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('characters');
    }
};
