<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * De quoi dire a la table ce que le MJ est en train de faire.
 *
 * L'ouverture part en file d'attente : la requete HTTP rend la main tout de
 * suite, et l'ecran n'avait plus aucun moyen de savoir si le travail etait en
 * cours, fini, ou mort. L'hote cliquait « Lancer la partie » et ne voyait
 * rien bouger. Deux colonnes suffisent, et elles survivent a un
 * rechargement : une attente qui disparait au F5 ne rassure personne.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->timestamp('opening_requested_at')->nullable()->after('session_started_at');
            $table->text('opening_error')->nullable()->after('opening_requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropColumn(['opening_requested_at', 'opening_error']);
        });
    }
};
