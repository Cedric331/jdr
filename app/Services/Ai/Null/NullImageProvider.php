<?php

declare(strict_types=1);

namespace App\Services\Ai\Null;

use App\Models\Campaign;
use App\Services\Ai\Contracts\ImageProvider;
use App\Services\Ai\ImageResult;

/**
 * Implementation inerte, liee par defaut.
 *
 * Elle n'appelle rien, ne stocke rien, ne coute rien. Sa seule raison d'etre
 * est que le reste du code puisse dependre de l'interface sans avoir a
 * verifier partout si le module est allume.
 */
class NullImageProvider implements ImageProvider
{
    public function estActif(Campaign $campagne): bool
    {
        return false;
    }

    public function generer(Campaign $campagne, string $prompt, array $options = []): ?ImageResult
    {
        return null;
    }

    public function modele(array $options = []): string
    {
        return 'aucun';
    }
}
