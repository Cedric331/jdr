<?php

declare(strict_types=1);

namespace App\Services\Ai\Null;

use App\Services\Ai\Contracts\TranscriptionProvider;

/**
 * Implementation inerte, liee par defaut.
 *
 * La dictee se fait entierement dans le navigateur : rien n'a besoin
 * d'arriver jusqu'ici, et donc rien n'est facture.
 */
class NullTranscriptionProvider implements TranscriptionProvider
{
    public function estActif(): bool
    {
        return false;
    }

    public function transcrire(string $cheminAudio, string $langue = 'fr'): ?string
    {
        return null;
    }
}
