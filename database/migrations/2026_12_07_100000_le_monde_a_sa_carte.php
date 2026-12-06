<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La carte du monde, dessinee par le serveur.
 *
 * Pas une image generee, chere et incoherente d'une fois a l'autre : une
 * carte au trait, dans le style des gravures du jeu, que le serveur
 * dessine depuis ce que la table a DECOUVERT. Les lieux naissent du
 * journal et de la cloture, les routes sont declarees par le MJ en
 * quelques tokens, et la position de chaque personnage s'y voit.
 *
 * Les coordonnees sont calculees ICI, par le serveur, une fois pour
 * toutes : une carte dont les lieux bougeraient d'une seance a l'autre ne
 * serait pas une carte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('map_places', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            // Le nom normalise (minuscules, sans accents) : c'est lui qui
            // rend la creation idempotente quand le MJ ecrit « Erebor »
            // puis « erebor ».
            $table->string('cle', 120);
            // En centiemes de la toile (0-100 sur x, 0-75 sur y).
            $table->decimal('x', 5, 2);
            $table->decimal('y', 5, 2);
            $table->timestamps();

            $table->unique(['campaign_id', 'cle']);
        });

        Schema::create('map_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('place_a_id')->constrained('map_places')->cascadeOnDelete();
            $table->foreignId('place_b_id')->constrained('map_places')->cascadeOnDelete();
            $table->timestamps();

            // a < b, impose par le service : une route n'a pas de sens.
            $table->unique(['campaign_id', 'place_a_id', 'place_b_id']);
        });

        Schema::table('characters', function (Blueprint $table): void {
            $table->foreignId('map_place_id')
                ->nullable()
                ->after('a_introduire_depuis')
                ->constrained('map_places')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('characters', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('map_place_id');
        });

        Schema::dropIfExists('map_links');
        Schema::dropIfExists('map_places');
    }
};
