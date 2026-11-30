<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Debut de la seance en cours.
 *
 * Le plafond « par seance » a besoin d'un point de depart. Sans lui, il se
 * confondrait avec le plafond mensuel des la deuxieme soiree : une partie
 * reprise le lendemain aurait deja consomme son budget.
 *
 * Remis a l'heure quand une partie demarre ou reprend apres une pause.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->timestamp('session_started_at')->nullable()->after('last_played_at');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn('session_started_at');
        });
    }
};
