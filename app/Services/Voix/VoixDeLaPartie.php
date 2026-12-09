<?php

declare(strict_types=1);

namespace App\Services\Voix;

use App\Models\Campaign;
use App\Services\Ai\Contracts\SpeechProvider;
use App\Services\Ai\Null\NullSpeechProvider;
use App\Services\Ai\Piper\PiperSpeechProvider;

/**
 * La voix qui parle pour UNE partie.
 *
 * Le fournisseur global dit ce que le serveur SAIT faire ; l'hote, lui, dit
 * ce que sa table VEUT. Une voix payante coupee dans les reglages de la
 * partie retombe sur la marche gratuite, exactement comme si elle n'existait
 * pas : la salle, l'audio et le panneau de reglages passent tous par ici,
 * sinon l'un promettrait ce que l'autre refuse.
 *
 * C'est aussi la couture prevue pour demain : le jour ou chaque hote portera
 * sa propre cle et son propre credit, c'est ici que la partie choisira son
 * fournisseur, sans toucher au reste.
 */
class VoixDeLaPartie
{
    public function pour(Campaign $partie): SpeechProvider
    {
        $voix = app(SpeechProvider::class);

        if ($voix->moteur() === 'openai' && ! $this->voixPayantePermise($partie)) {
            $url = config('jdr.voix.url');

            return is_string($url) && $url !== ''
                ? new PiperSpeechProvider
                : new NullSpeechProvider;
        }

        return $voix;
    }

    /**
     * La voix payante est reservee aux tables d'un hote administrateur
     * (decisions des 7 et 9 decembre 2026) : une seance lue par OpenAI
     * coute ~0,80 $, trois fois le prix du MJ en Haiku, et incluse dans
     * un abonnement elle mangerait la marge sur ce seul poste. Les autres
     * tables gardent Piper, la marche gratuite.
     */
    private function voixPayantePermise(Campaign $partie): bool
    {
        return ($partie->owner?->is_admin ?? false)
            && $partie->voixOpenAiActivee();
    }
}
