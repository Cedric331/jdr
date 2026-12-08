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
use App\Events\JournalEnrichi;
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
use App\Services\Dice\DiceRoller;
use App\Services\Jeu\AmbianceSonore;
use App\Services\Jeu\CarteDuMonde;
use App\Services\Jeu\ImageService;
use App\Systemes\Registre;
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
        private readonly ImageService $images,
        // Le jeu de cette table. Les regles chiffrees vivent la-bas, pas
        // ici : paliers de langue, bornes de l'ame, destins sans retour. Le
        // MJ declare, le systeme compte, et les recopier ferait deux verites.
        private readonly Registre $systemes,
        // L'autorite finale sur les acquisitions : le MJ a eu sa chance de
        // corriger dans la boucle, ce qui reste sans source est retire ici.
        private readonly GardeDesAcquisitions $acquisitions,
        // Les jets DIFFERES de la cloture : toujours le serveur qui tire,
        // jamais le MJ, et apres la narration, donc sans qu'il connaisse le
        // resultat en ecrivant.
        private readonly DiceRoller $des,
        // La carte du monde : le MJ declare les routes et les positions,
        // le serveur cree les lieux et leur choisit une place, une fois
        // pour toutes.
        private readonly CarteDuMonde $carteDuMonde,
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

        // Le MJ rend parfois une section sous le mauvais TYPE : une chaine
        // la ou un tableau est attendu, constate sur Haiku au tour 20 d'une
        // partie longue. L'exception arrivait APRES l'appel paye et mettait
        // le tour en echec : la section illisible devient un rejet, le
        // reste de la cloture s'applique.
        foreach ([
            'messages_prives', 'modifications_personnages', 'journal',
            'compagnons', 'menaces', 'jets_reveles', 'jets_differes',
        ] as $section) {
            if (isset($cloture[$section]) && ! is_array($cloture[$section])) {
                $rejets[] = "Section « {$section} » illisible : un tableau etait attendu.";
                unset($cloture[$section]);
            }
        }

        // AVANT la transaction : une acquisition sans source ne s'applique
        // pas, meme si le MJ a ignore les refus de la boucle. Le journal de
        // la MEME cloture compte comme source : il est lu ici, pas encore
        // ecrit, et c'est voulu, la trace precede l'objet.
        $cloture = $this->acquisitions->filtrer($tour, $cloture, $rejets);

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

            // APRES le journal : un lieu journalise vient d'entrer sur la
            // carte, et la route declaree le retrouve par son nom.
            $compteurs['carte'] = $this->carte(
                $campagne, (array) ($cloture['carte'] ?? []),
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

            // Les jets dont l'effet n'est pas pour ce tour : tires ICI,
            // apres que la narration est ecrite, donc sans que le MJ ait pu
            // connaitre le resultat. Il le decouvre au prochain tour, dans
            // le rappel des jets caches.
            $this->tirerLesJetsDifferes(
                $tour, $campagne, $cloture['jets_differes'] ?? [], $rejets,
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
                'combat' => $fini ? null : $this->combatValide(
                    $combat,
                    (array) $campagne->combatEnCours(),
                ),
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

        $ambiance = $cloture['ambiance'] ?? null;

        if (is_string($ambiance) && trim($ambiance) !== '') {
            $ambiance = trim($ambiance);

            // Verifie contre le catalogue REEL, pas contre l'enum du
            // schema : un nom invente jouerait un fichier qui n'existe
            // pas, et le lecteur de chaque joueur echouerait en silence.
            if (app(AmbianceSonore::class)->valide($ambiance)) {
                $campagne->forceFill([
                    'ambiance' => $ambiance === 'silence' ? null : $ambiance,
                ])->save();

                $change = true;
            }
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
     * @param  array<string, mixed>  $precedent  Le combat tel qu'il etait.
     * @return array<string, mixed>
     */
    private function combatValide(array $combat, array $precedent): array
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

        // Le plan se GARDE d'un round sur l'autre : le terrain ne bouge
        // pas, et le faire redecrire a chaque round se paierait en tokens
        // de sortie pour rien. Le MJ ne renvoie donc que les positions.
        $plan = $this->planValide(
            (array) ($combat['plan'] ?? []),
            (array) ($precedent['plan'] ?? []),
        );

        // Des positions sans plan etaient jetees en silence. Or le plan est
        // la seule structure qui ne s'aplatit pas pour un modele a cloture
        // allegee (c'est une grille), et meme un modele complet peut poser
        // les pions avant le terrain : le serveur pose alors une grille
        // simple, taillee sur les cases declarees, et le MJ n'a plus qu'a
        // placer les pions (audit Haiku du 8 decembre 2026).
        $positionsDeclarees = (array) ($combat['positions'] ?? []);

        if ($plan === null && $positionsDeclarees !== []) {
            $plan = $this->planParDefaut($positionsDeclarees);
        }

        return array_filter([
            'ordre' => $ordre,
            'adversaires' => $adversaires,
            'plan' => $plan,
            'positions' => $plan === null
                ? []
                : $this->positionsValides((array) ($combat['positions'] ?? []), $plan),
        ], fn ($valeur) => $valeur !== null && $valeur !== []);
    }

    /**
     * Le terrain, borne avant d'etre dessine.
     *
     * Ce que le MJ renvoie finit sur l'ecran des joueurs : une grille de
     * mille cases de cote bloquerait le navigateur, et une case hors du
     * plan dessinerait un pion dans le vide. Rien d'invente ici, seulement
     * refuse ou ramene dans les bornes.
     *
     * @param  array<string, mixed>  $declare
     * @param  array<string, mixed>  $precedent
     * @return array<string, mixed>|null
     */
    private function planValide(array $declare, array $precedent): ?array
    {
        $source = $declare === [] ? $precedent : $declare;

        $largeur = (int) ($source['largeur'] ?? 0);
        $hauteur = (int) ($source['hauteur'] ?? 0);

        if ($largeur < 3 || $hauteur < 3) {
            return null;
        }

        $largeur = min($largeur, ToolRegistry::PLAN_COTE_MAX);
        $hauteur = min($hauteur, ToolRegistry::PLAN_COTE_MAX);

        $decor = [];

        foreach ((array) ($source['decor'] ?? []) as $brut) {
            if (! is_array($brut)) {
                continue;
            }

            $type = trim((string) ($brut['type'] ?? ''));

            if (! in_array($type, ['mur', 'eau', 'difficile', 'couvert'], true)) {
                continue;
            }

            $cases = array_values(array_filter(
                array_map(
                    fn ($c) => $this->caseDansLePlan((string) $c, $largeur, $hauteur),
                    (array) ($brut['cases'] ?? []),
                ),
            ));

            if ($cases !== []) {
                $decor[] = array_filter([
                    'type' => $type,
                    'cases' => $cases,
                    'nom' => trim((string) ($brut['nom'] ?? '')) ?: null,
                ], fn ($v) => $v !== null);
            }
        }

        // L'echelle sert a lire une distance en metres : une valeur nulle
        // ou absurde rendrait « a 0 m » de tout, partout.
        $echelle = (float) ($source['echelle_m'] ?? 0);

        return [
            'largeur' => $largeur,
            'hauteur' => $hauteur,
            'echelle_m' => $echelle > 0 && $echelle <= 100 ? $echelle : 1.5,
            'decor' => $decor,
        ];
    }

    /**
     * La grille que le serveur pose quand des pions arrivent sans terrain.
     *
     * Taillee sur les cases declarees pour qu'aucun pion ne tombe hors du
     * plan, bornee comme un plan du MJ, sans decor : le decor appartient a
     * la prose tant que personne ne l'a dessine.
     *
     * @param  array<int, mixed>  $positions
     * @return array<string, mixed>
     */
    private function planParDefaut(array $positions): array
    {
        $largeur = 8;
        $hauteur = 6;

        foreach ($positions as $position) {
            if (! is_array($position)) {
                continue;
            }

            $case = strtoupper(trim((string) ($position['case'] ?? '')));

            if (preg_match('/^([A-Z])([0-9]{1,2})$/', $case, $prise) === 1) {
                $largeur = max($largeur, ord($prise[1]) - 64);
                $hauteur = max($hauteur, (int) $prise[2]);
            }
        }

        return [
            'largeur' => min($largeur, ToolRegistry::PLAN_COTE_MAX),
            'hauteur' => min($hauteur, ToolRegistry::PLAN_COTE_MAX),
            'echelle_m' => 1.5,
            'decor' => [],
        ];
    }

    /**
     * Les pions, un par nom, sur des cases qui existent.
     *
     * @param  array<int, mixed>  $declare
     * @param  array<string, mixed>  $plan
     * @return array<int, array<string, mixed>>
     */
    private function positionsValides(array $declare, array $plan): array
    {
        $positions = [];

        foreach ($declare as $brut) {
            if (! is_array($brut)) {
                continue;
            }

            $nom = trim((string) ($brut['nom'] ?? ''));
            $case = $this->caseDansLePlan(
                (string) ($brut['case'] ?? ''),
                (int) $plan['largeur'],
                (int) $plan['hauteur'],
            );

            if ($nom === '' || $case === null || isset($positions[$nom])) {
                continue;
            }

            $camp = trim((string) ($brut['camp'] ?? ''));

            $positions[$nom] = array_filter([
                'nom' => $nom,
                'case' => $case,
                'camp' => in_array($camp, ['allie', 'ennemi'], true) ? $camp : null,
            ], fn ($v) => $v !== null);
        }

        return array_values($positions);
    }

    /**
     * « B2 » si la case existe, null sinon.
     *
     * Les colonnes vont de A a T, soit les vingt cases du plan maximum :
     * une seule lettre, parce qu'une grille qui demanderait « AA » aurait
     * depuis longtemps cesse d'etre lisible.
     */
    private function caseDansLePlan(string $case, int $largeur, int $hauteur): ?string
    {
        $case = strtoupper(trim($case));

        if (preg_match('/^([A-Z])([0-9]{1,2})$/', $case, $m) !== 1) {
            return null;
        }

        $colonne = ord($m[1]) - ord('A') + 1;
        $ligne = (int) $m[2];

        return $colonne >= 1 && $colonne <= $largeur && $ligne >= 1 && $ligne <= $hauteur
            ? $case
            : null;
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
    /**
     * Tire les jets DIFFERES declares dans la cloture.
     *
     * Toujours le serveur qui tire, et apres la narration : le MJ a grave
     * sa table des issues dans une cloture qu'il ne peut plus reecrire, et
     * il ne decouvre le resultat qu'au tour suivant. C'est une equite plus
     * stricte qu'un jet cache ordinaire, ou il voyait le resultat avant
     * d'ecrire. Jamais bloquant : une declaration illisible devient un
     * rejet journalise, le reste de la cloture s'applique.
     *
     * @param  array<int, mixed>  $declarations
     * @param  array<int, string>  $rejets
     */
    private function tirerLesJetsDifferes(
        Turn $tour,
        Campaign $campagne,
        array $declarations,
        array &$rejets,
    ): void {
        foreach ($declarations as $declaration) {
            if (! is_array($declaration)) {
                $rejets[] = 'Jet differe illisible : un objet etait attendu.';

                continue;
            }

            $expression = trim((string) ($declaration['expression'] ?? ''));
            $raison = trim((string) ($declaration['raison'] ?? ''));

            if ($expression === '' || $raison === '') {
                $rejets[] = 'Jet differe refuse : il faut une expression ET une '
                    .'raison portant la table des issues.';

                continue;
            }

            $personnage = isset($declaration['personnage'])
                ? $campagne->characters()
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $declaration['personnage']))])
                    ->first()
                : null;

            try {
                $jet = $this->des->lancer(
                    expression: $expression,
                    difficulte: isset($declaration['difficulte']) ? (int) $declaration['difficulte'] : null,
                    raison: $raison,
                );
            } catch (\InvalidArgumentException $e) {
                $rejets[] = "Jet differe « {$expression} » refuse : ".$e->getMessage();

                continue;
            }

            // Secret, et JAMAIS diffuse : le resultat n'existe pour
            // personne avant sa revelation, pas meme pour le MJ de ce tour.
            $campagne->diceRolls()->create([
                ...$jet->pourLaBase(),
                'turn_id' => $tour->id,
                'character_id' => $personnage?->id,
                'secret' => true,
            ]);
        }
    }

    /**
     * @param  array<int, int|string>  $ids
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

        // `xp` seul : l'argent n'a pas la meme monnaie d'un jeu a l'autre,
        // et il est compte par le systeme, avec le reste de ce qui lui est
        // propre.
        foreach (['xp'] as $champ) {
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

        // Ce que CE jeu compte a la place du MJ : la barre d'ame, les
        // talents, les points de langue. Le moteur ne sait pas ce que ces
        // mots veulent dire, et c'est voulu : un second jeu n'a ni barre ni
        // talents, mais des emplacements de sorts et des etats.
        [$propres, $refusDuSysteme] = $this->systemes
            ->pourLaPartie($personnage->campaign)
            ->appliquerAuPersonnage($fiche, $modification);

        $diff = [...$diff, ...$propres];
        $refus = [...$refus, ...$refusDuSysteme];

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
        $systeme = $this->systemes->pourLaPartie($personnage->campaign);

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

        // Une epee trouvee dans un coffre obeit aux memes tables que celle
        // du depart. Sans ce passage, la creation corrigeait les chiffres
        // et le jeu les laissait inventer : un butin de trois heures de
        // seance echappait a la regle que la fiche initiale respectait.
        if (isset($diff['inventaire_ajoute']) || isset($diff['inventaire_retire'])) {
            $redresses = [];

            $fiche['inventaire'] = $systeme->normaliserLInventaire(
                (array) ($fiche['inventaire'] ?? []),
                $redresses,
            );

            foreach ($redresses as $correction) {
                Log::info('Equipement remis d\'accord avec les regles', [
                    'personnage' => $personnage->id,
                    'correction' => $correction,
                ]);
            }
        }

        // Certaines fins ne dependent pas de la vigilance du MJ : 0 PV tue,
        // le fond de la barre d'Ombre fait passer a l'Ennemi. Lesquelles, et
        // a quelles conditions, c'est au jeu de le dire.
        $statut = $systeme->destinImpose($fiche, $statut) ?? $statut;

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
            'compact_line' => $systeme->ligneDEtat($personnage->name, $fiche),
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
            // Fige a l'ECRITURE : relire le jeu par la partie au moment de
            // la lecture ferait changer le passe d'une campagne terminee si
            // sa version de regles bougeait apres coup.
            'systeme' => $this->systemes->pourLaPartie($personnage->campaign)->cle(),
            'name' => $personnage->name,
            // Memes raisons qu'a l'epilogue : ces trois rubriques n'ont pas
            // les memes noms d'un jeu a l'autre.
            ...$this->systemes->pourLaPartie($personnage->campaign)
                ->identiteDeChronique($fiche),
            // La presentation vient du jeu : ecrite ici, elle annoncait le
            // « role » d'un personnage, et rendait « aventurier » pour tout
            // jeu qui n'a pas ce mot-la.
            'acts' => sprintf(
                '%s, %s. %s au cours de « %s ».',
                $personnage->name,
                $this->systemes->pourLaPartie($personnage->campaign)->presentation($fiche),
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

        // Ce qui partira a la table une fois tout ecrit : le type et le
        // titre, rien de plus. Un seul avis pour un tour qui pose un lieu
        // et trois PNJ, plutot que quatre notifications a la file.
        $annonces = [];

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

            // Un lieu journalise N'ENTRE PLUS sur la carte de lui-meme
            // (realisme demande le 8 decembre 2026) : entendre parler d'une
            // ville ne dit pas ou elle est. Un lieu ne gagne une position
            // que DECOUVERT : la compagnie s'y trouve (`carte.positions`,
            // pose d'ouverture) ou on lui a indique le chemin
            // (`carte.liens`). Les seulement evoques restent au journal, et
            // la modale les liste en marge, sans point.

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
                    // Un statut omis ne defait pas celui qui existe : revoir
                    // un PNJ sans redire « vivant » ne doit pas effacer
                    // l'etiquette, et une quete accomplie le reste.
                    'status' => $entree['statut'] ?? $existante?->status,
                    'meta' => $meta !== [] ? $meta : null,
                ],
            );

            $annonces[] = [
                'type' => $type->value,
                'libelle' => $type->libelle(),
                'titre' => (string) ($entree['titre'] ?? $cle),
                // Revoir un PNJ met a jour son entree : ce n'est pas une
                // decouverte, et l'avis ne doit pas le presenter comme
                // telle.
                'nouvelle' => $existante === null,
            ];

            $compte++;
        }

        if ($annonces !== []) {
            JournalEnrichi::dispatch($campagne, $annonces);
        }

        return $compte;
    }

    /*
    |---------------------------------------------------------------------
    | La carte du monde
    |---------------------------------------------------------------------
    */

    /**
     * Routes et positions declarees a la cloture.
     *
     * Le MJ dit « telle route relie tel lieu a tel autre, tel personnage
     * est ici », quelques tokens quand quelque chose change, zero sinon.
     * Le serveur cree les lieux manquants et leur choisit une place, une
     * fois pour toutes : rien ne bouge jamais sur une carte.
     *
     * Un personnage inconnu ne pose rien : on n'invente pas plus un
     * personnage pour la carte qu'ailleurs.
     *
     * @param  array<string, mixed>  $carte
     */
    private function carte(Campaign $campagne, array $carte): int
    {
        $compte = 0;

        foreach ((array) ($carte['liens'] ?? []) as $lien) {
            if (! is_array($lien)) {
                continue;
            }

            $de = trim((string) ($lien['de'] ?? ''));
            $vers = trim((string) ($lien['vers'] ?? ''));

            if ($de === '' || $vers === '') {
                continue;
            }

            $this->carteDuMonde->relier($campagne, $de, $vers);
            $compte++;
        }

        foreach ((array) ($carte['positions'] ?? []) as $position) {
            if (! is_array($position)) {
                continue;
            }

            $personnage = trim((string) ($position['personnage'] ?? ''));
            $lieu = trim((string) ($position['lieu'] ?? ''));

            if ($personnage === '' || $lieu === '') {
                continue;
            }

            $this->carteDuMonde->positionner($campagne, $personnage, $lieu);
            $compte++;
        }

        foreach ((array) ($carte['faits'] ?? []) as $fait) {
            if (! is_array($fait)) {
                continue;
            }

            $lieu = trim((string) ($fait['lieu'] ?? ''));
            $texte = trim((string) ($fait['texte'] ?? ''));

            if ($lieu === '' || $texte === '') {
                continue;
            }

            $this->carteDuMonde->annoter($campagne, $lieu, $texte);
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
