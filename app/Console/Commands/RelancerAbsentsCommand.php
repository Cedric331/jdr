<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CampaignStatus;
use App\Enums\TurnParticipationStatus;
use App\Enums\TurnStatus;
use App\Mail\TableVousAttend;
use App\Models\Turn;
use App\Services\Jeu\PreferencesDeNotification;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * La relance douce qui fait vivre une campagne entre les seances.
 *
 * Le tour de table est l'architecture parfaite du jeu LENT : chacun joue
 * quand il peut, le MJ resout quand tout le monde a parle. Mais celui qui
 * retient la table ne le sait souvent pas. Au bout de vingt-quatre heures
 * de tour ouvert, chaque joueur encore attendu recoit UN courriel, jamais
 * deux pour le meme tour.
 *
 * C'est le scheduler qui travaille, pas l'API : pas un token.
 */
class RelancerAbsentsCommand extends Command
{
    protected $signature = 'jdr:relancer-absents';

    protected $description = 'Previent par courriel les joueurs qu un tour ouvert attend depuis trop longtemps';

    public function handle(): int
    {
        $seuil = now()->subHours(max(1, (int) config('jdr.relance_heures', 24)));

        $tours = Turn::query()
            ->where('status', TurnStatus::Ouvert)
            ->where('opened_at', '<=', $seuil)
            // Une partie en pause n'attend personne : la relance ne
            // concerne que les tables dont le recit est suspendu a un
            // joueur, pas celles qui ont referme la seance.
            ->whereHas('campaign', fn ($q) => $q
                ->where('status', CampaignStatus::EnCours)
                ->whereNull('pending_deletion_at'))
            ->with('campaign')
            ->get();

        $envoyees = 0;
        $preferences = app(PreferencesDeNotification::class);

        foreach ($tours as $tour) {
            $prets = $tour->participants()
                ->wherePivot('status', '!=', TurnParticipationStatus::EnAttente->value)
                ->count();

            $absents = $tour->enAttente()
                ->wherePivotNull('relance_envoyee_at')
                ->get();

            foreach ($absents as $joueur) {
                // Un joueur qui a coupe les relances n'est PAS marque :
                // s'il les rallume, le tour en cours doit pouvoir le
                // rappeler comme les autres.
                if (! $preferences->veut($joueur, 'relance', $tour->campaign)) {
                    continue;
                }

                Mail::to($joueur)->queue(new TableVousAttend(
                    titre: $tour->campaign->title,
                    prenom: $joueur->name,
                    // DIFF_ABSOLUTE : « 1 jour », pas « il y a 1 jour »,
                    // la phrase du courriel dit deja « depuis ».
                    depuis: $tour->opened_at?->diffForHumans([
                        'syntax' => CarbonInterface::DIFF_ABSOLUTE,
                    ]) ?? 'plus d\'un jour',
                    lienPartie: route('parties.show', $tour->campaign->slug),
                    dejaPrets: $prets,
                ));

                // Marque AVANT que la file ne parte : une relance par
                // joueur et par tour, c'est cet horodatage qui le tient.
                $tour->participants()->updateExistingPivot($joueur->id, [
                    'relance_envoyee_at' => now(),
                ]);

                $envoyees++;
            }
        }

        $this->info($envoyees === 0
            ? 'Personne a relancer.'
            : "{$envoyees} relance(s) envoyee(s).");

        return self::SUCCESS;
    }
}
