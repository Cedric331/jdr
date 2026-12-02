<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * La mort est definitive : pas de resurrection (regles, section 5). Un
 * personnage mort entre dans la Chronique du monde.
 *
 * `Perdu` est l'autre fin sans retour (section 20) : a −10 sur la barre
 * Ombre et Lumiere, le personnage passe au service de l'Ennemi et devient un
 * PNJ. Le joueur en cree un nouveau, et ce destin entre dans la Chronique
 * comme une mort.
 */
enum CharacterStatus: string
{
    case Vivant = 'vivant';
    case Mort = 'mort';
    case Disparu = 'disparu';
    case Exile = 'exile';
    case Perdu = 'perdu';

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
            self::Perdu => 'Perdu dans l\'Ombre',
        };
    }
}
