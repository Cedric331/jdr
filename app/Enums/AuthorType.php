<?php

declare(strict_types=1);

namespace App\Enums;

enum AuthorType: string
{
    case Joueur = 'joueur';
    case Mj = 'mj';

    /** Messages de service : ouverture de scene, jets de des, avertissements. */
    case Systeme = 'systeme';

    public function libelle(): string
    {
        return match ($this) {
            self::Joueur => 'Joueur',
            self::Mj => 'Maître du jeu',
            self::Systeme => 'Système',
        };
    }
}
