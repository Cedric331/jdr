<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Events\NarrationChunk;

/**
 * Regroupe les morceaux de narration avant de les diffuser.
 *
 * Un evenement par token saturerait Reverb sans rien apporter a la lecture.
 * On envoie par paquets, ce qui reste imperceptible a l'oeil mais divise le
 * nombre de messages WebSocket par vingt.
 *
 * Le streaming ne coute rien de plus cote API : seul le confort de lecture
 * est en jeu.
 */
class TamponDeNarration
{
    private const TAILLE_ENVOI = 180;

    private string $tampon = '';

    public function __construct(
        private readonly int $campaignId,
        private readonly int $turnId,
    ) {}

    public function ajouter(string $morceau): void
    {
        $this->tampon .= $morceau;

        if (mb_strlen($this->tampon) >= self::TAILLE_ENVOI) {
            $this->vider();
        }
    }

    public function terminer(): void
    {
        $this->vider();

        NarrationChunk::dispatch($this->campaignId, $this->turnId, '', termine: true);
    }

    private function vider(): void
    {
        if ($this->tampon === '') {
            return;
        }

        NarrationChunk::dispatch($this->campaignId, $this->turnId, $this->tampon);

        $this->tampon = '';
    }
}
