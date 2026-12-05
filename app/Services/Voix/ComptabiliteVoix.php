<?php

declare(strict_types=1);

namespace App\Services\Voix;

use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use App\Models\AiCall;
use App\Models\AiPrice;
use App\Models\Campaign;
use Illuminate\Support\Facades\Log;

/**
 * La voix entre dans la comptabilite, au signe pres.
 *
 * Elle etait le seul poste de depense hors `ai_calls` : la rentabilite par
 * client se calculait sans elle, et le plafond mensuel de CostGuard ne la
 * voyait pas. Chaque synthese REUSSIE ecrit une ligne, jamais les relectures
 * du cache disque, qui ne coutent rien : le point d'appel est l'endroit
 * exact ou le fichier vient d'etre fabrique.
 *
 * Les signes vivent dans `recit_signes` : c'est litteralement ce qu'ils
 * sont, le recit lu a voix haute. Le cout est en dollars par million de
 * signes, et un tarif absent se JOURNALISE au lieu de passer pour une
 * synthese gratuite : c'est la lecon des douze images comptees a zero.
 */
class ComptabiliteVoix
{
    public function enregistrer(Campaign $partie, string $texte): void
    {
        $modele = (string) config('jdr.voix.openai.modele', 'gpt-4o-mini-tts');
        $signes = mb_strlen($texte);

        $prix = AiPrice::envigueur('openai', $modele);

        if ($prix === null) {
            Log::warning('Synthese vocale sans tarif : comptee a zero', [
                'modele' => $modele,
                'signes' => $signes,
            ]);
        }

        $cout = $prix === null
            ? 0.0
            : round($signes * (float) $prix->input_usd_per_mtok / 1_000_000, 6);

        AiCall::create([
            'campaign_id' => $partie->id,
            'provider' => 'openai',
            'model' => $modele,
            'purpose' => AiPurpose::Voix,
            'recit_signes' => $signes,
            'estimated_cost_usd' => $cout,
            'cost_usd' => $cout,
            'status' => AiCallStatus::Ok,
        ]);
    }
}
