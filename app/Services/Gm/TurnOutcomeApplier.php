<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Enums\AuthorType;
use App\Enums\CharacterStatus;
use App\Enums\ChronicleFate;
use App\Enums\JournalType;
use App\Enums\MessageChannel;
use App\Enums\SceneStatus;
use App\Enums\SheetStatus;
use App\Events\CharacterUpdated;
use App\Events\EtatDeJeuMisAJour;
use App\Events\PrivateMessage;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\ChronicleEntry;
use App\Models\JournalEntry;
use App\Models\Message;
use App\Models\Turn;
use App\Models\User;
use App\Services\Jeu\ImageService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applique la sortie `cloturer_tour`.
 *
 * TOUT ce qui vient de l'IA est verifie ici avant d'etre ecrit : existence
 * du personnage, bornes des PV, type d'entree de journal. Un changement
 * invalide est rejete et journalise, jamais applique a moitie.
 *
 * Le serveur n'a pas besoin de rappeler l'IA pour cela : c'est ce qui fait
 * tenir un tour en un seul appel.
 */
class TurnOutcomeApplier
{
    /**
     * Personnages joueurs morts pendant CE tour.
     *
     * Releves pendant la transaction, lus apres : la fin d'une partie se
     * decide sur l'etat de la table une fois tout applique, pas au milieu.
     *
     * @var array<int, string>
     */
    private array $mortsDuTour = [];

    public function __construct(
        private readonly CompactLineBuilder $lignesCompactes,
        private readonly ImageService $images,
    ) {}

    /**
     * @param  array<string, mixed>  $cloture
     * @return array{applique: array<string, int>, rejete: array<int, string>, scene_terminee: int|null, conclusion: string|null}
     */
    public function appliquer(Turn $tour, array $cloture): array
    {
        $campagne = $tour->campaign;
        $rejets = [];
        $sceneTerminee = null;
        $etatChange = false;
        $this->mortsDuTour = [];
        $compteurs = [
            'messages_prives' => 0,
            'personnages' => 0,
            'journal' => 0,
        ];

        DB::transaction(function () use ($tour, $campagne, $cloture, &$rejets, &$compteurs, &$sceneTerminee, &$etatChange): void {
            $compteurs['messages_prives'] = $this->messagesPrives(
                $tour, $campagne, $cloture['messages_prives'] ?? [], $rejets,
            );

            $compteurs['personnages'] = $this->modificationsPersonnages(
                $tour, $campagne, $cloture['modifications_personnages'] ?? [], $rejets,
            );

            $compteurs['journal'] = $this->journal(
                $tour, $campagne, $cloture['journal'] ?? [], $rejets,
            );

            if (($cloture['fin_de_scene'] ?? false) === true) {
                $sceneTerminee = $this->terminerLaScene($tour);
            }

            $etatChange = $this->etatDeJeu($campagne, $cloture, $sceneTerminee !== null);

            // Le champ n'existe dans le schema que si le module est allume :
            // s'il arrive quand meme, le service le refusera.
            if (filled($cloture['demande_image'] ?? null)) {
                $this->images->demander(
                    campagne: $campagne,
                    prompt: (string) $cloture['demande_image'],
                    tour: $tour,
                );
            }
        });

        if ($etatChange) {
            // Le combat et la date ne sont pas des messages : ils remplacent
            // ce qui etait affiche au lieu de s'empiler dans le fil.
            EtatDeJeuMisAJour::dispatch($campagne->fresh());
        }

        if ($rejets !== []) {
            // Un rejet n'arrete pas le tour, mais il doit se voir : c'est le
            // signe soit d'une incoherence du MJ, soit d'un schema a revoir.
            Log::warning('cloturer_tour : elements rejetes', [
                'campagne' => $campagne->id,
                'tour' => $tour->id,
                'rejets' => $rejets,
            ]);
        }

        return [
            'applique' => $compteurs,
            'rejete' => $rejets,
            'scene_terminee' => $sceneTerminee,
            'conclusion' => $this->motifDeFinDePartie($campagne),
        ];
    }

    /**
     * Le combat et la date, tenus par le SERVEUR.
     *
     * Le MJ les reecrivait a chaque tour, parfois differemment, et la table
     * n'avait aucun moyen de trancher. Ici ils sont verifies, conserves, et
     * rendus au MJ au tour suivant : il n'a plus a s'en souvenir.
     *
     * Les deux sont effaces quand ils cessent d'avoir un sens, le combat
     * quand il se termine ou que la scene change, et c'est ce qui garantit
     * qu'ils ne coutent rien le reste du temps : un champ vide n'est jamais
     * injecte dans le prompt.
     *
     * @param  array<string, mixed>  $cloture
     * @return bool Vrai si quelque chose a change, donc s'il faut prevenir la table
     */
    private function etatDeJeu(Campaign $campagne, array $cloture, bool $sceneFinie): bool
    {
        $change = false;

        $combat = $cloture['combat'] ?? null;

        // Une scene qui s'acheve emporte le combat avec elle : on ne se bat
        // pas d'une scene a l'autre, et laisser l'encart allume ferait croire
        // a un ennemi encore debout.
        if ($sceneFinie && $campagne->combatEnCours() !== null) {
            $campagne->forceFill(['combat' => null])->save();
            $change = true;
        }

        if (is_array($combat)) {
            $fini = ($combat['termine'] ?? false) === true;

            $campagne->forceFill([
                'combat' => $fini ? null : $this->combatValide($combat),
            ])->save();

            $change = true;
        }

        $temps = $cloture['temps'] ?? null;

        if (is_array($temps) && $temps !== []) {
            $campagne->forceFill([
                // Fusionne : le MJ n'envoie que ce qui change, souvent le
                // seul moment de la journee. Remplacer effacerait la date.
                'temps' => [...($campagne->tempsDeJeu() ?? []), ...$this->tempsValide($temps)],
            ])->save();

            $change = true;
        }

        return $change;
    }

    /**
     * Ce qui vient du MJ est verifie avant d'etre affiche.
     *
     * Les PV d'un adversaire finissent sur l'ecran des joueurs : une valeur
     * absurde s'y verrait, et une valeur negative donnerait une barre a
     * l'envers.
     *
     * @param  array<string, mixed>  $combat
     * @return array<string, mixed>
     */
    private function combatValide(array $combat): array
    {
        $adversaires = [];

        foreach ((array) ($combat['adversaires'] ?? []) as $brut) {
            if (! is_array($brut) || trim((string) ($brut['nom'] ?? '')) === '') {
                continue;
            }

            $pvMax = isset($brut['pv_max']) ? max(0, (int) $brut['pv_max']) : null;
            $pv = isset($brut['pv']) ? max(0, (int) $brut['pv']) : null;

            $adversaires[] = array_filter([
                'nom' => trim((string) $brut['nom']),
                'pv' => $pvMax !== null && $pv !== null ? min($pv, $pvMax) : $pv,
                'pv_max' => $pvMax,
                'etat' => trim((string) ($brut['etat'] ?? '')) ?: null,
                'au_contact_de' => trim((string) ($brut['au_contact_de'] ?? '')) ?: null,
            ], fn ($valeur) => $valeur !== null);
        }

        $ordre = array_values(array_filter(
            array_map(
                fn ($nom) => is_string($nom) ? trim($nom) : '',
                (array) ($combat['ordre'] ?? []),
            ),
            fn (string $nom) => $nom !== '',
        ));

        if ($ordre === [] && $adversaires === []) {
            // Un encart vide vaut pas d'encart : mieux vaut rien afficher
            // qu'un cadre qui ne dit rien.
            return [];
        }

        return ['ordre' => $ordre, 'adversaires' => $adversaires];
    }

    /**
     * @param  array<string, mixed>  $temps
     * @return array<string, mixed>
     */
    private function tempsValide(array $temps): array
    {
        $propre = [];

        foreach (['date', 'moment', 'meteo'] as $champ) {
            $valeur = trim((string) ($temps[$champ] ?? ''));

            if ($valeur !== '') {
                // Borne de surete : ces lignes vont dans le prompt de CHAQUE
                // tour, donc payees a chaque tour.
                $propre[$champ] = mb_substr($valeur, 0, 80);
            }
        }

        if (isset($temps['jours_ecoules'])) {
            $propre['jours_ecoules'] = max(0, (int) $temps['jours_ecoules']);
        }

        return $propre;
    }

    /**
     * La table peut-elle encore jouer ?
     *
     * A DEUX personnages, la mort de l'un met fin a l'histoire : il ne reste
     * qu'un survivant, et une partie a un seul joueur n'est plus la partie
     * qui avait commence. Le MJ ecrit alors sa conclusion tout de suite,
     * plutot que d'ouvrir un tour que la table n'a aucune raison de jouer.
     *
     * Au-dela de deux, rien ne s'arrete : les autres continuent, et c'est a
     * l'hote de decider quand clore.
     */
    private function motifDeFinDePartie(Campaign $campagne): ?string
    {
        if ($this->mortsDuTour === []) {
            return null;
        }

        $total = $campagne->playerCharacters()
            ->where('sheet_status', SheetStatus::Prete)
            ->count();

        if ($total !== 2) {
            return null;
        }

        return sprintf(
            '%s vient de mourir. La table ne comptait que deux personnages : '
            .'l\'histoire s\'arrete ici. Conclus-la maintenant, en tenant '
            .'compte de cette mort et de ce qu\'elle laisse au survivant.',
            implode(' et ', $this->mortsDuTour),
        );
    }

    /*
    |---------------------------------------------------------------------
    | Messages prives
    |---------------------------------------------------------------------
    */

    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, string>  $rejets
     */
    private function messagesPrives(Turn $tour, Campaign $campagne, array $messages, array &$rejets): int
    {
        $compte = 0;

        foreach ($messages as $prive) {
            $destinataire = $this->resoudreJoueur($campagne, (string) ($prive['joueur'] ?? ''));
            $contenu = trim((string) ($prive['contenu'] ?? ''));

            if ($destinataire === null) {
                $rejets[] = "Message prive adresse a « {$prive['joueur']} », joueur introuvable.";

                continue;
            }

            if ($contenu === '') {
                continue;
            }

            $message = Message::create([
                'campaign_id' => $campagne->id,
                'turn_id' => $tour->id,
                'author_type' => AuthorType::Mj,
                'channel' => MessageChannel::PriveMj,
                'recipient_user_id' => $destinataire->id,
                'content' => $contenu,
            ]);

            // Ne passe jamais par le canal partage de la partie.
            PrivateMessage::dispatch($message, $destinataire->id);

            $compte++;
        }

        return $compte;
    }

    /**
     * Retrouve un joueur par son nom ou celui de son personnage.
     *
     * Le MJ s'adresse naturellement aux personnages ; les messages, eux,
     * vont a des comptes.
     */
    private function resoudreJoueur(Campaign $campagne, string $nom): ?User
    {
        $nom = mb_strtolower(trim($nom));

        if ($nom === '') {
            return null;
        }

        $parPersonnage = $campagne->characters()
            ->whereNotNull('user_id')
            ->whereRaw('LOWER(name) = ?', [$nom])
            ->first();

        if ($parPersonnage?->user !== null) {
            return $parPersonnage->user;
        }

        return $campagne->members()
            ->whereRaw('LOWER(users.name) = ?', [$nom])
            ->first();
    }

    /*
    |---------------------------------------------------------------------
    | Fiches de personnage
    |---------------------------------------------------------------------
    */

    /**
     * @param  array<int, array<string, mixed>>  $modifications
     * @param  array<int, string>  $rejets
     */
    private function modificationsPersonnages(
        Turn $tour,
        Campaign $campagne,
        array $modifications,
        array &$rejets,
    ): int {
        $compte = 0;

        foreach ($modifications as $modification) {
            $nom = (string) ($modification['personnage'] ?? '');

            $personnage = $campagne->characters()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($nom))])
                ->first();

            if ($personnage === null) {
                $rejets[] = "Modification pour « {$nom} », personnage introuvable dans cette partie.";

                continue;
            }

            [$diff, $refus] = $this->construireLeDiff($personnage, $modification);

            foreach ($refus as $refuse) {
                $rejets[] = "{$personnage->name} : {$refuse}";
            }

            if ($diff === []) {
                continue;
            }

            $this->appliquerLeDiff($personnage, $diff, $tour, (string) ($modification['raison'] ?? ''));

            $compte++;
        }

        return $compte;
    }

    /**
     * Construit le differentiel valide, et la liste de ce qui a ete refuse.
     *
     * @param  array<string, mixed>  $modification
     * @return array{0: array<string, mixed>, 1: array<int, string>}
     */
    private function construireLeDiff(Character $personnage, array $modification): array
    {
        $diff = [];
        $refus = [];
        $fiche = $personnage->sheet;

        if (array_key_exists('pv', $modification)) {
            $pv = (int) $modification['pv'];
            $max = $personnage->pvMax();

            if ($pv < 0 || ($max > 0 && $pv > $max)) {
                // Les PV ne sortent jamais de leurs bornes : ni negatifs, ni
                // au-dessus du maximum de la fiche.
                $refus[] = "PV hors bornes ({$pv}, maximum {$max}).";
            } else {
                $diff['pv.actuels'] = $pv;
            }
        }

        foreach (['xp', 'argent_pa'] as $champ) {
            if (! array_key_exists($champ, $modification)) {
                continue;
            }

            $valeur = (int) $modification[$champ];

            if ($valeur < 0) {
                $refus[] = "{$champ} negatif ({$valeur}).";

                continue;
            }

            $diff[$champ] = $valeur;
        }

        if (isset($modification['statut'])) {
            $statut = CharacterStatus::tryFrom((string) $modification['statut']);

            if ($statut === null) {
                $refus[] = "Statut inconnu : {$modification['statut']}.";
            } else {
                $diff['statut'] = $statut;
            }
        }

        if (isset($modification['inventaire_ajoute']) && is_array($modification['inventaire_ajoute'])) {
            $diff['inventaire_ajoute'] = array_values($modification['inventaire_ajoute']);
        }

        if (isset($modification['inventaire_retire']) && is_array($modification['inventaire_retire'])) {
            $diff['inventaire_retire'] = array_values($modification['inventaire_retire']);
        }

        foreach (['etats', 'sequelles'] as $champ) {
            if (isset($modification[$champ]) && is_array($modification[$champ])) {
                $diff[$champ] = array_values($modification[$champ]);
            }
        }

        return [$diff, $refus];
    }

    /**
     * @param  array<string, mixed>  $diff
     */
    private function appliquerLeDiff(Character $personnage, array $diff, Turn $tour, string $raison): void
    {
        $fiche = $personnage->sheet;
        $statut = $personnage->status;

        // L'etat d'avant, releve AVANT toute modification : c'est ce qui
        // rend la revision annulable plutot que simplement consultable.
        $avant = $this->releverAvant($personnage, $diff);

        foreach ($diff as $chemin => $valeur) {
            match ($chemin) {
                'statut' => $statut = $valeur,
                'inventaire_ajoute' => $fiche['inventaire'] = [
                    ...($fiche['inventaire'] ?? []),
                    ...$valeur,
                ],
                'inventaire_retire' => $fiche['inventaire'] = $this->retirerDeLInventaire(
                    $fiche['inventaire'] ?? [], $valeur,
                ),
                default => data_set($fiche, $chemin, $valeur),
            };
        }

        // Un personnage tombe a 0 PV est mort, definitivement : la regle ne
        // depend pas de ce que le MJ a pense a renseigner.
        if ((int) data_get($fiche, 'pv.actuels', 1) <= 0) {
            $statut = CharacterStatus::Mort;
        }

        $devientMort = $statut === CharacterStatus::Mort
            && $personnage->status !== CharacterStatus::Mort;

        $personnage->forceFill([
            'sheet' => $fiche,
            'status' => $statut,
            'version' => $personnage->version + 1,
            'compact_line' => $this->lignesCompactes->construire($personnage->name, $fiche),
        ])->save();

        $personnage->revisions()->create([
            'turn_id' => $tour->id,
            'diff' => $diff,
            'before' => $avant,
            'reason' => $raison !== '' ? $raison : null,
            'source' => 'mj',
        ]);

        if ($devientMort) {
            $this->inscrireALaChronique($personnage);

            if ($personnage->estPj()) {
                $this->mortsDuTour[] = $personnage->name;
            }
        }

        CharacterUpdated::dispatch($personnage);
    }

    /**
     * Valeurs actuelles des chemins que ce diff va toucher.
     *
     * Les deux chemins d'inventaire sont traites a part : ils decrivent une
     * operation, pas une valeur, donc on retient l'inventaire entier.
     *
     * @param  array<string, mixed>  $diff
     * @return array<string, mixed>
     */
    private function releverAvant(Character $personnage, array $diff): array
    {
        $avant = [];

        foreach (array_keys($diff) as $chemin) {
            $avant[$chemin] = match ($chemin) {
                'statut' => $personnage->status->value,
                'inventaire_ajoute', 'inventaire_retire' => data_get($personnage->sheet, 'inventaire', []),
                default => data_get($personnage->sheet, $chemin),
            };
        }

        return $avant;
    }

    /**
     * Prepare l'entree de Chronique d'un personnage mort.
     *
     * La Chronique est l'histoire partagee entre les parties : ce que les
     * anciens personnages ont fait reste vrai pour les suivants. L'entree
     * est creee en BROUILLON, les regles demandent l'accord du joueur
     * avant d'inscrire quoi que ce soit.
     *
     * Redigee ici sans appel a l'IA : les faits sont deja sur la fiche.
     */
    private function inscrireALaChronique(Character $personnage): void
    {
        if (! $personnage->estPj()) {
            return;
        }

        if (ChronicleEntry::where('character_id', $personnage->id)->exists()) {
            return;
        }

        $fiche = $personnage->sheet;

        ChronicleEntry::create([
            'character_id' => $personnage->id,
            'campaign_id' => $personnage->campaign_id,
            'name' => $personnage->name,
            'people' => data_get($fiche, 'peuple'),
            'era' => data_get($fiche, 'epoque'),
            'rank' => data_get($fiche, 'statut'),
            'acts' => sprintf(
                '%s, %s. Niveau %d, %d XP. Mort au cours de « %s ».',
                $personnage->name,
                data_get($fiche, 'role', 'aventurier'),
                (int) data_get($fiche, 'niveau', 1),
                (int) data_get($fiche, 'xp', 0),
                $personnage->campaign->title,
            ),
            'fate' => ChronicleFate::Mort,
            // Brouillon : une partie abandonnee sans accord n'entre pas
            // dans la Chronique.
            'published' => false,
        ]);
    }

    /**
     * @param  array<int, mixed>  $inventaire
     * @param  array<int, string>  $aRetirer
     * @return array<int, mixed>
     */
    private function retirerDeLInventaire(array $inventaire, array $aRetirer): array
    {
        $noms = array_map(fn ($n) => mb_strtolower(trim((string) $n)), $aRetirer);

        return array_values(array_filter(
            $inventaire,
            fn ($objet) => ! in_array(
                mb_strtolower(trim((string) (is_array($objet) ? ($objet['nom'] ?? '') : $objet))),
                $noms,
                true,
            ),
        ));
    }

    /*
    |---------------------------------------------------------------------
    | Journal
    |---------------------------------------------------------------------
    */

    /**
     * @param  array<int, array<string, mixed>>  $entrees
     * @param  array<int, string>  $rejets
     */
    private function journal(Turn $tour, Campaign $campagne, array $entrees, array &$rejets): int
    {
        return $this->ecrireAuJournal($campagne, $entrees, $rejets, $tour);
    }

    /**
     * Ecrit des entrees de journal, sans passer par un tour.
     *
     * L'ouverture de scene s'en sert : elle pose le lieu, les PNJ et
     * l'accroche avant que le premier tour existe. La validation est la
     * meme, un type inconnu ou une cle vide est rejete, pas devine.
     *
     * @param  array<int, array<string, mixed>>  $entrees
     * @param  array<int, string>  $rejets
     */
    public function ecrireAuJournal(
        Campaign $campagne,
        array $entrees,
        array &$rejets,
        ?Turn $tour = null,
    ): int {
        $compte = 0;

        foreach ($entrees as $entree) {
            $type = JournalType::tryFrom((string) ($entree['type'] ?? ''));
            $cle = trim((string) ($entree['cle'] ?? ''));

            if ($type === null || $cle === '') {
                $rejets[] = 'Entree de journal sans type valide ou sans cle.';

                continue;
            }

            // La cle rend la mise a jour idempotente : le MJ qui revient sur
            // un PNJ met a jour son entree au lieu d'en creer une seconde.
            JournalEntry::updateOrCreate(
                [
                    'campaign_id' => $campagne->id,
                    'type' => $type,
                    'key' => $cle,
                ],
                [
                    'turn_id' => $tour?->id,
                    'title' => (string) ($entree['titre'] ?? $cle),
                    'content' => (string) ($entree['contenu'] ?? ''),
                    'status' => $entree['statut'] ?? null,
                    'meta' => is_array($entree['meta'] ?? null) ? $entree['meta'] : null,
                ],
            );

            $compte++;
        }

        return $compte;
    }

    /*
    |---------------------------------------------------------------------
    | Scenes
    |---------------------------------------------------------------------
    */

    /**
     * @return int|null Identifiant de la scene qui vient de s'achever
     */
    private function terminerLaScene(Turn $tour): ?int
    {
        $scene = $tour->scene;

        if ($scene->status === SceneStatus::Terminee) {
            return null;
        }

        $scene->update(['status' => SceneStatus::Terminee]);

        $tour->campaign->scenes()->create([
            'number' => $scene->number + 1,
            'title' => null,
            'status' => SceneStatus::EnCours,
        ]);

        return $scene->id;
    }
}
