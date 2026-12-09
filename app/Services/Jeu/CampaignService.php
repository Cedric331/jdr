<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\TurnStatus;
use App\Jobs\ConclurePartieJob;
use App\Jobs\OuvrirSceneJob;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Ruleset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class CampaignService
{
    public function __construct(
        private readonly TurnService $tours,
        private readonly CharacterService $personnages,
        private readonly ChroniqueService $chronique,
        private readonly MessageService $messages,
    ) {}

    /**
     * Cree une partie, en BROUILLON.
     *
     * Aucun tour n'est ouvert et aucune scene n'existe encore : les joueurs
     * doivent d'abord creer leurs personnages. Ouvrir un tour maintenant
     * ferait payer une narration pour une table de fiches vides.
     *
     * La partie EPINGLE une version precise des regles. Une evolution
     * ulterieure des regles ne la touchera pas : son hote decidera de
     * monter, entre deux seances.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function creer(User $hote, array $donnees): Campaign
    {
        $ruleset = $this->reglesPour($hote, $donnees);

        return DB::transaction(function () use ($hote, $donnees, $ruleset): Campaign {
            $campagne = Campaign::create([
                'title' => $donnees['title'],
                'slug' => $this->slugUnique($donnees['title']),
                'ruleset_id' => $ruleset->id,
                'owner_id' => $hote->id,
                'status' => CampaignStatus::Brouillon,
                'world_prompt' => $this->univers($donnees['world_prompt'] ?? null, $ruleset->systeme),
                'settings' => $this->reglages($donnees),
            ]);

            $campagne->members()->attach($hote->id, [
                'role' => CampaignRole::Hote->value,
                'active' => true,
            ]);

            return $campagne->refresh();
        });
    }

    /**
     * La version de regles qu'epingle une partie qui naît.
     *
     * Trois chemins, du plus precis au plus general. Une version nommee
     * l'emporte : c'est le seul moyen de rejouer une ancienne edition. Sinon
     * on prend la derniere publiee du JEU demande, et a defaut celle du jeu
     * par defaut.
     *
     * Le jeu, et pas la lignee : l'hote choisit « D&D 5e », pas
     * « dnd5e-srd v4 ». Le numero de version est une affaire d'import, pas
     * une question a poser a quelqu'un qui veut jouer ce soir.
     *
     * Une version RESERVEE a l'administration n'est servie qu'a un hote
     * admin : pour tout autre compte, elle n'existe pas, et le message ne
     * la distingue pas d'un brouillon, pour ne pas annoncer ce qu'on cache.
     *
     * @param  array<string, mixed>  $donnees
     */
    private function reglesPour(User $hote, array $donnees): Ruleset
    {
        $admin = (bool) $hote->is_admin;

        if (isset($donnees['ruleset_id'])) {
            $version = Ruleset::query()
                ->whereKey($donnees['ruleset_id'])
                ->proposableA($admin)
                ->first();

            if ($version === null) {
                throw new RuntimeException(
                    'Cette version de regles n\'existe pas ou n\'est pas publiee.'
                );
            }

            return $version;
        }

        $systeme = (string) ($donnees['systeme'] ?? config('jdr.systeme_par_defaut', 'terre-du-milieu'));
        $version = Ruleset::derniereVersionDuSysteme($systeme, avecReservees: $admin);

        if ($version === null) {
            throw new RuntimeException(
                "Aucune version de regles publiee pour « {$systeme} ». "
                .'Importez-en une depuis l\'administration.'
            );
        }

        return $version;
    }

    /**
     * Lance la partie : une scene d'ouverture, puis le premier tour.
     *
     * L'appel part en file d'attente. Le statut ne change qu'une fois la
     * scene ecrite : si l'appel echoue, l'hote relance sans que les joueurs
     * se retrouvent devant un tour ouvert sur rien.
     */
    public function lancer(Campaign $campagne): void
    {
        if ($campagne->status !== CampaignStatus::Brouillon) {
            throw new RuntimeException('Cette partie est deja lancee.');
        }

        if (! $this->personnages->toutesPretes($campagne)) {
            $manquants = implode(', ', $this->personnages->enAttenteDeFiche($campagne));

            throw new RuntimeException(
                "Tout le monde n'a pas encore de personnage : {$manquants}."
            );
        }

        // L'appel part en file : la requete rend la main avant que le MJ
        // ait ecrit un mot. Sans cette trace, la salle n'a aucun moyen de
        // distinguer « en cours » de « rien ne s'est passe ».
        $campagne->forceFill([
            'opening_requested_at' => now(),
            'opening_error' => null,
        ])->save();

        OuvrirSceneJob::dispatch($campagne->id);
    }

    /**
     * Met un terme a la partie : le MJ ecrit l'epilogue, puis tout se ferme.
     *
     * L'appel part en file d'attente, comme tous les autres. Le statut ne
     * passe a « terminee » qu'au bout, dans le job : poser la fin ici
     * laisserait une partie close et muette si l'epilogue echouait.
     *
     * @param  string  $motif  Ce qu'on dit au MJ pour qu'il sache quoi clore
     */
    public function terminer(Campaign $campagne, string $motif): void
    {
        if ($campagne->status === CampaignStatus::Terminee) {
            throw new RuntimeException('Cette partie est deja terminee.');
        }

        if ($campagne->status === CampaignStatus::Brouillon) {
            // Rien ne s'est passe : il n'y a pas d'histoire a conclure, et
            // payer un epilogue sur une table vide n'aurait aucun sens.
            $campagne->forceFill(['status' => CampaignStatus::Terminee])->save();

            return;
        }

        // Comme l'ouverture : entre le clic et l'epilogue rendu, il peut
        // s'ecouler une minute, et l'hote doit VOIR que son geste a pris.
        $campagne->forceFill([
            'conclusion_requested_at' => now(),
            'conclusion_error' => null,
        ])->save();

        ConclurePartieJob::dispatch($campagne->id, $motif);
    }

    /**
     * Reprise de seance : le plafond de budget repart a zero.
     *
     * Un tour suspendu par un refus de budget redevient donc eligible a la
     * resolution automatique : la raison du refus vient de disparaitre.
     */
    public function reprendre(Campaign $campagne): void
    {
        $campagne->update([
            'status' => CampaignStatus::EnCours,
            'session_started_at' => now(),
        ]);

        $campagne->turns()
            ->where('status', TurnStatus::Ouvert)
            ->whereNotNull('budget_refused_at')
            ->update(['budget_refused_at' => null]);
    }

    /**
     * Rattache un joueur a une partie et, si un tour est deja ouvert, le
     * place parmi les joueurs attendus.
     */
    public function rejoindre(Campaign $campagne, User $joueur, CampaignRole $role = CampaignRole::Joueur): void
    {
        DB::transaction(function () use ($campagne, $joueur, $role): void {
            if (! $campagne->members()->whereKey($joueur->id)->exists()) {
                // Meme politique que les invitations : seule une histoire
                // CLOSE se refuse. Une table en cours accueille, c'est ce
                // qui permet de remplacer un joueur parti.
                if ($campagne->status === CampaignStatus::Terminee) {
                    throw new RuntimeException(
                        'Cette partie est terminee : son histoire est close.'
                    );
                }

                $campagne->members()->attach($joueur->id, [
                    'role' => $role->value,
                    // En cours de partie, l'arrivant n'est pas encore
                    // attendu : il n'a pas de personnage, et le tour se
                    // bloquerait sur lui. `accueillirEnCours` l'activera
                    // quand sa fiche sera validee.
                    'active' => $campagne->status === CampaignStatus::Brouillon,
                ]);
            }

            $tour = $campagne->tourCourant();

            if ($tour !== null) {
                $this->tours->synchroniserParticipants($tour);
            }
        });
    }

    /**
     * Un arrivant en cours de partie valide sa fiche : il entre en jeu.
     *
     * C'est la seconde moitie du chemin ouvert le 6 decembre 2026 : une
     * table lancee accueille encore. L'arrivant etait membre mais INACTIF,
     * le temps de creer son personnage ; le voici joueur attendu, et le MJ
     * recoit au tour suivant la consigne d'introduire le personnage dans
     * la fiction, par le marqueur `a_introduire_depuis`.
     *
     * Idempotent : un joueur deja actif ne repasse pas par ici.
     */
    public function accueillirEnCours(Campaign $campagne, User $joueur, Character $personnage): void
    {
        if (! in_array($campagne->status, [CampaignStatus::EnCours, CampaignStatus::EnPause], true)) {
            return;
        }

        $membre = $campagne->members()->whereKey($joueur->id)->first();

        if ($membre === null || (bool) $membre->pivot->active) {
            return;
        }

        DB::transaction(function () use ($campagne, $joueur, $personnage): void {
            $campagne->members()->updateExistingPivot($joueur->id, ['active' => true]);

            $personnage->forceFill(['a_introduire_depuis' => now()])->save();

            $tour = $campagne->tourCourant();

            if ($tour !== null) {
                $this->tours->synchroniserParticipants($tour);
            }
        });

        $this->messages->systeme(
            $campagne,
            "{$personnage->name} rejoint la compagnie : le maître du jeu "
            .'l\'introduira dans la scène au prochain tour.',
        );
    }

    /**
     * L'univers de la partie, avec ce que le monde garde des parties passees.
     *
     * La Chronique est recopiee ICI, a la creation, et nulle part ailleurs.
     * Elle rejoint ainsi le bloc systeme, donc le prefixe mis en cache :
     * payee une fois a l'ecriture du cache, zero token par tour. L'injecter
     * a chaque tour en ferait un poste de cout qui grossirait a chaque
     * partie terminee.
     *
     * Elle est ecrite en base plutot que calculee a chaque prompt pour la
     * meme raison qui fait epingler une version de regles : une partie
     * commencee ne doit pas voir son passe changer parce qu'une autre table
     * a fini la sienne entre deux seances.
     */
    private function univers(?string $voulu, string $systeme): ?string
    {
        $morceaux = array_filter([
            trim((string) $voulu),
            // La Chronique du jeu de CETTE partie, et d'aucun autre.
            $this->chronique->extraitPourNouvellePartie($systeme),
        ]);

        return $morceaux === [] ? null : implode("\n\n", $morceaux);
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
