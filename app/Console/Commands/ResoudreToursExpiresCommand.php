<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AiCallStatus;
use App\Enums\AuthorType;
use App\Enums\CampaignStatus;
use App\Enums\MessageChannel;
use App\Enums\TurnStatus;
use App\Events\MessagePosted;
use App\Jobs\ResoudreTourJob;
use App\Models\AiCall;
use App\Models\Message;
use App\Models\Turn;
use App\Services\Jeu\TurnService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Resout les tours dont le minuteur a expire.
 *
 * Le minuteur part de la premiere validation : un tour ou personne n'a
 * encore joue n'expire jamais, et ne declenche donc aucun appel facture.
 *
 * La commande fait aussi le tour de garde des verrous : un worker tue net
 * (timeout, memoire, redeploiement) ne passe par aucun `catch` ni `failed()`,
 * et laissait le tour en resolution pour toujours, sans aucun remede dans
 * l'interface. Au-dela du timeout du job plus une marge, aucun worker ne
 * peut etre vivant sur ce tour : il passe en echec, et l'hote relance.
 */
class ResoudreToursExpiresCommand extends Command
{
    /**
     * Marge au-dela du timeout du job avant de juger un verrou perime :
     * large, pour qu'aucun worker encore vivant ne puisse etre depossede.
     */
    private const int MARGE_VERROU_SECONDES = 120;

    protected $signature = 'jdr:resoudre-tours-expires';

    protected $description = 'Resout les tours dont le minuteur a expire et rend les verrous perimes';

    public function handle(TurnService $tours): int
    {
        $lances = $this->resoudreLesMinuteursExpires($tours);
        $rendus = $this->rendreLesVerrousPerimes($tours);

        if ($lances > 0) {
            $this->info("{$lances} tour(s) envoyes en resolution.");
        }

        if ($rendus > 0) {
            $this->warn("{$rendus} verrou(s) perime(s) rendu(s) : tours passes en echec.");
        }

        return self::SUCCESS;
    }

    private function resoudreLesMinuteursExpires(TurnService $tours): int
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

        return $lances;
    }

    private function rendreLesVerrousPerimes(TurnService $tours): int
    {
        $seuil = now()->subSeconds(ResoudreTourJob::TIMEOUT + self::MARGE_VERROU_SECONDES);

        // `locked_at` peut etre vide sur un tour verrouille avant que la
        // colonne existe : `updated_at` fait alors foi, le verrou l'ecrit.
        $persistants = Turn::query()
            ->where('status', TurnStatus::EnResolution)
            ->get()
            ->filter(fn (Turn $t) => ($t->locked_at ?? $t->updated_at)->lessThanOrEqualTo($seuil));

        $rendus = 0;

        foreach ($persistants as $tour) {
            if (! $tours->echouerVerrouPerime($tour)) {
                continue;
            }

            $rendus++;

            // L'appel du worker mort reste en « estime » : il fausserait le
            // tableau de bord en silence, et personne ne viendrait le solder.
            AiCall::query()
                ->where('turn_id', $tour->id)
                ->where('status', AiCallStatus::Estime)
                ->update([
                    'status' => AiCallStatus::Erreur->value,
                    'error_payload' => json_encode([
                        'message' => 'Resolution interrompue : verrou de tour perime.',
                    ]),
                ]);

            MessagePosted::dispatch(Message::create([
                'campaign_id' => $tour->campaign_id,
                'turn_id' => $tour->id,
                'author_type' => AuthorType::Systeme,
                'channel' => MessageChannel::Public,
                'content' => "Le MJ n'a pas pu répondre. L'hôte peut relancer la résolution.",
            ]));

            Log::error('Verrou de tour perime rendu', ['tour' => $tour->id]);
        }

        return $rendus;
    }
}
