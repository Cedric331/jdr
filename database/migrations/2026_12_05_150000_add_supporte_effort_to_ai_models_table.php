<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le parametre `effort` n'est pas compris par tous les modeles.
 *
 * Constate sur l'API vivante le 5 decembre 2026 : Haiku 4.5 rejette
 * `output_config.effort` par une 400 (« This model does not support the
 * effort parameter »), et PayloadBuilder l'envoyait sans condition. Tout
 * modele sans effort etait donc incapable de narrer, alors que le registre
 * lui donnait l'usage.
 *
 * Meme lecon que `mode_reflexion` : les dialectes des modeles vivent dans
 * le registre, jamais en dur dans le code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_models', function (Blueprint $table): void {
            $table->boolean('supporte_effort')->default(true)->after('supporte_temperature');
        });

        // Constate contre l'API : Haiku 4.5 refuse le parametre. Le modele
        // d'images ne passe pas par PayloadBuilder, mais le dire reste vrai.
        DB::table('ai_models')
            ->whereIn('model_id', ['claude-haiku-4-5', 'gpt-image-2'])
            ->update(['supporte_effort' => false]);
    }

    public function down(): void
    {
        Schema::table('ai_models', function (Blueprint $table): void {
            $table->dropColumn('supporte_effort');
        });
    }
};
