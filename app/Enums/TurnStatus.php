<?php

declare(strict_types=1);

namespace App\Enums;

enum TurnStatus: string
{
    /** Les joueurs ecrivent et peuvent encore modifier leurs actions. */
    case Ouvert = 'ouvert';

    /**
     * Le verrou est pris, le job tourne. Aucun autre job ne doit resoudre ce
     * tour : c'est ce qui garantit qu'on ne paie jamais deux fois le meme
     * appel.
     */
    case EnResolution = 'en_resolution';

    case Resolu = 'resolu';

    /** L'appel a echoue ou a ete refuse par CostGuard. */
    case Echoue = 'echoue';

    public function accepteDesActions(): bool
    {
        return $this === self::Ouvert;
    }

    public function libelle(): string
    {
        return match ($this) {
            self::Ouvert => 'Ouvert',
            self::EnResolution => 'En résolution',
            self::Resolu => 'Résolu',
            self::Echoue => 'Échoué',
        };
    }
}
