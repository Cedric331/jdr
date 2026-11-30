<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chronique du monde (regles, section 12).
 *
 * Histoire partagee ENTRE les parties : ce que les anciens personnages ont
 * fait reste vrai pour les suivants. C'est la seule table qui franchit la
 * frontiere d'une campagne, d'ou `campaign_id` en nullOnDelete : une partie
 * supprimee ne doit pas effacer la trace laissee dans le monde.
 *
 * Alimentee a la mort d'un personnage ou en fin de partie, sur confirmation
 * du joueur. Une partie abandonnee sans sauvegarde n'y entre pas.
 *
 * Cout : injectee tres condensee dans le `world_prompt` A LA CREATION d'une
 * partie seulement. Zero token par tour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chronicle_entries', function (Blueprint $table) {
            $table->id();

            $table->foreignId('character_id')->nullable()
                ->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()
                ->constrained()->nullOnDelete();

            $table->string('name');
            $table->string('people')->nullable();
            $table->string('era')->nullable();
            $table->string('rank')->nullable();

            // Quelques lignes : seuls les evenements majeurs entrent ici.
            $table->text('acts');

            $table->enum('fate', ['mort', 'disparu', 'vivant', 'exil'])
                ->default('vivant');

            // Changements apportes a l'histoire officielle de la Terre du
            // Milieu : un seigneur tue plus tot, une alliance inedite.
            $table->text('world_changes')->nullable();

            // Tant que ce n'est pas publie, la chronique n'influence aucune
            // nouvelle partie.
            $table->boolean('published')->default(false);

            $table->timestamps();

            $table->index(['published', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chronicle_entries');
    }
};
