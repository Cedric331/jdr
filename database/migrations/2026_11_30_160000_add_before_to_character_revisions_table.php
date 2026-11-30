<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L'etat d'AVANT, pour que « revenir en arriere » veuille dire quelque chose.
 *
 * `diff` ne contenait que les nouvelles valeurs : on savait qu'un personnage
 * etait passe a 4 PV, pas d'ou il venait. La revision ne permettait donc pas
 * d'annuler quoi que ce soit — seulement de constater.
 *
 * Les revisions anterieures gardent `before` vide : elles restent lisibles,
 * mais ne sont pas annulables. C'est honnete, et sans perte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('character_revisions', function (Blueprint $table) {
            $table->json('before')->nullable()->after('diff');
        });
    }

    public function down(): void
    {
        Schema::table('character_revisions', function (Blueprint $table) {
            $table->dropColumn('before');
        });
    }
};
