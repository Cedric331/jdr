<?php

declare(strict_types=1);

namespace App\Enums;

enum ChronicleFate: string
{
    case Mort = 'mort';
    case Disparu = 'disparu';
    case Vivant = 'vivant';
    case Exil = 'exil';

    /** A −10 sur la barre Ombre et Lumiere : passe a l'Ennemi (section 20). */
    case Perdu = 'perdu';

    public function libelle(): string
    {
        return match ($this) {
            self::Mort => 'Mort',
            self::Disparu => 'Disparu',
            self::Vivant => 'Vivant',
            self::Exil => 'En exil',
            self::Perdu => 'Perdu dans l\'Ombre',
        };
    }
}
