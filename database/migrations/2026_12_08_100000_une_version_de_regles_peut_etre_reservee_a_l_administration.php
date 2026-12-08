<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Troisieme etat d'une version de regles : reservee a l'administration.
 *
 * `published_at` nul voulait dire « proposee a personne », l'administrateur
 * compris. Or la Terre du Milieu doit rester jouable par lui seul (decision
 * du 8 decembre 2026, le temps d'etudier la question des droits) : il faut
 * donc pouvoir proposer une version a la creation d'une partie SANS la
 * publier. Les deux dates s'excluent : reserver depublie, publier
 * de-reserve.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rulesets', function (Blueprint $table): void {
            $table->timestamp('reserved_at')->nullable()->after('published_at');
        });
    }

    public function down(): void
    {
        Schema::table('rulesets', function (Blueprint $table): void {
            $table->dropColumn('reserved_at');
        });
    }
};
