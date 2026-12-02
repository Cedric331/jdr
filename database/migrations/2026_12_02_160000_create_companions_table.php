<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compagnons, troupes et montures (regles, section 21).
 *
 * Une table plutot qu'un champ de la fiche, pour trois raisons tirees du
 * document lui-meme. Ils ont des PV qui bougent en combat, donc un etat qui
 * se met a jour seul. Ils peuvent MOURIR, et « un compagnon mort ne revient
 * pas » : il faut pouvoir garder la trace d'un mort sans le laisser dans
 * l'inventaire des vivants. Et une troupe peut n'appartenir a personne en
 * particulier, d'ou un proprietaire facultatif.
 *
 * Leur cout en tokens est le meme que celui du combat : nul tant qu'il n'y
 * en a pas, et c'est le cas le plus frequent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();

            // Facultatif : une dizaine de soldats suit le groupe, pas un
            // personnage. Le cheval d'Elwen, lui, est a Elwen.
            $table->foreignId('character_id')->nullable()
                ->constrained()->nullOnDelete();

            $table->string('name');

            // Compagnon, troupe ou monture : les trois se jouent pareil mais
            // ne se lisent pas pareil sur une fiche.
            $table->enum('kind', ['compagnon', 'troupe', 'monture'])
                ->default('compagnon');

            // « Une Valeur de combat, utilisee comme Force et Dexterite. »
            // Un seul nombre a la place de six caracteristiques : c'est tout
            // le sens de « PNJ simplifie ».
            $table->unsignedTinyInteger('combat_value')->default(10);

            $table->unsignedSmallInteger('hp')->default(10);
            $table->unsignedSmallInteger('hp_max')->default(10);

            $table->string('weapon')->nullable();
            $table->string('armor')->nullable();

            $table->enum('loyalty', [
                'ennemi_jure', 'hostile', 'mefiant', 'neutre', 'amical', 'allie_fidele',
            ])->default('neutre');

            // Une troupe se compte ; un compagnon vaut un.
            $table->unsignedSmallInteger('count')->default(1);

            $table->boolean('alive')->default(true);

            // Ce que le MJ en dit : solde due, fourrage, blessure, promesse.
            $table->string('note')->nullable();

            $table->timestamps();

            $table->index(['campaign_id', 'alive']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companions');
    }
};
