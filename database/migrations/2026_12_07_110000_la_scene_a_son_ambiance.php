<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L'ambiance sonore de la scene, tenue par le serveur.
 *
 * Une bibliotheque de sons deposee dans un dossier, un catalogue donne au
 * MJ, et il declenche l'ambiance selon la scene : taverne, pluie, combat.
 * L'ecoute reste un choix PAR JOUEUR, jamais imposee.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->string('ambiance', 80)->nullable()->after('temps');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropColumn('ambiance');
        });
    }
};
