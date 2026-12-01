<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ce que le SERVEUR tient de la partie, et que le MJ n'a plus a se rappeler.
 *
 * Deux choses se perdaient dans la prose : l'etat d'un combat et la date du
 * jour. Le MJ les reecrivait a chaque tour, parfois differemment, et la
 * table n'avait aucun moyen de trancher. Les tenir ici les rend verifiables
 * et affichables, comme les des le sont deja.
 *
 * Ces colonnes ne sont PAS des reglages : elles changent en cours de jeu, a
 * chaque cloture de tour. Les ranger dans `settings` aurait melange ce qui
 * se regle une fois et ce qui bouge tout le temps.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            // Ordre d'initiative, adversaires et leurs PV connus. Vide hors
            // combat, et c'est le cas le plus frequent : rien ne doit etre
            // injecte dans le prompt tant qu'on ne se bat pas.
            $table->json('combat')->nullable()->after('settings');

            // Date de jeu, moment de la journee, jours ecoules. La section 15
            // des regles fait decompter les jours et les rations ; sans
            // pendule, c'est au MJ de s'en souvenir d'un tour sur l'autre.
            $table->json('temps')->nullable()->after('combat');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn(['combat', 'temps']);
        });
    }
};
