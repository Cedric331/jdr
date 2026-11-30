<?php

declare(strict_types=1);

namespace App\Enums;

enum CampaignRole: string
{
    /** Regle la partie, force la resolution d'un tour, met en pause. */
    case Hote = 'hote';

    case Joueur = 'joueur';

    public function libelle(): string
    {
        return match ($this) {
            self::Hote => 'Hôte',
            self::Joueur => 'Joueur',
        };
    }
}
