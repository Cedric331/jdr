<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Ou en est la fabrication d'une fiche.
 *
 * Distinct de CharacterStatus, qui dit si le personnage est vivant : une
 * fiche peut etre en attente de generation alors que le personnage est,
 * lui, parfaitement vivant.
 */
enum SheetStatus: string
{
    /** Le joueur a decrit son personnage, l'appel n'est pas encore passe. */
    case EnAttente = 'en_attente';

    case Prete = 'prete';

    /** L'appel a echoue ou a ete refuse par le budget : on peut relancer. */
    case Echec = 'echec';

    public function estJouable(): bool
    {
        return $this === self::Prete;
    }

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En cours de création',
            self::Prete => 'Prête',
            self::Echec => 'Échec de génération',
        };
    }
}
