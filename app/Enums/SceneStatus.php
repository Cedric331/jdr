<?php

declare(strict_types=1);

namespace App\Enums;

enum SceneStatus: string
{
    case AVenir = 'a_venir';
    case EnCours = 'en_cours';

    /** Declenche la reconsolidation des resumes. */
    case Terminee = 'terminee';

    public function libelle(): string
    {
        return match ($this) {
            self::AVenir => 'À venir',
            self::EnCours => 'En cours',
            self::Terminee => 'Terminée',
        };
    }
}
