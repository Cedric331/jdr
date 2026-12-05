<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La generation 5.5 devient le defaut, decision validee le 6 decembre 2026.
 *
 * Le banc contre la vraie API l'a montre : Sonnet 5.5 tient la discipline
 * d'Opus (objets inventes refuses, pendule tenue) pour un tiers du prix, et
 * Haiku 5.5 fait des resumes fideles pour des miettes. Sonnet 5.5 prend
 * donc la narration, qui couvre aussi la creation de fiche, l'ouverture et
 * l'epilogue (tous resolus par `modeleNarration()`), et Haiku 5.5 prend
 * les resumes, compactage et recapitulatif compris.
 *
 * Une migration et non un clic Filament : la bascule doit etre la meme en
 * local et en production, datee et reversible. Les parties existantes qui
 * epinglent un modele par leurs reglages ne sont pas touchees : ceci ne
 * change que le defaut.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('ai_models')->where('model_id', 'claude-opus-5-5')
            ->update(['defaut_pour' => null]);
        DB::table('ai_models')->where('model_id', 'claude-haiku-4-5')
            ->update(['defaut_pour' => null]);

        DB::table('ai_models')->where('model_id', 'claude-sonnet-5-5')
            ->update(['defaut_pour' => json_encode(['narration'])]);
        DB::table('ai_models')->where('model_id', 'claude-haiku-5-5')
            ->update(['defaut_pour' => json_encode(['resume'])]);
    }

    public function down(): void
    {
        DB::table('ai_models')->where('model_id', 'claude-sonnet-5-5')
            ->update(['defaut_pour' => null]);
        DB::table('ai_models')->where('model_id', 'claude-haiku-5-5')
            ->update(['defaut_pour' => null]);

        DB::table('ai_models')->where('model_id', 'claude-opus-5-5')
            ->update(['defaut_pour' => json_encode(['narration'])]);
        DB::table('ai_models')->where('model_id', 'claude-haiku-4-5')
            ->update(['defaut_pour' => json_encode(['resume'])]);
    }
};
