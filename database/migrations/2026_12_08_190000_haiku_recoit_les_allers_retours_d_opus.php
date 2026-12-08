<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Haiku recoit le plafond d'allers-retours d'Opus (decision de Cedric,
 * 8 decembre 2026 : « n'hesite pas a augmenter les vannes pour Haiku »).
 *
 * Le plafond de 5 avait ete pose contre la fouille de Sonnet sous
 * `tool_choice: any`, ou chaque aller relisait tout le prefixe au tarif
 * d'un modele cher. L'economie de Haiku change le calcul : un aller-retour
 * de plus y coute des miettes (prefixe relu au tarif cache de Haiku), et le
 * priver d'une lecture de fiche au moment ou il en a besoin coute plus cher
 * en qualite qu'en tokens. 8 est le plafond du code (MAX_ALLERS_RETOURS) ;
 * la production montre 1,3 aller par tour en usage reel, la marge est une
 * reserve, pas une depense.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('ai_models')
            ->where('model_id', 'claude-haiku-5-5')
            ->update(['allers_retours_max' => 8]);
    }

    public function down(): void
    {
        DB::table('ai_models')
            ->where('model_id', 'claude-haiku-5-5')
            ->update(['allers_retours_max' => 5]);
    }
};
