<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Enums\AuthorType;
use App\Enums\CharacterStatus;
use App\Enums\ChronicleFate;
use App\Enums\JournalType;
use App\Enums\Loyaute;
use App\Enums\MessageChannel;
use App\Enums\SceneStatus;
use App\Enums\SheetStatus;
use App\Events\CharacterUpdated;
use App\Events\DiceRolled;
use App\Events\EtatDeJeuMisAJour;
use App\Events\PrivateMessage;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\ChronicleEntry;
use App\Models\Companion;
use App\Models\DiceRoll;
use App\Models\JournalEntry;
use App\Models\Message;
use App\Models\Turn;
use App\Models\User;
use App\Services\Jeu\ImageService;
use App\Services\Rules\SheetSchema;
use Illuminate\Support\Collection;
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

    /**
     * Personnages joueurs passes a l'Ombre pendant CE tour : l'autre fin
     * sans retour, qui compte comme une mort pour decider si la table peut
     * encore jouer.
     *
     * @var array<int, string>
     */
    private array $perdusDuTour = [];

    public function __construct(
        private readonly CompactLineBuilder $lignesCompactes,
        private readonly ImageService $images,
        // Les regles chiffrees vivent la-bas, pas ici : paliers de langue,
        // bornes de l'ame, effets de l'age. Les recopier ferait deux
        // verites.
        private readonly SheetSchema $schema,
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
        $this->perdusDuTour = [];
        $compteurs = [
            'messages_prives' => 0,
            'personnages' => 0,
            'journal' => 0,
            'jets_reveles' => 0,
            'compagnons' => 0,
            'menaces' => 0,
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

            $compteurs['compagnons'] = $this->compagnons(
                $campagne, $cloture['compagnons'] ?? [], $rejets,
            );

            $compteurs['menaces'] = $this->menaces(
                $campagne, $cloture['menaces'] ?? [], $rejets,
            );

            // Les jets que le MJ montre enfin, parce qu'ils viennent
            // d'avoir un effet.
            $compteurs['jets_reveles'] = $this->revelerLesJets(
                $campagne, $cloture['jets_reveles'] ?? [],
            );

            // La fin de scene ne solde plus les jets caches.
            //
            // La section 16 a ete amendee : un jet se revele quand il
            // PRODUIT un effet, « meme si cela arrive des scenes ou des
            // jours plus tard », et « un jet qui ne produit aucun effet
            // visible peut rester secret ». Un suiveur repere au tour trois
            // n'avait aucune raison d'etre devoile parce que la scene
            // s'achevait, alors qu'il frappera la semaine prochaine : la
            // revelation forcee desamorcait la menace qu'elle devait servir.
            //
            // Ce que la table ne perd pas : tout jet qui COMPTE finit
            // montre, avec son de et sa difficulte. Seuls restent dans
            // l'ombre les jets sans consequence, qui par definition
            // n'avaient rien a verifier.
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
     * La partie continue tant qu'il reste UN personnage vivant, quelle que
     * soit la taille de la table : un joueur dont le PJ meurt reste
     * spectateur, les survivants portent l'histoire. C'est quand plus
     * personne n'est vivant, morts et perdus confondus, que le MJ ecrit sa
     * conclusion tout de suite, plutot que d'ouvrir un tour sur une table
     * de disparus.
     */
    private function motifDeFinDePartie(Campaign $campagne): ?string
    {
        if ($this->mortsDuTour === [] && $this->perdusDuTour === []) {
            return null;
        }

        $vivants = $campagne->playerCharacters()
            ->where('sheet_status', SheetStatus::Prete)
            ->where('status', CharacterStatus::Vivant)
            ->count();

        if ($vivants > 0) {
            return null;
        }

        $disparus = [
            ...array_map(fn (string $n) => "{$n} vient de mourir", $this->mortsDuTour),
            ...array_map(fn (string $n) => "{$n} vient de passer a l'Ombre", $this->perdusDuTour),
        ];

        return sprintf(
            '%s, et plus aucun personnage n\'est vivant : l\'histoire '
            .'s\'arrete ici. Conclus-la maintenant, en tenant compte de '
            .'cette fin et de ce que la table laisse au monde.',
            implode(', ', $disparus),
        );
    }

    /*
    |---------------------------------------------------------------------
    | Messages prives
    |---------------------------------------------------------------------
    */

    /**
     * Les semaines d'etude d'un personnage (regles, section 19).
     *
     * Rend la liste complete des langues, ou null si rien n'a bouge : le
     * diff ne doit porter que ce qui change, sinon chaque tour reecrirait
     * la meme liste et gonflerait l'historique des revisions.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<int, mixed>  $etudes
     * @param  array<int, string>  $refus
     * @return array<int, array<string, mixed>>|null
     */
    private function etudierLesLangues(array $fiche, array $etudes, array &$refus): ?array
    {
        $langues = [];

        foreach ((array) ($fiche['langues'] ?? []) as $brute) {
            $langue = $this->schema->langueNormalisee($brute);

            if ($langue['nom'] !== '') {
                $langues[mb_strtolower($langue['nom'])] = $langue;
            }
        }

        $intelligence = (int) data_get($fiche, 'caracteristiques.intelligence', 0);
        $change = false;

        foreach ($etudes as $etude) {
            if (! is_array($etude)) {
                continue;
            }

            $nom = trim((string) ($etude['langue'] ?? ''));
            $methode = (string) ($etude['methode'] ?? '');
            $semaines = (int) ($etude['semaines'] ?? 0);

            if ($nom === '' || $semaines <= 0) {
                continue;
            }

            $gagnes = $this->schema->pointsDEtude($methode, $semaines, $intelligence);

            if ($gagnes === 0) {
                $refus[] = "Methode d'apprentissage inconnue : {$methode}.";

                continue;
            }

            $cle = mb_strtolower($nom);

            // Une langue qu'on commence n'existe pas encore sur la fiche :
            // elle y entre au niveau « aucun », avec ses premiers points.
            $langues[$cle] ??= ['nom' => $nom, 'niveau' => 'aucun', 'points' => 0];

            $langues[$cle]['points'] += $gagnes;
            $langues[$cle]['niveau'] = $this->schema->niveauDeLangue($langues[$cle]['points']);

            $change = true;
        }

        return $change ? array_values($langues) : null;
    }

    /**
     * Les jauges secretes des menaces (regles, section 16).
     *
     * « Chaque grande menace a une jauge secrete de 4 a 6 etapes, qui
     * avance avec le temps et les echecs du joueur. » Le MJ dit DE COMBIEN
     * elle progresse, le serveur tient le total : sans cela il devrait s'en
     * souvenir d'un tour sur l'autre, et une menace annoncee au premier
     * tour n'arriverait jamais.
     *
     * Cet etat ne quitte jamais le serveur en direction des joueurs. C'est
     * le seul endroit du jeu ou le secret n'a pas d'echeance : une jauge
     * ne se revele pas, elle frappe.
     *
     * @param  array<int, mixed>  $menaces
     * @param  array<int, string>  $rejets
     */
    private function menaces(Campaign $campagne, array $menaces, array &$rejets): int
    {
        if ($menaces === []) {
            return 0;
        }

        $actuelles = [];

        foreach ($campagne->menaces() as $menace) {
            $cle = (string) ($menace['cle'] ?? '');

            if ($cle !== '') {
                $actuelles[$cle] = $menace;
            }
        }

        $compte = 0;

        foreach ($menaces as $entree) {
            if (! is_array($entree)) {
                continue;
            }

            $cle = trim((string) ($entree['cle'] ?? ''));

            if ($cle === '') {
                $rejets[] = 'Menace sans cle.';

                continue;
            }

            if (($entree['ecartee'] ?? false) === true) {
                unset($actuelles[$cle]);
                $compte++;

                continue;
            }

            $menace = $actuelles[$cle] ?? [
                'cle' => $cle,
                'titre' => $cle,
                'etapes' => 4,
                'avancement' => 0,
            ];

            if (isset($entree['titre'])) {
                $menace['titre'] = mb_substr(trim((string) $entree['titre']), 0, 120);
            }

            if (isset($entree['etapes'])) {
                // « De 4 a 6 etapes » : une jauge de deux crans frapperait
                // avant que la table ait eu le temps de la voir venir.
                $etapes = (int) $entree['etapes'];

                if ($etapes < 4 || $etapes > 6) {
                    $rejets[] = "Jauge hors bornes pour {$cle} ({$etapes}, de 4 a 6).";
                } else {
                    $menace['etapes'] = $etapes;
                    // Une jauge qui retrecit ne laisse pas un avancement
                    // au-dela de son nouveau plafond : 5/4 ne veut rien dire.
                    $menace['avancement'] = min((int) $menace['avancement'], $etapes);
                }
            }

            if (isset($entree['avance_de'])) {
                $menace['avancement'] = max(
                    0,
                    min(
                        (int) $menace['etapes'],
                        (int) $menace['avancement'] + (int) $entree['avance_de'],
                    ),
                );
            }

            if (array_key_exists('note', $entree)) {
                $note = trim((string) $entree['note']);
                $menace['note'] = $note !== '' ? mb_substr($note, 0, 200) : null;
            }

            $actuelles[$cle] = $menace;
            $compte++;
        }

        $campagne->forceFill(['threats' => array_values($actuelles)])->save();

        return $compte;
    }

    /**
     * Compagnons, troupes et montures (regles, section 21).
     *
     * Le MJ n'envoie QUE ce qui change : un compagnon absent de la cloture
     * garde son etat. Lui faire relister toute la suite a chaque tour
     * coute des tokens de sortie, et un oubli effacerait quelqu'un.
     *
     * La recherche se fait sur le nom, parce que c'est ce que le MJ
     * manipule : il raconte Faelon, il ne tient pas un registre
     * d'identifiants.
     *
     * @param  array<int, array<string, mixed>>  $compagnons
     * @param  array<int, string>  $rejets
     */
    private function compagnons(Campaign $campagne, array $compagnons, array &$rejets): int
    {
        $compte = 0;

        foreach ($compagnons as $entree) {
            $nom = trim((string) ($entree['nom'] ?? ''));

            if ($nom === '') {
                $rejets[] = 'Compagnon sans nom.';

                continue;
            }

            $existant = $campagne->companions()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($nom)])
                ->first();

            // « Un compagnon mort ne revient pas. » On garde le mort en
            // base, parce que sa perte « peut affecter le moral des
            // autres », mais rien ne le ressuscite.
            if ($existant !== null && ! $existant->alive) {
                $rejets[] = "{$nom} est mort : un compagnon mort ne revient pas.";

                continue;
            }

            $champs = $this->champsDuCompagnon($entree, $campagne, $existant, $rejets);

            if ($champs === []) {
                continue;
            }

            if ($existant === null) {
                $campagne->companions()->create([
                    'name' => $nom,
                    ...$champs,
                ]);
            } else {
                $existant->fill($champs)->save();
            }

            $compte++;
        }

        return $compte;
    }

    /**
     * Ce qui change chez un compagnon, valide.
     *
     * @param  array<string, mixed>  $entree
     * @param  array<int, string>  $rejets
     * @return array<string, mixed>
     */
    private function champsDuCompagnon(
        array $entree,
        Campaign $campagne,
        ?Companion $existant,
        array &$rejets,
    ): array {
        $champs = [];

        if (isset($entree['genre'])) {
            $genre = (string) $entree['genre'];

            if (in_array($genre, Companion::KINDS, true)) {
                $champs['kind'] = $genre;
            } else {
                $rejets[] = "Genre de compagnon inconnu : {$genre}.";
            }
        }

        if (isset($entree['proprietaire'])) {
            $proprietaire = $campagne->characters()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $entree['proprietaire'])])
                ->first();

            if ($proprietaire !== null) {
                $champs['character_id'] = $proprietaire->id;
            }
        }

        if (isset($entree['valeur_combat'])) {
            $champs['combat_value'] = max(1, min(30, (int) $entree['valeur_combat']));
        }

        if (isset($entree['pv_max'])) {
            $champs['hp_max'] = max(1, (int) $entree['pv_max']);
        }

        if (isset($entree['pv'])) {
            $max = $champs['hp_max'] ?? $existant?->hp_max ?? 10;
            $champs['hp'] = max(0, min($max, (int) $entree['pv']));
        }

        foreach (['arme' => 'weapon', 'armure' => 'armor', 'note' => 'note'] as $de => $vers) {
            if (array_key_exists($de, $entree)) {
                $valeur = trim((string) $entree[$de]);
                $champs[$vers] = $valeur !== '' ? mb_substr($valeur, 0, 120) : null;
            }
        }

        if (isset($entree['loyaute'])) {
            $loyaute = Loyaute::tryFrom((string) $entree['loyaute']);

            if ($loyaute === null) {
                $rejets[] = "Loyaute inconnue : {$entree['loyaute']}.";
            } else {
                $champs['loyalty'] = $loyaute;
            }
        }

        if (isset($entree['nombre'])) {
            $champs['count'] = max(0, (int) $entree['nombre']);
        }

        // Une troupe reduite a zero combattant n'existe plus, que le MJ ait
        // pense a le dire ou non.
        if (($champs['count'] ?? $existant?->count ?? 1) === 0) {
            $champs['alive'] = false;
        }

        if (($entree['mort'] ?? false) === true) {
            $champs['alive'] = false;
            $champs['hp'] = 0;
        }

        return $champs;
    }

    /**
     * Le MJ montre les jets qu'il avait lances en secret.
     *
     * « Le resultat est revele, de, difficulte et tranches compris, au
     * moment ou il PRODUIT un effet dans le jeu, meme si cela arrive des
     * scenes ou des jours plus tard » (section 16). On ne diffuse que ceux
     * qui etaient bien caches ET pas encore reveles : rediffuser un jet
     * deja visible le ferait apparaitre deux fois dans le fil.
     *
     * @param  array<int, mixed>  $ids
     */
    private function revelerLesJets(Campaign $campagne, array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        $jets = $campagne->diceRolls()
            ->whereIn('id', array_map('intval', $ids))
            ->where('secret', true)
            ->whereNull('revealed_at')
            ->get();

        return $this->devoiler($jets);
    }

    /**
     * @param  Collection<int, DiceRoll>  $jets
     */
    private function devoiler($jets): int
    {
        $compte = 0;

        foreach ($jets as $jet) {
            if (! $jet->reveler()) {
                continue;
            }

            // Le jet entre dans le fil MAINTENANT, a sa place d'aujourd'hui :
            // le faire resurgir a son horodatage d'origine le glisserait au
            // milieu d'une scene que la table a deja lue.
            DiceRolled::dispatch($jet);

            $compte++;
        }

        return $compte;
    }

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

            // Un coup mortel exprime en PV negatifs (« 2 PV moins 5 degats »)
            // est une sortie plausible du MJ. Le rejeter ferait SURVIVRE le
            // personnage a sa propre mort : on borne a 0, et 0 PV tue
            // (section 5), exactement ce que le MJ voulait dire.
            if ($pv < 0) {
                $pv = 0;
            }

            if ($max > 0 && $pv > $max) {
                // Au-dessus du maximum de la fiche, en revanche, rien ne
                // permet de deviner l'intention : refus.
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

        // La barre d'ame bouge par DEPLACEMENT, pas par valeur absolue : le
        // MJ raconte un acte (« il a epargne le garde »), il ne tient pas un
        // compteur. Lui faire renvoyer un total l'obligerait a se souvenir
        // du precedent, et une erreur figerait l'ame du personnage.
        if (array_key_exists('ombre_lumiere', $modification)) {
            $pas = (int) $modification['ombre_lumiere'];

            if ($pas < -3 || $pas > 3) {
                $refus[] = "Deplacement d'ame hors bornes ({$pas}, de −3 a +3).";
            } elseif ($pas !== 0) {
                $actuel = (int) data_get($fiche, 'ombre_lumiere', 0);

                $diff['ombre_lumiere'] = max(
                    SheetSchema::OMBRE_MIN,
                    min(SheetSchema::OMBRE_MAX, $actuel + $pas),
                );
            }
        }

        // Un talent s'ajoute, il ne remplace pas : le MJ n'a pas a relister
        // ceux que le personnage avait deja, et un oubli les effacerait.
        if (isset($modification['talents_ajoutes']) && is_array($modification['talents_ajoutes'])) {
            $nouveaux = array_values(array_filter(
                array_map(static fn (mixed $t): string => trim((string) $t), $modification['talents_ajoutes']),
                static fn (string $t): bool => $t !== '',
            ));

            if ($nouveaux !== []) {
                $anciens = array_map('strval', (array) data_get($fiche, 'talents', []));
                $diff['talents'] = array_values(array_unique([...$anciens, ...$nouveaux]));
            }
        }

        // Une semaine d'etude, pas un total. Le MJ raconte (« il a passe
        // trois semaines avec un maitre rohirrique »), le serveur compte les
        // points, franchit les paliers et constate le niveau atteint.
        if (isset($modification['langues_etudiees']) && is_array($modification['langues_etudiees'])) {
            $apres = $this->etudierLesLangues(
                $fiche, $modification['langues_etudiees'], $refus,
            );

            if ($apres !== null) {
                $diff['langues'] = $apres;
            }
        }

        if (isset($modification['statut'])) {
            $statut = CharacterStatus::tryFrom((string) $modification['statut']);

            if ($statut === null) {
                $refus[] = "Statut inconnu : {$modification['statut']}.";
            } elseif ($statut !== $personnage->status && (
                $personnage->status === CharacterStatus::Mort
                || ($personnage->status === CharacterStatus::Perdu
                    && $statut !== CharacterStatus::Mort)
            )) {
                // La mort est definitive (section 5), et « perdu » est
                // l'autre fin sans retour (section 20). La garde ne depend
                // pas de la vigilance du MJ : un `statut: vivant` au tour
                // suivant ne ressuscite personne, quoi qu'en dise la
                // cloture. Les compagnons ont la meme garde.
                $refus[] = sprintf(
                    '%s est %s : ce destin ne se defait pas.',
                    $personnage->name,
                    $personnage->status->value,
                );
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

        // Meme raison au fond de la barre : « a −10, le personnage est perdu,
        // il devient un PNJ au service de l'Ennemi » (section 20). C'est une
        // fin sans retour, et elle ne doit pas dependre de la vigilance du
        // MJ plus que la mort n'en depend.
        if ((int) data_get($fiche, 'ombre_lumiere', 0) <= SheetSchema::OMBRE_MIN
            && $statut === CharacterStatus::Vivant
        ) {
            $statut = CharacterStatus::Perdu;
        }

        $devientMort = $statut === CharacterStatus::Mort
            && $personnage->status !== CharacterStatus::Mort;

        // « Perdu » est l'autre fin sans retour (section 20) : ce destin
        // entre dans la Chronique comme une mort, et compte comme elle pour
        // decider si la table peut encore jouer. Calcule AVANT l'ecriture,
        // comme la mort : apres `save()`, l'etat d'avant n'existe plus.
        $devientPerdu = $statut === CharacterStatus::Perdu
            && $personnage->status !== CharacterStatus::Perdu;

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
            $this->inscrireALaChronique($personnage, ChronicleFate::Mort);

            if ($personnage->estPj()) {
                $this->mortsDuTour[] = $personnage->name;
            }
        }

        if ($devientPerdu) {
            $this->inscrireALaChronique($personnage, ChronicleFate::Perdu);

            if ($personnage->estPj()) {
                $this->perdusDuTour[] = $personnage->name;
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
     * Prepare l'entree de Chronique d'un personnage mort ou perdu.
     *
     * La Chronique est l'histoire partagee entre les parties : ce que les
     * anciens personnages ont fait reste vrai pour les suivants. L'entree
     * est creee en BROUILLON, les regles demandent l'accord du joueur
     * avant d'inscrire quoi que ce soit.
     *
     * Redigee ici sans appel a l'IA : les faits sont deja sur la fiche.
     */
    private function inscrireALaChronique(Character $personnage, ChronicleFate $destin): void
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
                '%s, %s. Niveau %d, %d XP. %s au cours de « %s ».',
                $personnage->name,
                data_get($fiche, 'role', 'aventurier'),
                (int) data_get($fiche, 'niveau', 1),
                (int) data_get($fiche, 'xp', 0),
                $destin === ChronicleFate::Perdu ? 'Perdu dans l\'Ombre' : 'Mort',
                $personnage->campaign->title,
            ),
            'fate' => $destin,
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

            $meta = is_array($entree['meta'] ?? null) ? $entree['meta'] : [];

            // La date du calendrier, telle que le serveur la tient au moment
            // ou l'entree est ecrite.
            //
            // « Rencontre le 12 mars » vaut mieux qu'un rang dans une liste :
            // c'est la date que les joueurs retiennent, et elle n'a rien a
            // voir avec l'heure reelle. Posee UNE FOIS, a la premiere
            // ecriture : revoir un PNJ ne change pas le jour ou on l'a
            // rencontre.
            $existante = JournalEntry::query()
                ->where('campaign_id', $campagne->id)
                ->where('type', $type)
                ->where('key', $cle)
                ->first();

            $temps = $campagne->tempsDeJeu();

            // A defaut de date du calendrier, le jour de l'aventure en est
            // une aussi : « jour 12 » situe mieux qu'une ligne vide, et ne
            // suppose pas un calendrier que le MJ ne tient pas encore.
            $dateDeJeu = $existante?->dateDeJeu()
                ?? data_get($temps, 'date')
                ?? (isset($temps['jours_ecoules'])
                    ? 'Jour '.$temps['jours_ecoules']
                    : null);

            if (filled($dateDeJeu)) {
                $meta['date_de_jeu'] = $dateDeJeu;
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
                    'meta' => $meta !== [] ? $meta : null,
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
