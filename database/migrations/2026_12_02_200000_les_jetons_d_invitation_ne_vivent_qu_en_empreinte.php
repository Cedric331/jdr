<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Les jetons d'invitation existants passent en empreinte SHA-256.
 *
 * Une invitation plateforme vaut inscription : stocker le jeton en clair
 * livrait des liens d'entree vivants a quiconque lisait la base ou une
 * sauvegarde. Les liens deja envoyes restent valables : la recherche hache
 * ce qu'elle recoit avant de comparer.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('invitations')->update(['token' => DB::raw('SHA2(token, 256)')]);
    }

    public function down(): void
    {
        // Irreversible : une empreinte ne se dehache pas. Les invitations
        // en cours devraient etre refabriquees.
    }
};
