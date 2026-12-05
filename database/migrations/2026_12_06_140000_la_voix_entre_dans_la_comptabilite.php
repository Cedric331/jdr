<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La voix etait le seul poste de depense hors comptabilite.
 *
 * Elle avait son plafond de caracteres, mais aucun cout en base : la
 * rentabilite par client se calculait sans elle, et `depenseMois` de
 * CostGuard l'ignorait. Chaque synthese reussie ecrit desormais une ligne
 * `ai_calls` (objet `voix`, signes dans `recit_signes`, cout calcule), et
 * entre donc dans le plafond mensuel comme le reste.
 *
 * Le tarif est en dollars par MILLION DE SIGNES, porte par la colonne
 * `input_usd_per_mtok` faute de colonne dediee, et la note le dit. La
 * valeur vient de la mesure du projet (7,50 $ pour 500 000 signes par
 * mois, soit 15 $ le million) : c'est une ESTIMATION a confronter a la
 * facture OpenAI, le rapprochement automatique ne couvrant qu'Anthropic.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('ai_prices')->insert([
            'provider' => 'openai',
            'model' => 'gpt-4o-mini-tts',
            'input_usd_per_mtok' => 15.0,
            'output_usd_per_mtok' => 0,
            'cache_write_5m_usd_per_mtok' => 0,
            'cache_write_1h_usd_per_mtok' => 0,
            'cache_read_usd_per_mtok' => 0,
            'image_usd_per_unit' => null,
            'batch_multiplier' => 1.0,
            'effective_from' => '2026-12-01',
            'note' => 'Dollars par MILLION DE SIGNES (pas de tokens). Estimation : '
                .'7,50 $ pour 500 k signes mesures par le projet. A confronter a '
                .'la facture OpenAI, le rapprochement automatique ne couvrant '
                .'qu\'Anthropic.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('ai_prices')->where('provider', 'openai')->where('model', 'gpt-4o-mini-tts')->delete();
    }
};
