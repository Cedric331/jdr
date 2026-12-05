<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Enums\CharacterKind;
use App\Enums\CharacterStatus;
use App\Enums\SheetStatus;
use App\Jobs\CreerFicheJob;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\User;
use App\Systemes\Registre;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Creation et retouche des fiches de personnage.
 *
 * Le point important tient en une phrase : les des sont lances ICI, une
 * seule fois, et jamais plus. Une retouche rejoue l'appel IA avec les memes
 * valeurs. Les regles (section 2) ne prevoient aucune relance, et un joueur
 * qui pourrait redemander une fiche jusqu'a tomber sur de bons scores
 * relancerait, de fait.
 */
class CharacterService
{
    /**
     * Au-dela, le joueur paie des appels pour changer un nom. Il garde la
     * main sur sa fiche par le texte, pas par la repetition.
     */
    public const RETOUCHES_MAX = 3;

    public function __construct(
        private readonly Registre $systemes,
    ) {}

    /**
     * Enregistre la demande d'un joueur et met la generation en file.
     *
     * Aucun appel a l'API ici : on est dans le cycle d'une requete HTTP.
     */
    /**
     * @param  array<string, mixed>  $reponses  Les sept questions des regles
     */
    public function demander(Campaign $campagne, User $joueur, array $reponses): Character
    {
        $reponses = $this->systemes->pourLaPartie($campagne)->nettoyerLesReponses($reponses);

        $personnage = DB::transaction(function () use ($campagne, $joueur, $reponses): Character {
            $existant = $campagne->characters()
                ->where('user_id', $joueur->id)
                ->where('kind', CharacterKind::Pj)
                ->lockForUpdate()
                ->first();

            if ($existant !== null && $existant->estPrete()) {
                throw new RuntimeException(
                    'Ce joueur a deja un personnage. Une fiche prete ne se regenere pas.'
                );
            }

            if ($existant?->sheet_status === SheetStatus::EnAttente) {
                // Deux demandes pendant une generation feraient deux appels
                // payes pour la meme fiche.
                throw new RuntimeException(
                    'Une generation est deja en cours. Attendez la fiche.'
                );
            }

            // Le tirage n'a lieu qu'a la PREMIERE demande. Si une generation
            // a echoue, on relance l'appel sur les memes des, mais la fortune
            // suit le role repondu AUJOURD'HUI : son multiplicateur en vient.
            $systeme = $this->systemes->pourLaPartie($campagne);

            $tirage = $existant?->creation_roll !== null
                ? $systeme->tirageRejoue($existant->creation_roll, $reponses)
                : $systeme->tirageDeDepart($reponses);

            $attributs = [
                // Quand le jeu permet la repartition libre, rien ne part au
                // MJ ici : le joueur voit d'abord ses des, place ses points
                // ou les delegue, et c'est `repartir()` qui met en file. Un
                // renvoi du formulaire efface une repartition anterieure :
                // les reponses ont pu changer, le joueur replace.
                'sheet_status' => $systeme->bornesDeRepartition() !== null
                    ? SheetStatus::Repartition
                    : SheetStatus::EnAttente,
                'creation_answers' => $reponses,
                'creation_brief' => (string) ($reponses['description'] ?? ''),
                'creation_roll' => $tirage,
            ];

            if ($existant !== null) {
                $existant->update($attributs);

                return $existant;
            }

            return $campagne->characters()->create([
                ...$attributs,
                'user_id' => $joueur->id,
                'kind' => CharacterKind::Pj,
                // Provisoire : l'IA donnera le vrai nom. Le joueur ne voit
                // jamais ce libelle, la page affiche l'etat « en cours ».
                'name' => $joueur->name,
                'status' => CharacterStatus::Vivant,
                'sheet' => ['caracteristiques' => []],
            ]);
        });

        if ($personnage->sheet_status === SheetStatus::EnAttente) {
            CreerFicheJob::dispatch($personnage->id);
        }

        return $personnage;
    }

    /**
     * Le joueur a vu ses des : il place ses points, ou les delegue au MJ.
     *
     * C'est ICI que la generation part en file, plus dans `demander()`,
     * pour les jeux a repartition libre. `$placees` est deja validee par le
     * controleur (bornes et capital) ; null veut dire « le MJ placera ».
     *
     * @param  array<string, int>|null  $placees
     */
    public function repartir(Character $personnage, ?array $placees): Character
    {
        if ($personnage->sheet_status !== SheetStatus::Repartition) {
            throw new RuntimeException(
                'Les points de cette fiche ne sont pas en attente de repartition.'
            );
        }

        $reponses = $personnage->creation_answers ?? [];

        if ($placees !== null) {
            $reponses['repartition'] = array_map('intval', $placees);
        } else {
            unset($reponses['repartition']);
        }

        $personnage->update([
            'sheet_status' => SheetStatus::EnAttente,
            'creation_answers' => $reponses,
        ]);

        CreerFicheJob::dispatch($personnage->id);

        return $personnage;
    }

    /**
     * Demande une autre version de la fiche.
     *
     * Memes des, meme fortune : seule l'interpretation change.
     */
    public function retoucher(Character $personnage, ?string $precisions = null): Character
    {
        if ($personnage->creation_attempts >= self::RETOUCHES_MAX) {
            throw new RuntimeException(
                'Nombre de retouches atteint. Demandez a l\'hote de corriger la fiche.'
            );
        }

        if ($personnage->sheet_status === SheetStatus::EnAttente) {
            // Deux retouches pendant une generation feraient deux appels
            // payes pour la meme fiche.
            throw new RuntimeException(
                'Une generation est deja en cours. Attendez la fiche.'
            );
        }

        $reponses = $personnage->creation_answers ?? [];

        if (filled($precisions)) {
            $reponses['precisions'] = trim(
                trim((string) ($reponses['precisions'] ?? ''))."\n".$precisions,
            );
        }

        $personnage->update([
            'sheet_status' => SheetStatus::EnAttente,
            'creation_answers' => $reponses,
            'creation_echanges' => filled($precisions)
                ? [
                    ...$personnage->echangesDeCreation(),
                    ['de' => 'joueur', 'texte' => trim((string) $precisions)],
                ]
                : $personnage->echangesDeCreation(),
            'creation_brief' => filled($precisions)
                ? trim($personnage->creation_brief."\n\nPrecisions : ".$precisions)
                : $personnage->creation_brief,
        ]);

        CreerFicheJob::dispatch($personnage->id);

        return $personnage;
    }

    /**
     * Toutes les fiches des joueurs actifs sont-elles pretes ?
     *
     * C'est la condition pour lancer la partie : ouvrir la scene d'ouverture
     * alors qu'un joueur n'a pas de personnage ferait payer un appel pour un
     * decor dans lequel il n'apparait pas.
     */
    public function toutesPretes(Campaign $campagne): bool
    {
        $joueurs = $campagne->activeMembers()->pluck('users.id');

        if ($joueurs->isEmpty()) {
            return false;
        }

        $pretes = $campagne->playerCharacters()
            ->where('sheet_status', SheetStatus::Prete)
            ->whereIn('user_id', $joueurs)
            ->pluck('user_id');

        return $joueurs->diff($pretes)->isEmpty();
    }

    /**
     * Joueurs qui n'ont pas encore de fiche prete.
     *
     * @return array<int, string>
     */
    public function enAttenteDeFiche(Campaign $campagne): array
    {
        $pretes = $campagne->playerCharacters()
            ->where('sheet_status', SheetStatus::Prete)
            ->pluck('user_id')
            ->all();

        return $campagne->activeMembers()
            ->get(['users.id', 'users.name'])
            ->reject(fn ($u) => in_array($u->id, $pretes, true))
            ->pluck('name')
            ->values()
            ->all();
    }
}
