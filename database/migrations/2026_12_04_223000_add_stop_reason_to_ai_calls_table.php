<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pourquoi le modele s'est arrete, et surtout s'il a ete COUPE.
 *
 * Une reponse tronquee par `max_tokens` n'applique aucune cloture : le tour
 * est paye plein tarif et n'avance a rien. Le code le detecte deja et le
 * refuse, mais ne le garde nulle part : rien, dans `ai_calls`, ne permettait
 * de dire si c'etait arrive une fois ou vingt, ni de voir venir un plafond
 * trop bas avant qu'il ne coute une seance.
 *
 * Nullable : les appels anterieurs n'ont pas ete mesures.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_calls', function (Blueprint $table): void {
            $table->string('stop_reason', 32)->nullable()->after('served_model');
        });
    }

    public function down(): void
    {
        Schema::table('ai_calls', function (Blueprint $table): void {
            $table->dropColumn('stop_reason');
        });
    }
};
