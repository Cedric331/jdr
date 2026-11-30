<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CampaignStatus;
use App\Enums\TurnStatus;
use App\Models\Turn;
use App\Services\Jeu\TurnService;
use Illuminate\Console\Command;

/**
 * Resout les tours dont le minuteur a expire.
 *
 * Le minuteur part de la premiere validation : un tour ou personne n'a
 * encore joue n'expire jamais, et ne declenche donc aucun appel facture.
 */
class ResoudreToursExpiresCommand extends Command
{
    protected $signature = 'jdr:resoudre-tours-expires';

    protected $description = 'Resout les tours dont le minuteur a expire';

    public function handle(TurnService $tours): int
    {
        $candidats = Turn::query()
            ->where('status', TurnStatus::Ouvert)
            ->whereNotNull('first_ready_at')
            ->whereHas('campaign', fn ($q) => $q->where('status', CampaignStatus::EnCours))
            ->with('campaign')
            ->get();

        $lances = 0;

        foreach ($candidats as $tour) {
            if ($tours->resoudreSiNecessaire($tour)) {
                $lances++;
            }
        }

        if ($lances > 0) {
            $this->info("{$lances} tour(s) envoyes en resolution.");
        }

        return self::SUCCESS;
    }
}
