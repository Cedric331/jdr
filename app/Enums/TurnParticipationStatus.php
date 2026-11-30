<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Etat d'un joueur dans un tour donne.
 *
 * Seul `EnAttente` bloque la resolution : un joueur qui passe a bien joue son
 * tour, il a simplement choisi de ne rien faire.
 */
enum TurnParticipationStatus: string
{
    case EnAttente = 'en_attente';
    case Valide = 'valide';
    case Passe = 'passe';

    public function bloqueLaResolution(): bool
    {
        return $this === self::EnAttente;
    }

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Valide => 'A validé',
            self::Passe => 'A passé',
        };
    }
}
