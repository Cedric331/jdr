<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * L'effort de reflexion devient un reglage PAR MODELE.
 *
 * Le reglage global (`AI_EFFORT`, high) est le bon pour la narration
 * d'Opus et de Sonnet, mais il fait trop refléchir Haiku 5.5 : 36 s par
 * tour mesurees le 6 decembre 2026, pour un modele choisi precisement
 * parce qu'il est rapide et bon marche. Nul, le champ s'efface derriere
 * le reglage global, comme `mode_reflexion` le fait deja pour la facon
 * d'eteindre la reflexion.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_models', function (Blueprint $table): void {
            $table->string('effort', 16)->nullable()->after('supporte_effort');
        });

        // Haiku 5.5 recoit medium d'office : c'est le modele dont la
        // latence a motive la colonne. Les autres restent sur le global.
        DB::table('ai_models')
            ->where('model_id', 'claude-haiku-5-5')
            ->update(['effort' => 'medium']);
    }

    public function down(): void
    {
        Schema::table('ai_models', function (Blueprint $table): void {
            $table->dropColumn('effort');
        });
    }
};
