<?php

declare(strict_types=1);

namespace App\Enums;

enum JournalType: string
{
    case Pnj = 'pnj';
    case Lieu = 'lieu';
    case Objet = 'objet';
    case Quete = 'quete';
    case Evenement = 'evenement';
    case Faction = 'faction';

    public function libelle(): string
    {
        return match ($this) {
            self::Pnj => 'PNJ',
            self::Lieu => 'Lieu',
            self::Objet => 'Objet',
            self::Quete => 'Quête',
            self::Evenement => 'Événement',
            self::Faction => 'Faction',
        };
    }
}
