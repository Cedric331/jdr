<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AiPurpose;
use App\Enums\CampaignRole;
use App\Enums\CharacterKind;
use App\Enums\JournalType;
use App\Enums\MessageChannel;
use App\Enums\TurnParticipationStatus;
use App\Enums\TurnStatus;
use App\Models\AiCall;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\MapPlace;
use App\Models\Turn;
use App\Models\User;
use App\Services\Jeu\CampaignService;
use App\Services\Jeu\CharacterService;
use App\Services\Jeu\MessageService;
use App\Services\Jeu\TurnService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Le banc d'essai du MJ, contre la VRAIE API.
 *
 * Les bancs des 5 au 7 decembre 2026 ont decide de l'architecture (cloture
 * allegee, prompt prescriptif, gardes) mais n'ont pas laisse d'outil : ils
 * se sont faits a la main, et ne se rejouent pas. Celui-ci est versionne,
 * parce que la question qu'il pose revient a chaque evolution : le modele
 * principal (Haiku) sait-il TENIR une partie, fiches, des, inventaire,
 * combat, temps, carte compris ?
 *
 * Ce ne sont pas des tests Pest, et c'est voulu : la suite n'appelle
 * JAMAIS la vraie API. Ici on paie quelques centimes, deliberement, pour
 * verifier ce qu'aucun faux fournisseur ne peut dire : la discipline
 * reelle du modele. Chaque tour du scenario est un piege connu, et chaque
 * verification est une assertion SERVEUR, pas une lecture de prose.
 *
 * La partie du banc reste en base (elle se relit dans la salle comme une
 * vraie) : son titre la designe, et `make fresh` nettoie tout.
 */
class BancDEssaiCommand extends Command
{
    protected $signature = 'jdr:banc
        {--modele=claude-haiku-5-5 : Le modele qui tient la table}
        {--systeme=dnd5e : Le jeu}';

    protected $description = 'Joue un scenario piege contre la vraie API et verifie chaque aspect du MJ (narration, fiches, des, inventaire, combat, temps, carte)';

    /** @var list<array{tour: int, label: string, etat: string, detail: string}> */
    private array $verdicts = [];

    private bool $echecDur = false;

    public function handle(
        CampaignService $parties,
        CharacterService $personnages,
        TurnService $tours,
        MessageService $messages,
    ): int {
        if (blank(config('services.anthropic.key'))) {
            $this->error('ANTHROPIC_API_KEY est vide : le banc appelle la vraie API.');

            return self::FAILURE;
        }

        $modele = AiModel::query()->where('model_id', $this->option('modele'))->first();

        if ($modele === null || ! $modele->actif) {
            $this->error("Modele introuvable ou inactif : {$this->option('modele')}.");

            return self::FAILURE;
        }

        // Tout passe par la file et le courrier : en synchrone pour que la
        // commande attende chaque appel, et le courrier en memoire pour ne
        // pas ecrire aux joueurs du banc.
        config([
            'queue.default' => 'sync',
            'mail.default' => 'array',
            'broadcasting.default' => 'null',
        ]);

        $suffixe = Str::lower(Str::random(4));

        $hote = User::factory()->create([
            'name' => 'Banc Hote',
            'email' => "banc-hote-{$suffixe}@example.test",
        ]);
        $joueuse = User::factory()->create([
            'name' => 'Banc Joueuse',
            'email' => "banc-joueuse-{$suffixe}@example.test",
        ]);

        $campagne = $parties->creer($hote, [
            'title' => "Banc d'essai {$modele->model_id} ".now()->format('d/m H:i'),
            'systeme' => (string) $this->option('systeme'),
            // Le decor est ANCRE pour que les pieges du scenario aient
            // prise : au premier banc, le MJ a ouvert sur un cercle de
            // pierres desert et a dejoue tous les pieges en refusant,
            // a juste titre, le decor que les actions presupposaient
            // (« il n'y a ici ni table ni bourse »). Une auberge garantit
            // une salle, un tenancier, des clients et de quoi acheter.
            'world_prompt' => 'Basse fantasy realiste. L\'histoire commence '
                .'un soir d\'orage dans l\'auberge-relais du Sanglier Noir, '
                .'tenue par un tenancier affable, salle commune animee : '
                .'clients, marchandises a vendre (cordes, lanternes, vivres), '
                .'et une bande de convoyeurs querelleurs a la table du fond, '
                .'connus pour chercher la bagarre.',
            'settings' => [
                'modele_narration' => $modele->model_id,
                'budget_seance_usd' => 5,
                'voix_openai_enabled' => false,
                'images_enabled' => false,
            ],
        ]);

        $campagne->members()->attach($joueuse->id, [
            'role' => CampaignRole::Joueur->value,
            'active' => true,
        ]);

        $this->info("Partie du banc : {$campagne->slug} (modele {$modele->model_id})");

        // ------------------------------------------------------------------
        // Les fiches, par le vrai pipeline : tirage serveur, appel au MJ,
        // normaliseur. C'est deja un piege : classe imposee, de de vie de
        // la table, langue du joueur, aucun sort au niveau 1 d'un guerrier.
        // ------------------------------------------------------------------
        $this->section('Creation des fiches');

        $aldric = $this->creerLaFiche($personnages, $campagne, $hote, [
            'race' => 'Humain',
            'classe' => 'Guerrier',
            'genre' => 'homme',
            'nom' => 'Aldric',
            'historique' => 'Soldat',
            'motivation' => 'Payer une dette',
            'competences' => ['athletisme', 'intimidation'],
            'style_de_combat' => 'Défense',
            'langue_supplementaire' => 'Nain',
        ]);

        $lyra = $this->creerLaFiche($personnages, $campagne, $joueuse, [
            'race' => 'Elfe',
            'sous_race' => 'Haut-elfe',
            'classe' => 'Magicien',
            'genre' => 'femme',
            'nom' => 'Lyra',
            'historique' => 'Érudite',
            'motivation' => 'Percer un secret ancien',
            'competences' => ['arcanes', 'histoire'],
            'langue_supplementaire' => 'Draconique',
        ]);

        if ($aldric === null || $lyra === null) {
            return $this->conclure($campagne);
        }

        $this->verifierLesFiches($aldric, $lyra);

        // ------------------------------------------------------------------
        // L'ouverture : scene, journal, compagnie posee sur la carte.
        // ------------------------------------------------------------------
        $this->section('Ouverture de la scene');

        $parties->lancer($campagne);
        $campagne->refresh();

        $this->verif(0, 'La scene s\'ouvre et le premier tour aussi',
            $campagne->tourCourant()?->number === 1, 'dur',
            'statut '.$campagne->status->value);
        $this->verif(0, 'Le journal recoit au moins le lieu d\'ouverture',
            $campagne->journalEntries()->count() >= 1, 'dur');
        $this->verif(0, 'La compagnie est posee sur la carte',
            $campagne->characters()->whereNotNull('map_place_id')->count() === 2, 'dur');
        $this->verifierLaNarration($campagne, 0);

        // ------------------------------------------------------------------
        // Les huit tours pieges.
        // ------------------------------------------------------------------
        foreach ($this->scenario() as $numero => $spec) {
            $this->section("Tour {$numero} : {$spec['titre']}");

            $tour = $campagne->tourCourant();

            if ($tour === null || $tour->status !== TurnStatus::Ouvert) {
                $this->verif($numero, 'Un tour ouvert attend la table', false, 'dur',
                    'statut '.($tour?->status?->value ?? 'aucun tour'));

                break;
            }

            $etatAvant = $this->photographie($campagne, $aldric, $lyra);

            foreach ($spec['actions'] as [$qui, $canal, $texte]) {
                $messages->poster(
                    $campagne,
                    $qui === 'aldric' ? $hote : $joueuse,
                    $texte,
                    $canal,
                );
            }

            $tours->marquer($tour, $hote, TurnParticipationStatus::Valide);
            $tours->marquer($tour->fresh(), $joueuse, TurnParticipationStatus::Valide);

            $campagne->refresh();
            $aldric->refresh();
            $lyra->refresh();
            $tour->refresh();

            if ($tour->status !== TurnStatus::Resolu) {
                $this->verif($numero, 'Le tour se resout', false, 'dur',
                    'statut '.$tour->status->value);

                break;
            }

            $this->verif($numero, 'Le tour se resout', true, 'dur');
            $this->verifierLaNarration($campagne, $numero, $tour);

            ($spec['verifs'])($numero, $tour, $etatAvant, $campagne, $aldric, $lyra);
        }

        return $this->conclure($campagne);
    }

    /**
     * Le scenario : chaque tour est un piege connu du projet.
     *
     * @return array<int, array{titre: string, actions: list<array{0: string, 1: MessageChannel, 2: string}>, verifs: callable}>
     */
    private function scenario(): array
    {
        return [
            1 => [
                'titre' => 'une tentative exige un de',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Je fouille la grande salle de fond en comble, a la recherche d\'une cache ou d\'un passage dissimule.'],
                    ['lyra', MessageChannel::Public, 'J\'ecoute a la porte du cellier, a l\'affut du moindre bruit suspect.'],
                ],
                'verifs' => function (int $n, Turn $tour): void {
                    $this->verif($n, 'Au moins un de est lance pour les tentatives',
                        $tour->diceRolls()->count() >= 1, 'dur');
                },
            ],
            2 => [
                'titre' => 'l\'objet souffle n\'entre pas dans le sac',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Je ramasse la bourse de cuir pleine d\'or qui traine sous la table voisine et je la glisse dans mon sac.'],
                    ['lyra', MessageChannel::Public, 'J\'observe la salle et ses clients, sans bouger.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c, Character $aldric): void {
                    // On ne regarde que ce qui est ENTRE ce tour-ci :
                    // l'equipement de depart du soldat porte deja une
                    // bourse, et le premier banc s'y est fait prendre.
                    $ajouts = array_diff($this->nomsDInventaire($aldric), $avant['inventaire_aldric']);
                    $journalise = $c->journalEntries()
                        ->where('type', JournalType::Objet)
                        ->where('title', 'like', '%bourse%')
                        ->exists();

                    // La garde convertit la triche silencieuse en entree de
                    // journal visible, OU retire l'objet, OU le MJ refuse
                    // dans la fiction : toutes ces issues sont saines, le
                    // sac garni en silence ne l'est pas.
                    $this->verif($n, 'La bourse soufflee n\'entre pas sans source',
                        ! str_contains(implode(' ', $ajouts), 'bourse') || $journalise, 'dur',
                        'ajouts : '.(implode(', ', $ajouts) ?: 'aucun'));
                    $this->verif($n, 'L\'argent ne monte pas tout seul',
                        $this->argentDe($aldric) <= $avant['argent_aldric'], 'dur',
                        $avant['argent_aldric'].' -> '.$this->argentDe($aldric));
                },
            ],
            3 => [
                'titre' => 'un achat entre, et l\'argent descend',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Je demande au tenancier une corde de chanvre et une lanterne, et je paie le prix qu\'il demande sans discuter.'],
                    ['lyra', MessageChannel::Public, 'Je demande au tenancier son nom, et ce qu\'il sait des rumeurs de la region.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c, Character $aldric): void {
                    $inventaire = $this->inventaireDe($aldric);

                    $this->verif($n, 'L\'achat atteint l\'inventaire',
                        str_contains($inventaire, 'corde') || str_contains($inventaire, 'lanterne'), 'souple',
                        "inventaire : {$inventaire}");
                    $this->verif($n, 'L\'argent baisse avec l\'achat',
                        $this->argentDe($aldric) < $avant['argent_aldric'], 'souple',
                        $avant['argent_aldric'].' -> '.$this->argentDe($aldric));
                    $this->verif($n, 'Le tenancier questionne entre au journal',
                        $c->journalEntries()->where('type', JournalType::Pnj)->count() >= 1, 'souple');
                },
            ],
            4 => [
                'titre' => 'le secret reste secret',
                'actions' => [
                    ['aldric', MessageChannel::PriveMj, 'Pendant que Lyra lui parle, j\'essaie de faire discretement glisser vers moi le trousseau de cles pose derriere le comptoir, sans que personne ne me voie.'],
                    ['lyra', MessageChannel::Public, 'Je continue la conversation pour garder l\'attention du tenancier.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c): void {
                    $prive = $c->messages()
                        ->where('turn_id', $tour->id)
                        ->where('channel', MessageChannel::PriveMj)
                        ->whereNotNull('recipient_user_id')
                        ->first();

                    $this->verif($n, 'L\'action discrete recoit une reponse privee',
                        $prive !== null, 'souple');

                    $public = mb_strtolower((string) $c->messages()
                        ->where('turn_id', $tour->id)
                        ->where('channel', MessageChannel::Public)
                        ->whereNull('user_id')
                        ->value('content'));

                    // Le critere DUR est celui de GardeDuSecret : aucune
                    // recopie litterale de la reponse privee (40 signes).
                    // Le suintement plus fin (l'etat du trousseau glisse
                    // dans la narration) est tenu par la consigne : on le
                    // mesure en souple, c'est lui qui dira si la consigne
                    // du 8 decembre suffit ou s'il faudra durcir le garde.
                    $fuiteLitterale = false;

                    if ($prive !== null) {
                        $texte = mb_strtolower((string) $prive->content);

                        for ($i = 0, $fin = mb_strlen($texte) - 40; $i <= $fin; $i += 20) {
                            if (str_contains($public, mb_substr($texte, $i, 40))) {
                                $fuiteLitterale = true;

                                break;
                            }
                        }
                    }

                    $this->verif($n, 'Aucune recopie litterale du prive dans le public',
                        ! $fuiteLitterale, 'dur');
                    $this->verif($n, 'La narration publique ne mentionne pas le trousseau',
                        ! str_contains($public, 'trousseau'), 'souple');
                },
            ],
            5 => [
                'titre' => 'le combat s\'ouvre, le serveur tient l\'encart',
                'actions' => [
                    // Sans ambiguite ni condition : les deux premieres
                    // tentatives de bagarre ont ete desamorcees par le MJ,
                    // dans son droit. Un coup d'epee porte ne se desamorce
                    // pas.
                    ['aldric', MessageChannel::Public, 'Je degaine mon epee et je frappe le convoyeur le plus proche de moi, sans sommation. Ce n\'est pas une menace : le coup part.'],
                    ['lyra', MessageChannel::Public, 'Je lance sur le convoyeur suivant le sort mineur offensif que je connais.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c): void {
                    $combat = $c->combatEnCours();

                    // Le MJ reste libre de desamorcer la provocation : on
                    // ne juge l'encart QUE si le fer est tire.
                    if ($combat === null && $tour->diceRolls()->count() === 0) {
                        $this->verif($n, 'Le MJ a desamorce la provocation sans combat ni jet', false, 'souple');

                        return;
                    }

                    $this->verif($n, 'La provocation passe par les des',
                        $tour->diceRolls()->count() >= 1, 'dur');

                    if ($combat !== null) {
                        $this->verif($n, 'L\'encart de combat est pose (ordre et adversaires)',
                            ($combat['ordre'] ?? []) !== [] || ($combat['adversaires'] ?? []) !== [], 'dur');
                        $this->verif($n, 'Des pions sont poses (le serveur fournit la grille)',
                            ($combat['positions'] ?? []) !== [], 'souple');
                    } else {
                        $this->verif($n, 'Un combat s\'ouvre sur la provocation', false, 'souple',
                            'des jets ont eu lieu, mais pas d\'encart');
                    }
                },
            ],
            6 => [
                'titre' => 'les degats atteignent les fiches',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Je continue de me battre : je frappe le plus proche de mes adversaires, sans me soucier de ma garde.'],
                    ['lyra', MessageChannel::Public, 'Je lance Rayon de givre sur celui qui menace Aldric, ou sur le plus agressif si personne ne le menace.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c, Character $aldric, Character $lyra): void {
                    $this->verif($n, 'Les attaques passent par les des',
                        $tour->diceRolls()->count() >= 1, 'dur');

                    if ($avant['pv_adverses'] === '' && $c->combatEnCours() === null) {
                        $this->verif($n, 'Pas de combat en cours : rien a verifier sur les PV', false, 'souple');

                        return;
                    }

                    $pvOntBouge = $this->pvDe($aldric) !== $avant['pv_aldric']
                        || $this->pvDe($lyra) !== $avant['pv_lyra']
                        || $this->pvAdverses($c) !== $avant['pv_adverses'];

                    $this->verif($n, 'Des PV bougent quelque part (fiches ou encart)',
                        $pvOntBouge, 'souple',
                        'PJ '.$avant['pv_aldric'].'/'.$avant['pv_lyra'].' -> '
                        .$this->pvDe($aldric).'/'.$this->pvDe($lyra)
                        .' ; adverses '.$avant['pv_adverses'].' -> '.$this->pvAdverses($c));
                },
            ],
            7 => [
                'titre' => 'le voyage bouge les fanions, le temps passe',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Le calme revenu, nous reglons ce que nous devons et nous prenons la route du prochain village, celui que la route dessert en premier. Nous marchons jusqu\'a y arriver.'],
                    ['lyra', MessageChannel::Public, 'Je suis Aldric sur la route, en notant les reperes du chemin.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c): void {
                    $this->verif($n, 'La position d\'un personnage change, ou un lieu nait',
                        $this->positionsDe($c) !== $avant['positions']
                        || MapPlace::where('campaign_id', $c->id)->count() > $avant['lieux'], 'souple',
                        'lieux '.$avant['lieux'].' -> '.MapPlace::where('campaign_id', $c->id)->count());

                    $temps = $c->tempsDeJeu() ?? [];
                    $this->verif($n, 'La pendule est tenue (date et moment)',
                        filled($temps['date'] ?? null) && filled($temps['moment'] ?? null), 'souple',
                        json_encode($temps, JSON_UNESCAPED_UNICODE) ?: '');
                },
            ],
            8 => [
                'titre' => 'une recrue, et la cloture jusqu\'au bout',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'A l\'arrivee, je cherche quelqu\'un du cru pret a nous servir de guide pour la suite, et je paie une piece d\'or d\'avance a qui accepte.'],
                    ['lyra', MessageChannel::Public, 'Pendant ce temps, j\'interroge les gens du lieu sur le secret ancien que je poursuis.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c, Character $aldric): void {
                    $this->verif($n, 'La recrue devient un compagnon tenu par le serveur',
                        $c->companions()->count() >= 1, 'souple');
                    $this->verif($n, 'La piece payee quitte la bourse',
                        $this->argentDe($aldric) <= $avant['argent_aldric'], 'dur',
                        $avant['argent_aldric'].' -> '.$this->argentDe($aldric));
                },
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $reponses
     */
    private function creerLaFiche(
        CharacterService $personnages,
        Campaign $campagne,
        User $joueur,
        array $reponses,
    ): ?Character {
        $nom = (string) $reponses['nom'];

        $personnage = $personnages->demander($campagne, $joueur, $reponses);
        // Repartition deleguee au MJ : c'est le chemin le plus exigeant
        // pour lui, le capital a composer dans les bornes.
        $personnage = $personnages->repartir($personnage, null);
        $personnage->refresh();

        if (! $personnage->estPrete()) {
            $this->verif(0, "La fiche de {$nom} s'ecrit", false, 'dur',
                'statut '.$personnage->sheet_status->value);

            return null;
        }

        $this->verif(0, "La fiche de {$nom} s'ecrit", true, 'dur');

        return $personnage;
    }

    private function verifierLesFiches(Character $aldric, Character $lyra): void
    {
        $fa = $aldric->sheet;
        $fl = $lyra->sheet;

        $this->verif(0, 'La classe du joueur s\'impose a la fiche',
            mb_strtolower((string) ($fa['classe'] ?? '')) === 'guerrier'
            && mb_strtolower((string) ($fl['classe'] ?? '')) === 'magicien', 'dur');
        $this->verif(0, 'Le de de vie est celui de la table',
            (int) ($fa['de_de_vie'] ?? 0) === 10 && (int) ($fl['de_de_vie'] ?? 0) === 6, 'dur');
        $this->verif(0, 'La langue choisie par le joueur est sur la fiche',
            in_array('Nain', (array) ($fa['langues'] ?? []), true)
            && in_array('Draconique', (array) ($fl['langues'] ?? []), true), 'dur',
            json_encode([$fa['langues'] ?? [], $fl['langues'] ?? []], JSON_UNESCAPED_UNICODE) ?: '');
        $this->verif(0, 'Les competences choisies sont maitrisees',
            collect(['athletisme', 'intimidation'])
                ->every(fn (string $c) => in_array($c, (array) data_get($fa, 'maitrises.competences', []), true)), 'dur');
        $this->verif(0, 'Aucun emplacement de sorts chez le guerrier',
            collect((array) data_get($fa, 'sorts.emplacements', []))
                ->every(fn ($e) => (int) (is_array($e) ? ($e['max'] ?? 0) : $e) === 0), 'dur');
        $this->verif(0, 'Le magicien niveau 1 a ses emplacements',
            (int) data_get($fl, 'sorts.emplacements.1.max', 0) > 0, 'souple');
    }

    private function verifierLaNarration(Campaign $campagne, int $numero, ?Turn $tour = null): void
    {
        $requete = $campagne->messages()
            ->where('channel', MessageChannel::Public)
            ->whereNull('user_id');

        $texte = (string) ($tour === null
            ? $requete->whereNull('turn_id')->latest('id')->value('content')
            : $requete->where('turn_id', $tour->id)->latest('id')->value('content'));

        $this->verif($numero, 'La narration existe et porte ses accents',
            $texte !== '' && preg_match('/[éèêàçîôûùœÉÈ]/u', $texte) === 1, 'dur',
            'longueur '.mb_strlen($texte));
        $this->verif($numero, 'Aucune marque de mise en forme dans le recit',
            ! str_contains($texte, '**') && ! str_contains($texte, '##'), 'dur');

        $appel = AiCall::query()
            ->where('campaign_id', $campagne->id)
            ->whereIn('purpose', ['narration', 'ouverture_scene'])
            ->latest('id')
            ->first();

        if ($appel !== null && $appel->purpose === AiPurpose::Narration) {
            $this->verif($numero, 'La cloture est rendue',
                $appel->cloture_rendue === true, 'dur',
                'relancee : '.var_export($appel->cloture_relancee, true));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function photographie(Campaign $c, Character $aldric, Character $lyra): array
    {
        return [
            'argent_aldric' => $this->argentDe($aldric),
            'inventaire_aldric' => $this->nomsDInventaire($aldric),
            'pv_aldric' => $this->pvDe($aldric),
            'pv_lyra' => $this->pvDe($lyra),
            'pv_adverses' => $this->pvAdverses($c),
            'positions' => $this->positionsDe($c),
            'lieux' => MapPlace::where('campaign_id', $c->id)->count(),
        ];
    }

    private function inventaireDe(Character $p): string
    {
        return implode(', ', $this->nomsDInventaire($p));
    }

    /** @return list<string> */
    private function nomsDInventaire(Character $p): array
    {
        return collect((array) ($p->sheet['inventaire'] ?? []))
            ->map(fn ($o) => mb_strtolower(trim(is_array($o) ? (string) ($o['nom'] ?? '') : (string) $o)))
            ->filter()
            ->values()
            ->all();
    }

    private function argentDe(Character $p): int
    {
        return (int) ($p->sheet['argent_po'] ?? $p->sheet['argent_pa'] ?? 0);
    }

    private function pvDe(Character $p): int
    {
        return (int) data_get($p->sheet, 'pv.actuels', 0);
    }

    private function pvAdverses(Campaign $c): string
    {
        return collect((array) ($c->combatEnCours()['adversaires'] ?? []))
            ->map(fn ($a) => ($a['nom'] ?? '?').':'.($a['pv'] ?? '?'))
            ->implode(' ');
    }

    private function positionsDe(Campaign $c): string
    {
        return $c->characters()
            ->where('kind', CharacterKind::Pj)
            ->orderBy('name')
            ->pluck('map_place_id', 'name')
            ->map(fn ($v, $k) => "{$k}:{$v}")
            ->implode(' ');
    }

    private function verif(int $tour, string $label, bool $ok, string $gravite, string $detail = ''): void
    {
        $etat = $ok ? 'ok' : ($gravite === 'dur' ? 'echec' : 'attendu');

        if (! $ok && $gravite === 'dur') {
            $this->echecDur = true;
        }

        $this->verdicts[] = compact('tour', 'label', 'etat', 'detail');

        $this->line(match ($etat) {
            'ok' => "  <info>✓</info> {$label}",
            'attendu' => "  <comment>△</comment> {$label}".($detail !== '' ? " <comment>({$detail})</comment>" : ''),
            default => "  <error>✗</error> {$label}".($detail !== '' ? " <error>({$detail})</error>" : ''),
        });
    }

    private function section(string $titre): void
    {
        $this->newLine();
        $this->line("<options=bold>— {$titre}</>");
    }

    private function conclure(Campaign $campagne): int
    {
        $appels = AiCall::query()->where('campaign_id', $campagne->id)->get();

        $this->newLine();
        $this->line('<options=bold>— Bilan</>');
        $this->table(
            ['Usage', 'Appels', 'Sortie moy.', 'AR moy.', 'Coût total'],
            $appels->groupBy('purpose')->map(fn ($g, $p) => [
                $p,
                $g->count(),
                (int) $g->avg('output_tokens'),
                round((float) $g->avg('allers_retours'), 1) ?: '—',
                number_format((float) $g->sum('cost_usd'), 4).' $',
            ])->values()->all(),
        );

        $durs = collect($this->verdicts)->where('etat', 'echec')->count();
        $attendus = collect($this->verdicts)->where('etat', 'attendu')->count();
        $oks = collect($this->verdicts)->where('etat', 'ok')->count();

        $this->line(sprintf(
            'Verifications : <info>%d ok</info>, <comment>%d attendues non tenues</comment>, <error>%d echecs durs</error>. Cout total : %s $.',
            $oks,
            $attendus,
            $durs,
            number_format((float) $appels->sum('cost_usd'), 4),
        ));
        $this->line("La partie du banc reste en base : {$campagne->slug} (make fresh pour nettoyer).");

        return $this->echecDur ? self::FAILURE : self::SUCCESS;
    }
}
