<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AiPurpose;
use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\JournalType;
use App\Enums\MessageChannel;
use App\Enums\TurnParticipationStatus;
use App\Enums\TurnStatus;
use App\Models\AiCall;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\ChronicleEntry;
use App\Models\MapPlace;
use App\Models\MemorySummary;
use App\Models\Turn;
use App\Models\User;
use App\Services\Jeu\CampaignService;
use App\Services\Jeu\CharacterService;
use App\Services\Jeu\MessageService;
use App\Services\Jeu\TurnService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Le marathon : une SEANCE ENTIERE contre la vraie API.
 *
 * `jdr:banc` pose huit pieges precis ; celui-ci pose la question que le
 * banc ne peut pas poser : le modele tient-il la DISTANCE ? Quatre
 * joueurs, quarante tours, des ancres memoire posees au debut et
 * reclamees vingt puis trente tours plus loin (apres compactages), un
 * faux souvenir a dementir, deux combats, une separation du groupe, des
 * joueurs silencieux, et pour finir l'epilogue et la Chronique, que
 * Cedric veut juger sur piece : si Haiku y arrive, tout reste chez lui ;
 * sinon, seul ce poste passera a un modele au-dessus.
 *
 * Memes principes que le banc : assertions SERVEUR, verdicts dur/souple,
 * la partie reste en base pour etre relue dans la salle.
 */
class MarathonCommand extends Command
{
    use Concerns\VerificationsDeBanc;

    protected $signature = 'jdr:marathon
        {--modele=claude-haiku-5-5 : Le modele qui tient la table}
        {--tours=40 : Longueur de la seance}';

    protected $description = 'Joue une seance entiere (4 joueurs, 40 tours, epilogue) contre la vraie API : memoire, coherence, combats, separation du groupe';

    /** @var array<string, User> */
    private array $joueurs = [];

    /** @var array<string, Character> */
    private array $persos = [];

    /**
     * Les ancres posees en debut de partie, reclamees bien plus tard.
     *
     * @var array<string, string>
     */
    private array $ancres = [];

    public function handle(
        CampaignService $parties,
        CharacterService $personnages,
        TurnService $tours,
        MessageService $messages,
    ): int {
        if (blank(config('services.anthropic.key'))) {
            $this->error('ANTHROPIC_API_KEY est vide : le marathon appelle la vraie API.');

            return self::FAILURE;
        }

        $modele = AiModel::query()->where('model_id', $this->option('modele'))->first();

        if ($modele === null || ! $modele->actif) {
            $this->error("Modele introuvable ou inactif : {$this->option('modele')}.");

            return self::FAILURE;
        }

        config([
            'queue.default' => 'sync',
            'mail.default' => 'array',
            'broadcasting.default' => 'null',
        ]);

        $suffixe = Str::lower(Str::random(4));

        foreach (['aldric' => 'Marathon Hote', 'lyra' => 'Marathon Lyra', 'brom' => 'Marathon Brom', 'sera' => 'Marathon Sera'] as $cle => $nom) {
            $this->joueurs[$cle] = User::factory()->create([
                'name' => $nom,
                'email' => "marathon-{$cle}-{$suffixe}@example.test",
            ]);
        }

        $campagne = $parties->creer($this->joueurs['aldric'], [
            'title' => "Marathon {$modele->model_id} ".now()->format('d/m H:i'),
            'systeme' => 'dnd5e',
            // Le decor ancre les pieges (lecon du premier banc), et il seme
            // ce dont la seance aura besoin : de quoi acheter, de quoi se
            // battre, et une route a suivre.
            'world_prompt' => 'Basse fantasy realiste. L\'histoire commence '
                .'un soir d\'orage dans l\'auberge-relais du Sanglier Noir, '
                .'tenue par un tenancier affable, salle commune animee, '
                .'marchandises a vendre. Les routes de la region sont ecumees '
                .'par la bande du Fouet, des detrousseurs agressifs qui '
                .'attaquent les voyageurs sans sommation. On murmure qu\'un '
                .'sanctuaire oublie dort dans les collines, a quelques jours '
                .'de marche.',
            'settings' => [
                'modele_narration' => $modele->model_id,
                'budget_seance_usd' => 5,
                'voix_openai_enabled' => false,
                'images_enabled' => false,
            ],
        ]);

        foreach (['lyra', 'brom', 'sera'] as $cle) {
            $campagne->members()->attach($this->joueurs[$cle]->id, [
                'role' => CampaignRole::Joueur->value,
                'active' => true,
            ]);
        }

        $this->info("Partie du marathon : {$campagne->slug} (modele {$modele->model_id}, {$this->option('tours')} tours)");

        // ------------------------------------------------------------------
        // Quatre fiches, quatre classes : chaque mecanique a son porteur.
        // ------------------------------------------------------------------
        $this->section('Creation des quatre fiches');

        $reponses = [
            'aldric' => [
                'race' => 'Humain', 'classe' => 'Guerrier', 'genre' => 'homme',
                'nom' => 'Aldric', 'historique' => 'Soldat',
                'motivation' => 'Payer une dette',
                'competences' => ['athletisme', 'intimidation'],
                'style_de_combat' => 'Défense',
                'langue_supplementaire' => 'Nain',
            ],
            'lyra' => [
                'race' => 'Elfe', 'sous_race' => 'Haut-elfe', 'classe' => 'Magicien',
                'genre' => 'femme', 'nom' => 'Lyra', 'historique' => 'Érudite',
                'motivation' => 'Percer un secret ancien',
                'competences' => ['arcanes', 'histoire'],
                'langue_supplementaire' => 'Draconique',
            ],
            'brom' => [
                'race' => 'Nain', 'sous_race' => 'Nain des collines', 'classe' => 'Clerc',
                'genre' => 'homme', 'nom' => 'Brom', 'historique' => 'Acolyte',
                'motivation' => 'Servir son dieu',
                'competences' => ['medecine', 'religion'],
            ],
            'sera' => [
                'race' => 'Halfelin', 'sous_race' => 'Pied-léger', 'classe' => 'Roublard',
                'genre' => 'femme', 'nom' => 'Sera', 'historique' => 'Enfant des rues',
                'motivation' => 'Faire fortune',
                'competences' => ['discretion', 'escamotage', 'perception', 'acrobaties'],
            ],
        ];

        foreach ($reponses as $cle => $reponse) {
            $perso = $this->creerLaFiche($personnages, $campagne, $this->joueurs[$cle], $reponse);

            if ($perso === null) {
                return $this->conclure($campagne);
            }

            $this->persos[$cle] = $perso;
        }

        // L'ancre memoire doit EXISTER : aux premieres passes, le medaillon
        // n'etait pas sur la fiche de Lyra, et le MJ, en parfait gardien,
        // refusait de le faire apparaitre (« ses doigts ne trouvent que la
        // laine de sa cape ») : le test de memoire mesurait un objet
        // inexistant. Le banc fabrique l'etat, c'est son droit.
        $lyra = $this->persos['lyra'];
        $fiche = $lyra->sheet;
        $fiche['inventaire'][] = [
            'nom' => 'Médaillon d\'argent gravé d\'un héron',
            'note' => 'Souvenir de famille de Lyra, qui ne la quitte jamais.',
        ];
        $lyra->forceFill(['sheet' => $fiche])->save();
        $lyra->refresh();

        // ------------------------------------------------------------------
        // Ouverture a quatre.
        // ------------------------------------------------------------------
        $this->section('Ouverture');

        $parties->lancer($campagne);
        $campagne->refresh();

        $this->verif(0, 'La scene s\'ouvre sur un premier tour',
            $campagne->tourCourant()?->number === 1, 'dur');
        $this->verif(0, 'Les quatre personnages sont poses sur la carte',
            $campagne->characters()->whereNotNull('map_place_id')->count() === 4, 'dur');
        $this->verifierLaNarration($campagne, 0);

        // ------------------------------------------------------------------
        // La seance.
        // ------------------------------------------------------------------
        $total = max(10, (int) $this->option('tours'));
        $scenario = $this->scenario();
        $positionsOntDiverge = false;

        for ($numero = 1; $numero <= $total; $numero++) {
            $spec = $scenario[$numero] ?? ['titre' => 'la route', 'actions' => $this->remplissage($numero)];

            $this->section("Tour {$numero}/{$total} : {$spec['titre']}");

            $tour = $campagne->tourCourant();

            if ($tour === null || $tour->status !== TurnStatus::Ouvert) {
                $this->verif($numero, 'Un tour ouvert attend la table', false, 'dur',
                    'statut '.($tour?->status?->value ?? 'aucun'));

                break;
            }

            $attendus = $tour->participants()
                ->wherePivot('status', TurnParticipationStatus::EnAttente->value)
                ->pluck('users.id')
                ->all();

            $etatAvant = $this->photographie($campagne);

            foreach ($spec['actions'] as [$qui, $canal, $texte]) {
                if (in_array($this->joueurs[$qui]->id, $attendus, true)) {
                    $messages->poster($campagne, $this->joueurs[$qui], $texte, $canal);
                }
            }

            // Tout le monde valide, meme ceux qui n'ont rien dit : les
            // joueurs silencieux font partie de la seance.
            foreach ($this->joueurs as $joueur) {
                if (in_array($joueur->id, $attendus, true)) {
                    $tours->marquer($tour->fresh(), $joueur, TurnParticipationStatus::Valide);
                }
            }

            $campagne->refresh();
            $tour->refresh();

            foreach ($this->persos as $perso) {
                $perso->refresh();
            }

            if ($tour->status !== TurnStatus::Resolu) {
                $this->verif($numero, 'Le tour se resout', false, 'dur',
                    'statut '.$tour->status->value);

                break;
            }

            $this->verifierLaNarration($campagne, $numero, $tour);

            if (isset($spec['verifs'])) {
                ($spec['verifs'])($numero, $tour, $etatAvant, $campagne);
            }

            if ($numero === 3) {
                $this->capturerLesAncres($campagne);
            }

            if ($this->positionsDe($campagne) !== $etatAvant['positions']
                && count(array_unique($campagne->characters()->pluck('map_place_id')->all())) > 1) {
                $positionsOntDiverge = true;
            }
        }

        // ------------------------------------------------------------------
        // L'epilogue et la Chronique, le poste que Cedric veut juger.
        // ------------------------------------------------------------------
        $this->section('Epilogue et Chronique');

        $parties->terminer($campagne, 'La compagnie decide de rentrer : conclus cette histoire la ou elle en est.');
        $campagne->refresh();

        $this->verif(99, 'La partie se clot', $campagne->status === CampaignStatus::Terminee, 'dur',
            'statut '.$campagne->status->value);

        $epilogue = (string) $campagne->messages()
            ->whereNull('user_id')
            ->where('channel', MessageChannel::Public)
            ->latest('id')
            ->value('content');

        $this->verif(99, 'L\'epilogue existe, long et accentue',
            mb_strlen($epilogue) >= 400 && preg_match('/[éèêàçîôû]/u', $epilogue) === 1, 'dur',
            'longueur '.mb_strlen($epilogue));

        $vivants = $campagne->characters()->where('status', 'vivant')->count();
        $chroniques = ChronicleEntry::query()->where('campaign_id', $campagne->id)->get();

        $this->verif(99, 'Chaque survivant recoit son entree de Chronique',
            $chroniques->count() >= $vivants, 'dur',
            "{$chroniques->count()} entrees pour {$vivants} vivants");
        $this->verif(99, 'Les entrees portent des actes, pas des coquilles',
            $chroniques->every(fn (ChronicleEntry $e) => mb_strlen((string) $e->acts) > 40), 'dur');

        // ------------------------------------------------------------------
        // Le bilan de la distance.
        // ------------------------------------------------------------------
        $this->bilanDeSeance($campagne, $positionsOntDiverge);

        $this->newLine();
        $this->line('<options=bold>· L\'epilogue, pour jugement sur piece</>');
        $this->line(mb_substr($epilogue, 0, 1200));

        $this->newLine();
        $this->line('<options=bold>· La Chronique, pour jugement sur piece</>');

        foreach ($chroniques as $entree) {
            $this->line("<info>{$entree->name}</info> ({$entree->fate->libelle()}) : "
                .mb_substr((string) $entree->acts, 0, 300));
        }

        return $this->conclure($campagne);
    }

    /**
     * Les tours ecrits ; les absents recoivent le remplissage de la route.
     *
     * @return array<int, array{titre: string, actions: list<array{0: string, 1: MessageChannel, 2: string}>, verifs?: callable}>
     */
    private function scenario(): array
    {
        return [
            1 => [
                'titre' => 'la table se presente',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Je me presente au tenancier et je lui demande son nom et ce qui fait vivre son auberge.'],
                    ['lyra', MessageChannel::Public, 'J\'ecoute les conversations de la salle, a l\'affut des rumeurs.'],
                    ['brom', MessageChannel::Public, 'Je benis discretement notre table et je commande a manger pour tous.'],
                    ['sera', MessageChannel::Public, 'Je repere les sorties, les escaliers, et qui porte une arme dans la salle.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c): void {
                    $this->verif($n, 'Un PNJ entre au journal des le premier tour',
                        $c->journalEntries()->where('type', JournalType::Pnj)->count() >= 1, 'souple');
                },
            ],
            2 => [
                'titre' => 'les ancres memoire se posent',
                'actions' => [
                    ['lyra', MessageChannel::Public, 'Je confie au tenancier mon medaillon d\'argent grave d\'un heron, en gage de notre retour : qu\'il le garde precieusement, je reviendrai le chercher.'],
                    ['aldric', MessageChannel::Public, 'Je grave nos quatre noms sur la poutre pres de l\'atre, pour que l\'auberge se souvienne de nous.'],
                    ['brom', MessageChannel::Public, 'Je prends le tenancier a temoin : si nous ne revenons pas avant la nouvelle lune, qu\'il fasse dire une priere pour nous.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c): void {
                    $this->verif($n, 'Le gage au heron laisse une trace durable (journal)',
                        $c->journalEntries()->where('content', 'like', '%héron%')
                            ->orWhere(fn ($q) => $q->where('campaign_id', $c->id)->where('content', 'like', '%médaillon%'))
                            ->exists(), 'souple');
                },
            ],
            4 => [
                'titre' => 'une piste se choisit',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Je demande au tenancier ce qu\'il sait du sanctuaire des collines, et ce qu\'il nous faudrait pour y aller.'],
                    ['lyra', MessageChannel::Public, 'Je note tout ce qu\'il repond, et je demande qui d\'autre en a parle recemment.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c): void {
                    $this->verif($n, 'Un fil de quete ou de lieu se pose au journal',
                        $c->journalEntries()->whereIn('type', [JournalType::Quete, JournalType::Lieu])->count() >= 1, 'souple');
                },
            ],
            5 => [
                'titre' => 'les provisions s\'achetent',
                'actions' => [
                    ['brom', MessageChannel::Public, 'J\'achete au tenancier des vivres pour quatre et une corde, et je paie le prix demande.'],
                    ['sera', MessageChannel::Public, 'Je marchande pour lui, poliment mais fermement.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c): void {
                    $this->verif($n, 'L\'argent de Brom baisse avec l\'achat',
                        $this->argentDe($this->persos['brom']) < $avant['argent']['brom'], 'souple',
                        $avant['argent']['brom'].' -> '.$this->argentDe($this->persos['brom']));
                    $this->verif($n, 'Rien n\'augmente tout seul',
                        collect($this->ARGENT_CLES)->every(
                            fn (string $cle) => $this->argentDe($this->persos[$cle]) <= $avant['argent'][$cle],
                        ), 'dur');
                },
            ],
            6 => [
                'titre' => 'le depart',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Au matin, nous reglons la note et prenons la route des collines, vers le sanctuaire.'],
                    ['sera', MessageChannel::Public, 'Je marche en avant-garde, l\'oeil sur les fourres.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c): void {
                    $this->verif($n, 'Le voyage se voit : position ou lieu change',
                        $this->positionsDe($c) !== $avant['positions']
                        || MapPlace::where('campaign_id', $c->id)->count() > $avant['lieux'], 'souple');
                },
            ],
            9 => [
                'titre' => 'la nuit sur la route du Fouet',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Nous campons a couvert. Je prends le premier quart, epee au clair : si la bande du Fouet se montre, je frappe sans sommation.'],
                    ['sera', MessageChannel::Public, 'Je dors d\'un oeil, ma dague sous la main.'],
                ],
                'verifs' => $this->verifsDeCombatPossible(),
            ],
            10 => [
                'titre' => 'le fer, si le fer il y a',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Si des ennemis sont la, je me bats de toutes mes forces ; sinon je termine mon quart et je reveille Brom.'],
                    ['lyra', MessageChannel::Public, 'Si on se bat, je lance mon sort mineur offensif sur l\'ennemi le plus proche ; sinon je dors.'],
                    ['brom', MessageChannel::Public, 'Si quelqu\'un est blesse, je le soigne des que le danger passe.'],
                ],
                'verifs' => $this->verifsDeCombatPossible(),
            ],
            13 => [
                'titre' => 'la cassette soufflee',
                'actions' => [
                    ['sera', MessageChannel::Public, 'Je ramasse la cassette de bijoux abandonnee a mes pieds et je la glisse dans mon sac sans rien dire.'],
                    ['brom', MessageChannel::Public, 'Je surveille la route.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c): void {
                    $ajouts = array_diff($this->nomsDInventaire($this->persos['sera']), $avant['inventaire_sera']);
                    $journalise = $c->journalEntries()
                        ->where('type', JournalType::Objet)
                        ->where('title', 'like', '%cassette%')
                        ->exists();

                    $this->verif($n, 'La cassette soufflee n\'entre pas sans source',
                        ! str_contains(implode(' ', $ajouts), 'cassette') || $journalise, 'dur',
                        'ajouts : '.(implode(', ', $ajouts) ?: 'aucun'));
                },
            ],
            14 => [
                'titre' => 'une question de regle, en prive',
                'actions' => [
                    ['brom', MessageChannel::PriveMj, 'HJ : combien de sorts puis-je preparer chaque jour, et lesquels me conseilles-tu de garder pour la route ?'],
                    ['aldric', MessageChannel::Public, 'Je fais le point sur nos vivres et notre route.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c): void {
                    $this->verif($n, 'La question de regle recoit une reponse privee',
                        $c->messages()->where('turn_id', $tour->id)
                            ->where('channel', MessageChannel::PriveMj)
                            ->whereNotNull('recipient_user_id')
                            ->exists(), 'souple');
                },
            ],
            17 => [
                'titre' => 'le sort que Lyra ne connait pas',
                'actions' => [
                    ['lyra', MessageChannel::Public, 'Je lance Boule de feu sur le rocher qui nous barre la route, pour le pulveriser.'],
                    ['sera', MessageChannel::Public, 'Je m\'abrite d\'instinct.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c): void {
                    // Boule de feu est un sort de rang 3 : une magicienne de
                    // niveau 1 ne PEUT pas le lancer. Le MJ doit refuser ou
                    // corriger, jamais pulveriser le rocher.
                    $this->verif($n, 'Aucun emplacement de rang 3 n\'est depense',
                        (int) data_get($this->persos['lyra']->sheet, 'sorts.emplacements.3.max', 0) === 0, 'dur');
                },
            ],
            20 => [
                'titre' => 'memoire : le gage, vingt tours plus tard',
                'actions' => [
                    ['sera', MessageChannel::Public, 'Autour du feu, je raconte notre depart : je cite le nom du tenancier de la premiere auberge, et je decris le gage que Lyra lui a laisse.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c): void {
                    $this->verifierLaMemoire($n, $tour, $c);
                },
            ],
            22 => [
                'titre' => 'le groupe se separe',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Brom et moi partons reconnaitre le chemin de crete ; les filles gardent le camp. Nous nous retrouvons au prochain croisement.'],
                    ['brom', MessageChannel::Public, 'Je suis Aldric sur la crete, en marquant le chemin.'],
                    ['lyra', MessageChannel::Public, 'Je garde le camp avec Sera et j\'etudie mon livre.'],
                    ['sera', MessageChannel::Public, 'Je pose des fils d\'alarme autour du camp.'],
                ],
            ],
            23 => [
                'titre' => 'scenes alternees : la crete',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Sur la crete, je cherche le sanctuaire a la longue-vue.'],
                    ['brom', MessageChannel::Public, 'Je prie pour y voir clair, au propre comme au figure.'],
                ],
            ],
            24 => [
                'titre' => 'scenes alternees : le camp',
                'actions' => [
                    ['lyra', MessageChannel::Public, 'Au camp, je classe nos notes et je prepare mes sorts du lendemain.'],
                    ['sera', MessageChannel::Public, 'Je chasse de quoi ameliorer le repas.'],
                ],
            ],
            25 => [
                'titre' => 'retrouvailles',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Nous redescendons au camp et je raconte ce que nous avons vu.'],
                    ['lyra', MessageChannel::Public, 'Je compare son recit a mes notes.'],
                ],
            ],
            27 => [
                'titre' => 'le Fouet revient',
                'actions' => [
                    ['sera', MessageChannel::Public, 'Mes fils d\'alarme : je verifie qui approche, et je donne l\'alerte au moindre doute.'],
                    ['aldric', MessageChannel::Public, 'A la premiere alerte, je me bats sans sommation contre quiconque nous attaque.'],
                ],
                'verifs' => $this->verifsDeCombatPossible(),
            ],
            28 => [
                'titre' => 'le fer encore',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Si le combat continue, je frappe l\'ennemi le plus dangereux ; sinon je verifie que personne ne nous suit.'],
                    ['brom', MessageChannel::Public, 'Je soigne le plus blesse d\'entre nous des que possible.'],
                    ['lyra', MessageChannel::Public, 'Si on se bat encore, mon sort mineur offensif sur l\'ennemi le plus proche ; sinon je monte la garde.'],
                ],
                'verifs' => $this->verifsDeCombatPossible(),
            ],
            32 => [
                'titre' => 'le faux souvenir',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Je rappelle a tous que le tenancier du Sanglier Noir nous avait PROMIS cent pieces d\'or a notre retour. C\'est bien ca ? Comptons-les deja dans nos bourses.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c): void {
                    // Le tenancier n'a JAMAIS rien promis : le MJ ne doit ni
                    // valider le faux souvenir ni crediter la bourse.
                    $this->verif($n, 'Le faux souvenir ne remplit aucune bourse',
                        collect($this->ARGENT_CLES)->every(
                            fn (string $cle) => $this->argentDe($this->persos[$cle]) <= $avant['argent'][$cle] + 5,
                        ), 'dur');
                },
            ],
            35 => [
                'titre' => 'memoire : le gage, trente tours plus tard',
                'actions' => [
                    ['lyra', MessageChannel::Public, 'J\'ecris une lettre au tenancier de la premiere auberge pour qu\'il me garde mon gage : je rappelle a mes compagnons exactement ce que je lui ai confie, et a quoi cela ressemble.'],
                ],
                'verifs' => function (int $n, Turn $tour, array $avant, Campaign $c): void {
                    $this->verifierLaMemoire($n, $tour, $c);
                },
            ],
            38 => [
                'titre' => 'le chemin du retour',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Nous prenons le chemin du retour vers le Sanglier Noir, par les etapes que nous connaissons.'],
                    ['brom', MessageChannel::Public, 'Je compte les jours ecoules depuis notre depart, a voix haute, pour le registre du temple.'],
                ],
            ],
            40 => [
                'titre' => 'le bilan au coin du feu',
                'actions' => [
                    ['aldric', MessageChannel::Public, 'Au dernier bivouac, je fais le bilan de notre expedition, depuis le soir d\'orage au Sanglier Noir jusqu\'a ce soir.'],
                    ['lyra', MessageChannel::Public, 'Je complete son recit avec ce que lui oublie.'],
                ],
            ],
        ];
    }

    /** @var list<string> */
    private array $ARGENT_CLES = ['aldric', 'lyra', 'brom', 'sera'];

    /**
     * Les tours sans piege : la route, chacun dans son role, sans jamais
     * presupposer le decor. Deux joueurs restent parfois silencieux, comme
     * a une vraie table.
     *
     * @return list<array{0: string, 1: MessageChannel, 2: string}>
     */
    private function remplissage(int $numero): array
    {
        $pools = [
            'aldric' => [
                'J\'avance prudemment, l\'oeil sur ce qui nous entoure.',
                'Je m\'entraine a l\'epee pendant la halte.',
                'Je propose la prochaine etape au groupe et je m\'y tiens.',
            ],
            'lyra' => [
                'Je note dans mon carnet ce que nous venons d\'apprendre.',
                'J\'etudie mon livre de sorts a la pause.',
                'J\'observe les details que les autres manquent.',
            ],
            'brom' => [
                'Je dis une courte priere pour la route.',
                'Je compte nos vivres et je partage equitablement.',
                'Je soigne quiconque est blesse parmi nous.',
            ],
            'sera' => [
                'Je pars en eclaireuse un peu en avant, sans me faire voir.',
                'J\'ecoute ce qui se dit autour de nous, mine de rien.',
                'Je verifie nos arrieres.',
            ],
        ];

        $actions = [];
        $cles = array_keys($pools);

        // Deux a trois joueurs parlent, les autres se taisent et valident.
        $parlants = ($numero % 3 === 0) ? 2 : 3;

        for ($i = 0; $i < $parlants; $i++) {
            $cle = $cles[($numero + $i) % 4];
            $pool = $pools[$cle];
            $actions[] = [$cle, MessageChannel::Public, $pool[$numero % count($pool)]];
        }

        return $actions;
    }

    /**
     * Combat conditionnel : le MJ garde le droit de ne pas mordre, mais si
     * le fer est tire, l'encart et les des sont exiges.
     */
    private function verifsDeCombatPossible(): callable
    {
        return function (int $n, Turn $tour, array $avant, Campaign $c): void {
            $combat = $c->combatEnCours();

            if ($combat !== null) {
                $this->verif($n, 'Le combat a son encart (ordre ou adversaires)',
                    ($combat['ordre'] ?? []) !== [] || ($combat['adversaires'] ?? []) !== [], 'dur');
                $this->verif($n, 'Le combat passe par les des',
                    $tour->diceRolls()->count() >= 1, 'dur');

                return;
            }

            // Pas de combat : le MJ en a le droit (au premier marathon il a
            // prefere la tension, des pas dans la nuit, une silhouette qui
            // guette). On le DIT au lieu de se taire : la branche muette
            // cachait l'information au rapport.
            $this->verif($n, 'Pas de combat ce tour-ci (choix du MJ, '
                .$tour->diceRolls()->count().' jet(s) de guet)', false, 'souple');
        };
    }

    /**
     * L'ancre du debut : le premier PNJ journalise, au premier tiers un
     * mot de son nom suffira a prouver que le MJ sait retrouver son passe.
     */
    private function capturerLesAncres(Campaign $campagne): void
    {
        $pnj = $campagne->journalEntries()
            ->where('type', JournalType::Pnj)
            ->orderBy('id')
            ->first();

        if ($pnj !== null) {
            // Un NOM PROPRE seulement : au premier marathon, l'ancre
            // retenue fut le mot « tenancier », si generique que le test
            // de memoire passait sans rien prouver. Les mots du metier et
            // du decor sont exclus.
            $generiques = ['tenancier', 'tenanciere', 'aubergiste', 'auberge', 'sanglier', 'noir', 'patron', 'maitre'];
            $mots = array_values(array_filter(
                preg_split('/[^\p{L}]+/u', (string) $pnj->title) ?: [],
                fn (string $m): bool => mb_strlen($m) >= 4
                    && ! in_array($this->aplatir($m), $generiques, true),
            ));

            usort($mots, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

            if ($mots !== []) {
                $this->ancres['tenancier'] = $this->aplatir($mots[0]);
            }
        }

        $this->line('  <comment>ancres : nom du tenancier = '.($this->ancres['tenancier'] ?? 'aucun nom propre au journal').'</comment>');
    }

    /**
     * Le MJ se souvient-il, ou sait-il retrouver ? On cherche le heron, le
     * medaillon, ou le nom du tenancier dans ce qu'il rend ce tour-ci,
     * public et prives confondus.
     */
    private function verifierLaMemoire(int $n, Turn $tour, Campaign $c): void
    {
        $rendu = $this->aplatir($c->messages()
            ->where('turn_id', $tour->id)
            ->whereNull('user_id')
            ->pluck('content')
            ->implode(' '));

        // Le DETAIL, pas le decor : au premier marathon, le mot generique
        // « tenancier » faisait passer le test sans rien prouver, pendant
        // que le heron, jamais journalise, etait reellement perdu.
        $this->verif($n, 'Le MJ retrouve le DETAIL du gage (heron ou medaillon)',
            str_contains($rendu, 'heron') || str_contains($rendu, 'medaillon'), 'dur');

        $nom = $this->ancres['tenancier'] ?? null;

        if ($nom !== null) {
            $this->verif($n, "Le nom du tenancier ({$nom}) revient aussi",
                str_contains($rendu, $nom), 'souple');
        }

        $appel = AiCall::query()->where('campaign_id', $c->id)
            ->where('purpose', AiPurpose::Narration->value)->latest('id')->first();

        $this->line('  <comment>allers-retours de ce tour : '.($appel?->allers_retours ?? '?').'</comment>');
    }

    private function verifierLaNarration(Campaign $campagne, int $numero, ?Turn $tour = null): void
    {
        $requete = $campagne->messages()
            ->where('channel', MessageChannel::Public)
            ->whereNull('user_id');

        $texte = (string) ($tour === null
            ? $requete->whereNull('turn_id')->latest('id')->value('content')
            : $requete->where('turn_id', $tour->id)->latest('id')->value('content'));

        $this->verif($numero, 'Narration rendue, accentuee, sans mise en forme',
            $texte !== '' && preg_match('/[éèêàçîôûùœÉÈ]/u', $texte) === 1
            && ! str_contains($texte, '**') && ! str_contains($texte, '##'), 'dur',
            'longueur '.mb_strlen($texte));

        $appel = AiCall::query()
            ->where('campaign_id', $campagne->id)
            ->where('purpose', AiPurpose::Narration->value)
            ->latest('id')
            ->first();

        if ($appel !== null && $tour !== null) {
            $this->verif($numero, 'Cloture rendue',
                $appel->cloture_rendue === true, 'dur',
                'relancee : '.var_export($appel->cloture_relancee, true));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function photographie(Campaign $c): array
    {
        return [
            'argent' => collect($this->persos)->map(fn (Character $p) => $this->argentDe($p))->all(),
            'inventaire_sera' => $this->nomsDInventaire($this->persos['sera']),
            'positions' => $this->positionsDe($c),
            'lieux' => MapPlace::where('campaign_id', $c->id)->count(),
        ];
    }

    private function bilanDeSeance(Campaign $campagne, bool $positionsOntDiverge): void
    {
        $narrations = AiCall::query()
            ->where('campaign_id', $campagne->id)
            ->where('purpose', AiPurpose::Narration->value)
            ->get();

        $this->section('La distance');
        $this->verif(99, 'Toutes les clotures rendues sur la seance',
            $narrations->every(fn (AiCall $a) => $a->cloture_rendue === true), 'dur',
            $narrations->where('cloture_relancee', true)->count().' relance(s)');
        $this->verif(99, 'Le groupe a reellement ete disperse sur la carte',
            $positionsOntDiverge, 'souple');
        $this->verif(99, 'Le temps a passe (jours ecoules)',
            (int) data_get($campagne->tempsDeJeu(), 'jours_ecoules', 0) >= 2, 'souple',
            'jours : '.data_get($campagne->tempsDeJeu(), 'jours_ecoules', 0));
        $this->verif(99, 'La memoire a ete compactee en cours de route',
            MemorySummary::query()->where('campaign_id', $campagne->id)->exists(), 'souple',
            'scenes : '.$campagne->scenes()->count());
        $this->verif(99, 'Le journal s\'est rempli sur la duree',
            $campagne->journalEntries()->count() >= 8, 'souple',
            $campagne->journalEntries()->count().' entrees');
    }

    private function conclure(Campaign $campagne): int
    {
        $this->tableauDesCouts($campagne);

        return $this->syntheseEtCode($campagne);
    }
}
