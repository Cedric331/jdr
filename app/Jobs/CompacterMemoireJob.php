<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\Scene;
use App\Services\Gm\MemoryCompactor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Compacte la memoire en arriere-plan.
 *
 * Ce travail ne doit jamais retarder un tour : les joueurs enchainent
 * pendant qu'il tourne. Si le budget le refuse, le jeu continue, le bloc
 * des tours recents restera simplement plus gros au tour suivant.
 */
class CompacterMemoireJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public int $campaignId,
        public ?int $sceneTermineeId = null,
        /**
         * Compacter sans attendre le seuil : c'est ce que promet l'action
         * « Relancer le compactage » de l'administration. Sans ce drapeau,
         * elle annoncait un appel facture puis ne faisait rien sous le
         * seuil, sans un mot.
         */
        public bool $sansSeuil = false,
    ) {}

    public function handle(MemoryCompactor $compacteur): void
    {
        $campagne = Campaign::find($this->campaignId);

        if ($campagne === null) {
            return;
        }

        // Une scene qui s'acheve reconsolide tout : inutile de compacter
        // juste avant, le travail serait fait deux fois.
        if ($this->sceneTermineeId !== null) {
            $scene = Scene::find($this->sceneTermineeId);

            if ($scene !== null) {
                $compacteur->terminerScene($scene);
            }

            return;
        }

        if ($this->sansSeuil || $compacteur->doitCompacter($campagne)) {
            $compacteur->compacter($campagne);
        }
    }
}
