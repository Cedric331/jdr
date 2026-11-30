<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\Ruleset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class CampaignService
{
    public function __construct(
        private readonly TurnService $tours,
    ) {}

    /**
     * Cree une partie et ouvre son premier tour.
     *
     * La partie EPINGLE une version precise des regles. Une evolution
     * ulterieure des regles ne la touchera pas : son hote decidera de
     * monter, entre deux seances.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function creer(User $hote, array $donnees): Campaign
    {
        $ruleset = isset($donnees['ruleset_id'])
            ? Ruleset::query()->whereKey($donnees['ruleset_id'])->whereNotNull('published_at')->first()
            : Ruleset::derniereVersion((string) config('jdr.ruleset_par_defaut'));

        if ($ruleset === null) {
            throw new RuntimeException(
                'Aucun systeme de regles publie. Lancez `php artisan regles:importer`.'
            );
        }

        return DB::transaction(function () use ($hote, $donnees, $ruleset): Campaign {
            $campagne = Campaign::create([
                'title' => $donnees['title'],
                'slug' => $this->slugUnique($donnees['title']),
                'ruleset_id' => $ruleset->id,
                'owner_id' => $hote->id,
                'status' => CampaignStatus::EnCours,
                'world_prompt' => $donnees['world_prompt'] ?? null,
                'settings' => $this->reglages($donnees),
            ]);

            $campagne->members()->attach($hote->id, [
                'role' => CampaignRole::Hote->value,
                'active' => true,
            ]);

            $this->tours->ouvrir($campagne);

            return $campagne->refresh();
        });
    }

    /**
     * Rattache un joueur a une partie et, si un tour est deja ouvert, le
     * place parmi les joueurs attendus.
     */
    public function rejoindre(Campaign $campagne, User $joueur, CampaignRole $role = CampaignRole::Joueur): void
    {
        DB::transaction(function () use ($campagne, $joueur, $role): void {
            if (! $campagne->members()->whereKey($joueur->id)->exists()) {
                $campagne->members()->attach($joueur->id, [
                    'role' => $role->value,
                    'active' => true,
                ]);
            }

            $tour = $campagne->tourCourant();

            if ($tour !== null) {
                $this->tours->synchroniserParticipants($tour);
            }
        });
    }

    /**
     * Ne retient que les reglages connus, et complete avec les defauts.
     *
     * Un reglage inconnu venu du formulaire ne doit pas se retrouver en
     * base : c'est `settings` qui pilote le cout d'un tour.
     *
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function reglages(array $donnees): array
    {
        $fournis = array_intersect_key(
            $donnees['settings'] ?? [],
            Campaign::REGLAGES_PAR_DEFAUT,
        );

        return [...Campaign::REGLAGES_PAR_DEFAUT, ...$fournis];
    }

    private function slugUnique(string $titre): string
    {
        $base = Str::slug($titre) ?: 'partie';
        $slug = $base;
        $suffixe = 2;

        while (Campaign::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffixe}";
            $suffixe++;
        }

        return $slug;
    }
}
