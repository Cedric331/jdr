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
    /**
     * Les des sont tires, le joueur place ses points, ou les delegue.
     *
     * Rien n'est encore parti au MJ : cet etat ne coute aucun appel, et
     * c'est le seul d'ou le joueur peut encore changer ses reponses.
     */
    case Repartition = 'repartition';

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
            self::Repartition => 'Points à répartir',
            self::EnAttente => 'En cours de création',
            self::Prete => 'Prête',
            self::Echec => 'Échec de génération',
        };
    }
}
