<?php

declare(strict_types=1);

namespace App\Services\Ai\Null;

use App\Services\Ai\Contracts\SpeechProvider;

/**
 * Pas de voix cote serveur.
 *
 * Lie par defaut : le service de synthese vit sous un profil Docker a part,
 * et l'application doit rester entierement utilisable sans lui. Le
 * navigateur prend alors le relais avec ses propres voix.
 */
class NullSpeechProvider implements SpeechProvider
{
    public function estActif(): bool
    {
        return false;
    }

    public function synthetiser(string $texte, ?string $voix = null): ?string
    {
        return null;
    }

    public function voix(): ?string
    {
        return null;
    }

    public function empreinteDeDirection(): string
    {
        return 'nul';
    }

    public function timbreParDefaut(): ?string
    {
        return null;
    }

    public function voixDisponibles(): array
    {
        return [];
    }

    public function format(): string
    {
        return 'wav';
    }

    public function moteur(): string
    {
        return '';
    }
}
