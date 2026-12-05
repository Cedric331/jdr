<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Combien de requetes HTTP un tour a reellement coute.
 *
 * CostGuard en ESTIME quatre par tour (`jdr.prompt.allers_retours_estimes`),
 * valeur observee une fois sur une vraie partie, mais rien ne la verifiait
 * ensuite : chaque lecture d'outil relit tout le prefixe en cache, et une
 * estimation fausse rend le garde-fou aveugle dans le sens qui coute.
 *
 * La colonne enregistre le compte reel, aller par aller, pour confronter
 * l'estimation a la mesure apres chaque seance (`jdr:diagnostic`).
 *
 * Nullable a dessein : les appels anterieurs n'ont pas ete comptes, et le
 * faux fournisseur ne compte pas. Un zero se lirait comme un tour gratuit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_calls', function (Blueprint $table): void {
            $table->unsignedTinyInteger('allers_retours')->nullable()->after('outils_signes');
        });
    }

    public function down(): void
    {
        Schema::table('ai_calls', function (Blueprint $table): void {
            $table->dropColumn('allers_retours');
        });
    }
};
