<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A quoi un modele peut servir.
 *
 * Un modele peut cumuler plusieurs usages : rien n'interdit de faire les
 * resumes avec le modele de narration, c'est seulement plus cher.
 */
enum AiUsage: string
{
    case Narration = 'narration';
    case Resume = 'resume';
    case Image = 'image';

    public function libelle(): string
    {
        return match ($this) {
            self::Narration => 'Narration du MJ',
            self::Resume => 'Résumés et compactage',
            self::Image => 'Images',
        };
    }
}
