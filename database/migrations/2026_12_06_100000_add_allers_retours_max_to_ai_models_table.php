<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le plafond d'allers-retours devient un dialecte du modele.
 *
 * Mesure sur la partie longue du 5 decembre 2026 : sous `tool_choice: any`,
 * Sonnet atteint le plafond de huit allers-retours sur un tour charge, et
 * chaque aller relit tout le prefixe. Un tour a 8 allers coute jusqu'a
 * 0,11 $ quand le meme tour a 2 allers en coute 0,02. Opus, lui, ne
 * depasse jamais 3 : le plafond genereux ne le concerne pas.
 *
 * La cloture est forcee au dernier aller-retour : abaisser le plafond d'un
 * modele bavard ne risque pas un tour muet, il ecourte seulement la
 * fouille avant le recit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_models', function (Blueprint $table): void {
            $table->unsignedTinyInteger('allers_retours_max')->default(8)->after('cloture_allegee');
        });

        DB::table('ai_models')
            ->whereIn('model_id', ['claude-sonnet-5', 'claude-haiku-4-5'])
            ->update(['allers_retours_max' => 5]);
    }

    public function down(): void
    {
        Schema::table('ai_models', function (Blueprint $table): void {
            $table->dropColumn('allers_retours_max');
        });
    }
};
