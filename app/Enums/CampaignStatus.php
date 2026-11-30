<?php

declare(strict_types=1);

namespace App\Enums;

enum CampaignStatus: string
{
    /** Creee, pas encore lancee : les fiches ne sont pas toutes pretes. */
    case Brouillon = 'brouillon';

    case EnCours = 'en_cours';

    /** Mise en pause par l'hote : fin de seance. */
    case EnPause = 'en_pause';

    case Terminee = 'terminee';

    public function accepteDesTours(): bool
    {
        return $this === self::EnCours;
    }

    public function libelle(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::EnCours => 'En cours',
            self::EnPause => 'En pause',
            self::Terminee => 'Terminée',
        };
    }
}
