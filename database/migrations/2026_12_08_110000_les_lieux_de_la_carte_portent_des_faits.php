<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les points d'information de la carte (demande du 8 decembre 2026).
 *
 * « On m'a annonce qu'un PNJ etait mort dans telle ville ; ca serait bien
 * qu'il y ait un petit point, et au survol, tel PNJ est mort. » Le MJ
 * declare le fait a la cloture (`carte.faits`), le serveur l'attache au
 * lieu, et la modale le montre au survol. Quelques tokens par evenement
 * notable, zero le reste du temps.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('map_places', function (Blueprint $table): void {
            $table->json('notes')->nullable()->after('y');
        });
    }

    public function down(): void
    {
        Schema::table('map_places', function (Blueprint $table): void {
            $table->dropColumn('notes');
        });
    }
};
