<?php

declare(strict_types=1);

namespace App\Enums;

enum AiCallStatus: string
{
    /** Ecrit par CostGuard AVANT l'appel, avec la seule estimation. */
    case Estime = 'estime';

    case Ok = 'ok';

    /** Plafond atteint : l'appel n'a pas eu lieu, rien n'a ete facture. */
    case Refuse = 'refuse';

    case Erreur = 'erreur';

    public function libelle(): string
    {
        return match ($this) {
            self::Estime => 'Estimé',
            self::Ok => 'Abouti',
            self::Refuse => 'Refusé (plafond)',
            self::Erreur => 'Erreur',
        };
    }
}
