<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Une table lancee etait fermee a jamais : une campagne de trois mois qui
 * perdait un joueur ne pouvait pas en accueillir un autre.
 *
 * L'arrivant cree sa fiche pendant que la table joue, et quand elle est
 * prete, le MJ recoit la consigne d'introduire le personnage dans la
 * fiction. Ce marqueur est cette consigne : pose quand la fiche est
 * validee en cours de partie, efface une fois l'arrivee jouee.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table): void {
            $table->timestamp('a_introduire_depuis')->nullable()->after('compact_line');
        });
    }

    public function down(): void
    {
        Schema::table('characters', function (Blueprint $table): void {
            $table->dropColumn('a_introduire_depuis');
        });
    }
};
