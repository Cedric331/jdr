<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Faits durables : PNJ, lieux, objets, quetes, evenements, factions.
 *
 * Jamais injectes dans le prompt. L'IA les consulte par l'outil
 * `rechercher_journal`, qui interroge l'index FULLTEXT. C'est ce qui permet
 * a une campagne longue de rester coherente sans payer sa memoire a chaque
 * tour.
 *
 * `meta` porte ce que les regles demandent de suivre : attitude d'un PNJ
 * (section 9), reputation par faction, distance d'un lieu etabli une fois
 * pour toutes (section 15).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('turn_id')->nullable()
                ->constrained()->nullOnDelete();

            $table->enum('type', [
                'pnj', 'lieu', 'objet', 'quete', 'evenement', 'faction',
            ]);

            // Identifiant stable choisi par l'IA, pour qu'une mise a jour
            // retrouve l'entree au lieu d'en creer une seconde.
            $table->string('key');

            $table->string('title');
            $table->longText('content');

            $table->string('status')->nullable();
            $table->json('meta')->nullable();

            $table->timestamps();

            $table->unique(['campaign_id', 'type', 'key']);
            $table->index(['campaign_id', 'type']);
        });

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->fullText(['title', 'content'], 'journal_entries_fulltext');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_entries');
    }
};
