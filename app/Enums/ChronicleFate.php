<?php

declare(strict_types=1);

namespace App\Enums;

enum ChronicleFate: string
{
    case Mort = 'mort';
    case Disparu = 'disparu';
    case Vivant = 'vivant';
    case Exil = 'exil';

    public function libelle(): string
    {
        return match ($this) {
            self::Mort => 'Mort',
            self::Disparu => 'Disparu',
            self::Vivant => 'Vivant',
            self::Exil => 'En exil',
        };
    }
}
