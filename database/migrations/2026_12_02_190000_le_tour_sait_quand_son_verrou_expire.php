<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deux horodatages qui ferment deux impasses de la resolution.
 *
 * `locked_at` : un worker tue en plein appel (timeout, OOM, redeploiement)
 * laissait le tour en resolution avec son verrou, pour toujours. Personne ne
 * pouvait relancer, seule une requete SQL a la main sortait la table de la.
 * Date le verrou permet au planificateur de reconnaitre un verrou perime et
 * de rendre le tour a l'hote.
 *
 * `budget_refused_at` : un tour refuse faute de budget restait ouvert avec
 * tous ses joueurs valides, et le planificateur le redispatchait chaque
 * minute : un message systeme et une ligne ai_calls refusee a chaque fois,
 * toute la nuit. Le marqueur suspend la relance automatique jusqu'a un geste
 * de l'hote (forcer, ou reprendre la seance).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('turns', function (Blueprint $table) {
            $table->timestamp('locked_at')->nullable()->after('lock_token');
            $table->timestamp('budget_refused_at')->nullable()->after('locked_at');
        });
    }

    public function down(): void
    {
        Schema::table('turns', function (Blueprint $table) {
            $table->dropColumn(['locked_at', 'budget_refused_at']);
        });
    }
};
