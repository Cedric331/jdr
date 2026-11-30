<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * La mort est definitive : pas de resurrection (regles, section 5). Un
 * personnage mort entre dans la Chronique du monde.
 */
enum CharacterStatus: string
{
    case Vivant = 'vivant';
    case Mort = 'mort';
    case Disparu = 'disparu';
    case Exile = 'exile';

    public function peutAgir(): bool
    {
        return $this === self::Vivant;
    }

    public function libelle(): string
    {
        return match ($this) {
            self::Vivant => 'Vivant',
            self::Mort => 'Mort',
            self::Disparu => 'Disparu',
            self::Exile => 'En exil',
        };
    }
}
