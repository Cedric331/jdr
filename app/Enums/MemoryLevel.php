<?php

declare(strict_types=1);

namespace App\Enums;

enum MemoryLevel: string
{
    case Scene = 'scene';

    /** « L'histoire jusqu'ici » : environ 600 tokens maximum. */
    case Campagne = 'campagne';

    public function libelle(): string
    {
        return match ($this) {
            self::Scene => 'Résumé de scène',
            self::Campagne => 'Résumé de campagne',
        };
    }
}
