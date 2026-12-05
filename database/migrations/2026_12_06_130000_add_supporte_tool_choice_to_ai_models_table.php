<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La generation 5.5 refuse `tool_choice` force.
 *
 * Constate contre l'API vivante le 6 decembre 2026 sur Sonnet 5.5 :
 * « tool_choice: type "tool" and "any" are not supported for this model »,
 * une 400 avant le premier token. Le verrou de cloture garanti n'existe
 * donc pas sur ces modeles ; leur reflexion adaptative, toujours active,
 * est censee tenir la discipline d'outils que la reflexion coupee de
 * Sonnet 5 perdait, et le banc le verifie.
 *
 * Meme lecon que `mode_reflexion` et `supporte_effort` : le dialecte vit
 * au registre, jamais en dur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_models', function (Blueprint $table): void {
            $table->boolean('supporte_tool_choice')->default(true)->after('supporte_effort');
        });

        DB::table('ai_models')
            ->whereIn('model_id', ['claude-sonnet-5-5', 'claude-haiku-5-5'])
            ->update(['supporte_tool_choice' => false]);
    }

    public function down(): void
    {
        Schema::table('ai_models', function (Blueprint $table): void {
            $table->dropColumn('supporte_tool_choice');
        });
    }
};
