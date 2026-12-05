<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sonnet 5.5 et Haiku 5.5 entrent au registre.
 *
 * Tarifs et capacites verifies contre la doc officielle le 6 decembre 2026
 * (platform.claude.com, pages pricing et models/overview) :
 *
 * - Sonnet 5.5 : 2 $/10 $ par MTok, lecture de cache a 0,05x (0,10 $),
 *   reflexion ADAPTATIVE dont le mode `disabled` est REFUSE (400), effort
 *   par defaut high, contexte 1M, sortie 128k, tokenizer recent.
 * - Haiku 5.5 : tarification PAR LONGUEUR DE PROMPT : 0,10 $/0,50 $ sous
 *   100 000 tokens de prompt, 0,50 $/2,50 $ au-dela. Nos prompts restent
 *   sous 30k grace au compacteur : la ligne d'ai_prices porte le palier
 *   bas, et le jour ou un prompt depasserait 100k, le rapprochement avec
 *   la facture reelle le montrerait. Lecture de cache 0,01 $.
 *
 * Les deux portent le tokenizer recent (~30 % de tokens de plus que
 * Haiku 4.5 pour le meme texte) : la comparaison de cout se fait au tour
 * joue, pas au token.
 *
 * Ils entrent en prescriptif avec plafond de 5 allers-retours, comme leurs
 * aines de gamme ; le banc tranchera s'ils en ont encore besoin.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('ai_models')->insert([
            [
                'provider' => 'anthropic',
                'model_id' => 'claude-sonnet-5-5',
                'label' => 'Claude Sonnet 5.5',
                'usages' => json_encode(['narration', 'resume']),
                'defaut_pour' => null,
                'actif' => true,
                'ordre' => 4,
                'context_window' => 1_000_000,
                'max_output_default' => 2000,
                'min_cacheable_tokens' => 1024,
                'supporte_cache' => true,
                'reflexion_active_par_defaut' => true,
                'supporte_reflexion' => true,
                // `disabled` est refuse par une 400 : adaptive est le seul
                // mode utilisable (avec `between_tools`, a essayer un jour
                // pour couper la reflexion d'ouverture).
                'mode_reflexion' => 'adaptive',
                'supporte_temperature' => false,
                'supporte_effort' => true,
                'prompt_prescriptif' => true,
                'cloture_allegee' => false,
                'allers_retours_max' => 5,
                'notes' => 'Lecture de cache a 0,05x. Refuse thinking disabled.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'provider' => 'anthropic',
                'model_id' => 'claude-haiku-5-5',
                'label' => 'Claude Haiku 5.5',
                'usages' => json_encode(['narration', 'resume']),
                'defaut_pour' => null,
                'actif' => true,
                'ordre' => 6,
                'context_window' => 1_000_000,
                'max_output_default' => 1500,
                'min_cacheable_tokens' => 1024,
                'supporte_cache' => true,
                'reflexion_active_par_defaut' => true,
                'supporte_reflexion' => true,
                'mode_reflexion' => 'adaptive',
                'supporte_temperature' => false,
                'supporte_effort' => true,
                'prompt_prescriptif' => true,
                'cloture_allegee' => true,
                'allers_retours_max' => 5,
                'notes' => 'Tarification par palier : 0,10/0,50 sous 100k tokens de '
                    .'prompt, 0,50/2,50 au-dela. ai_prices porte le palier bas, nos '
                    .'prompts restant sous 30k.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('ai_prices')->insert([
            [
                'provider' => 'anthropic',
                'model' => 'claude-sonnet-5-5',
                'input_usd_per_mtok' => 2.0,
                'output_usd_per_mtok' => 10.0,
                'cache_write_5m_usd_per_mtok' => 2.5,
                'cache_write_1h_usd_per_mtok' => 4.0,
                'cache_read_usd_per_mtok' => 0.10,
                'image_usd_per_unit' => null,
                'batch_multiplier' => 0.50,
                'effective_from' => '2026-12-01',
                'note' => 'Verifie contre la doc officielle le 6 decembre 2026. '
                    .'Lecture de cache a 0,05x du prix d\'entree.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'provider' => 'anthropic',
                'model' => 'claude-haiku-5-5',
                'input_usd_per_mtok' => 0.10,
                'output_usd_per_mtok' => 0.50,
                'cache_write_5m_usd_per_mtok' => 0.125,
                'cache_write_1h_usd_per_mtok' => 0.20,
                'cache_read_usd_per_mtok' => 0.01,
                'image_usd_per_unit' => null,
                'batch_multiplier' => 0.50,
                'effective_from' => '2026-12-01',
                'note' => 'PALIER BAS (prompt sous 100k tokens), verifie le 6 decembre '
                    .'2026. Au-dela de 100k le tarif quintuple : le compacteur nous '
                    .'en tient tres loin, et le rapprochement avec la facture le '
                    .'verifierait.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        DB::table('ai_models')->whereIn('model_id', ['claude-sonnet-5-5', 'claude-haiku-5-5'])->delete();
        DB::table('ai_prices')->whereIn('model', ['claude-sonnet-5-5', 'claude-haiku-5-5'])->delete();
    }
};
