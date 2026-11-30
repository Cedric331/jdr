<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Une partie.
 *
 * `ruleset_id` epingle une VERSION precise des regles : une evolution des
 * regles ne change rien a une partie en cours tant que l'hote n'a pas
 * explicitement accepte la montee de version.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();

            // Restrict et non cascade : on ne supprime pas une version de
            // regles dont une partie depend encore.
            $table->foreignId('ruleset_id')->constrained()->restrictOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();

            $table->enum('status', ['brouillon', 'en_cours', 'en_pause', 'terminee'])
                ->default('brouillon');

            // Univers et ton. Injecte dans le bloc systeme, apres le
            // core_prompt : stable sur toute la duree de la partie.
            $table->longText('world_prompt')->nullable();

            // Modele, longueur de narration, minuteur, duree du cache,
            // budgets, images. Reglable par partie depuis Filament.
            $table->json('settings');

            $table->timestamp('last_played_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'last_played_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};
