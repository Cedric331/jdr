<?php

declare(strict_types=1);

namespace App\Enums;

enum CharacterKind: string
{
    case Pj = 'pj';
    case Pnj = 'pnj';

    public function libelle(): string
    {
        return match ($this) {
            self::Pj => 'Personnage joueur',
            self::Pnj => 'Personnage non joueur',
        };
    }
}
