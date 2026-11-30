<?php

declare(strict_types=1);

namespace App\Enums;

enum ImageStatus: string
{
    case EnAttente = 'en_attente';
    case Generee = 'generee';
    case Echouee = 'echouee';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Generee => 'Générée',
            self::Echouee => 'Échouée',
        };
    }
}
