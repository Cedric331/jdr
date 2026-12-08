<?php

declare(strict_types=1);

use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use App\Enums\AiUsage;
use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\SceneStatus;
use App\Jobs\OuvrirSceneJob;
use App\Models\AiCall;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\MapPlace;
use App\Models\Ruleset;
use App\Models\User;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\Fake\FakeNarrationProvider;
use App\Services\Gm\ScenePromptBuilder;

/**
 * L'ouverture d'une partie : un appel, et seulement si elle est prete.
 */
beforeEach(function (): void {
    $this->mj = new FakeNarrationProvider;
    app()->instance(NarrationProvider::class, $this->mj);

    AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-test', 'min_cacheable_tokens' => 10]);

    $this->hote = User::factory()->create(['name' => 'Cedric']);

    $this->partie = Campaign::factory()->create([
        'status' => CampaignStatus::Brouillon,
        'ruleset_id' => Ruleset::factory()->create([
            'core_prompt' => str_repeat('Regle condensee. ', 50),
        ])->id,
        'world_prompt' => 'Troisieme Age, ton sombre.',
    ]);
    $this->partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);

    $this->pj = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->hote->id,
        'name' => 'Cedric le Pisteur',
    ]);
});

function ouverture(array $remplacements = []): array
{
    return [
        'titre_scene' => 'Au Poney Fringant',
        'journal' => [
            [
                'type' => 'lieu',
                'cle' => 'poney-fringant',
                'titre' => 'Le Poney Fringant',
                'contenu' => 'Auberge de Bree.',
            ],
        ],
        ...$remplacements,
    ];
}

function lancerOuverture(int $campaignId): void
{
    $parametres = (new ReflectionMethod(OuvrirSceneJob::class, 'handle'))->getParameters();

    (new OuvrirSceneJob($campaignId))->handle(
        ...array_map(fn (ReflectionParameter $p) => app((string) $p->getType()), $parametres),
    );
}

it('ecrit la scene, pose le journal et ouvre le premier tour en un appel', function (): void {
    $this->mj->repondra(
        narration: 'La pluie bat les volets. Un homme vous attend dans le coin sombre.',
        cloture: ouverture(),
    );

    lancerOuverture($this->partie->id);

    $this->partie->refresh();

    expect($this->partie->status)->toBe(CampaignStatus::EnCours)
        ->and($this->partie->session_started_at)->not->toBeNull()
        ->and($this->partie->scenes()->count())->toBe(1)
        ->and($this->partie->sceneCourante()->title)->toBe('Au Poney Fringant')
        ->and($this->partie->sceneCourante()->status)->toBe(SceneStatus::EnCours)
        ->and($this->partie->journalEntries()->count())->toBe(1)
        ->and($this->partie->tourCourant()->number)->toBe(1)
        ->and(count($this->mj->contextesRecus))->toBe(1);

    // La narration est affichee aux joueurs comme un message du MJ.
    expect($this->partie->messages()->count())->toBe(1)
        ->and($this->partie->messages()->first()->content)->toContain('La pluie bat les volets');

    $trace = AiCall::sole();
    expect($trace->purpose)->toBe(AiPurpose::OuvertureScene)
        ->and($trace->status)->toBe(AiCallStatus::Ok);
});

/**
 * Mesure en production le 8 decembre 2026 : zero position sur toutes les
 * parties, le MJ ne remplit pas `carte.positions` de lui-meme et la carte
 * restait sans fanions. L'ouverture pose donc la compagnie sur le premier
 * lieu qu'elle journalise, comme le lieu l'est deja : il ne reste au MJ
 * qu'a declarer les deplacements.
 */
it('pose la compagnie sur le lieu d ouverture, pour que la carte ait ses fanions', function (): void {
    $this->mj->repondra(narration: 'Il pleut sur Bree.', cloture: ouverture());

    lancerOuverture($this->partie->id);

    $lieu = MapPlace::query()
        ->where('campaign_id', $this->partie->id)
        ->where('cle', 'poney fringant')
        ->sole();

    expect($this->pj->fresh()->map_place_id)->toBe($lieu->id);
});

it('ne donne aucun outil de lecture au MJ pour ouvrir', function (): void {
    $this->mj->repondra(narration: 'Il pleut sur Bree.', cloture: ouverture());

    lancerOuverture($this->partie->id);

    $contexte = $this->mj->dernierContexte();

    expect($contexte->outils)->toHaveCount(1)
        ->and($contexte->outils[0]['name'])->toBe('ouvrir_scene')
        ->and($contexte->sortie)->toBe('ouvrir_scene');
});

it('presente les personnages au MJ et reprend l univers de la partie', function (): void {
    $this->mj->repondra(narration: 'Il pleut sur Bree.', cloture: ouverture());

    lancerOuverture($this->partie->id);

    $blocs = collect($this->mj->dernierContexte()->blocs)->keyBy(fn ($b) => $b->nom);

    expect($blocs['demande']->contenu)->toContain('Cedric le Pisteur')
        ->and($blocs['systeme']->contenu)->toContain('Troisieme Age, ton sombre.')
        ->and($blocs['systeme']->contenu)->toContain('Ne lance aucun de');
});

it('met le bloc systeme en cache pour que les tours suivants le relisent', function (): void {
    $this->mj->repondra(narration: 'Il pleut sur Bree.', cloture: ouverture());

    lancerOuverture($this->partie->id);

    $blocs = $this->mj->dernierContexte()->blocs;

    expect($blocs[0]->nom)->toBe('systeme')
        ->and($blocs[0]->cachable)->toBeTrue();
});

it('laisse la partie en brouillon quand le budget refuse l appel', function (): void {
    $this->partie->update(['settings' => [
        ...Campaign::REGLAGES_PAR_DEFAUT,
        'budget_seance_usd' => 0.0000001,
    ]]);

    lancerOuverture($this->partie->id);

    $this->partie->refresh();

    expect($this->partie->status)->toBe(CampaignStatus::Brouillon)
        ->and($this->partie->scenes()->count())->toBe(0)
        ->and($this->partie->tourCourant())->toBeNull()
        ->and($this->mj->contextesRecus)->toBeEmpty()
        ->and(AiCall::sole()->status)->toBe(AiCallStatus::Refuse);
});

it('laisse la partie en brouillon quand le MJ n ecrit rien', function (): void {
    $this->mj->repondra(narration: '', cloture: ouverture());

    lancerOuverture($this->partie->id);

    expect($this->partie->fresh()->status)->toBe(CampaignStatus::Brouillon)
        ->and($this->partie->scenes()->count())->toBe(0);
});

it('refuse de rouvrir une partie qui a deja une scene', function (): void {
    $this->mj->repondra(narration: 'Il pleut sur Bree.', cloture: ouverture());
    lancerOuverture($this->partie->id);

    // Remise en brouillon a la main : meme ainsi, la scene existante doit
    // empecher un second appel.
    $this->partie->update(['status' => CampaignStatus::Brouillon]);

    $this->mj->repondra(narration: 'Une autre ouverture.', cloture: ouverture());
    lancerOuverture($this->partie->id);

    expect($this->partie->scenes()->count())->toBe(1)
        ->and(AiCall::count())->toBe(1);
});

it('rejette une entree de journal sans type valide sans perdre les autres', function (): void {
    $this->mj->repondra(narration: 'Il pleut sur Bree.', cloture: ouverture([
        'journal' => [
            ['type' => 'inconnu', 'cle' => 'x', 'titre' => 'X', 'contenu' => 'X'],
            ['type' => 'pnj', 'cle' => 'barliman', 'titre' => 'Prosper', 'contenu' => 'Aubergiste.'],
        ],
    ]));

    lancerOuverture($this->partie->id);

    expect($this->partie->journalEntries()->count())->toBe(1)
        ->and($this->partie->journalEntries()->first()->key)->toBe('barliman');
});

/**
 * Le premier texte de la partie etait le seul a etre mal mis en page.
 *
 * Les consignes de typographie vivaient dans le prompt des TOURS, pas dans
 * celui de l'ouverture : la scene d'ouverture arrivait donc avec des titres
 * `#` et du `**gras**`, que le fil affiche tels quels, au milieu des
 * phrases. Elles sont desormais ecrites a un seul endroit, et les deux
 * prompts la lisent.
 */
it('demande a l ouverture la meme typographie qu aux tours', function (): void {
    $systeme = collect(app(ScenePromptBuilder::class)->construire($this->partie)->blocs)
        ->firstWhere('nom', 'systeme');

    expect($systeme->contenu)
        ->toContain('N\'emploie aucune marque de mise en forme')
        ->toContain('guillemets')
        ->toContain('tiret cadratin');
});

/**
 * Une vraie table s'est perdue dans sa scene d'ouverture : prose a tiroirs,
 * allusions a demi-dites, et surtout une histoire deja entamee, le MJ ayant
 * fait enqueter les personnages hors ecran avant le premier tour. L'ouverture
 * recoit donc la consigne de clarte des tours, et une qui lui est propre :
 * commencer au moment present, sans jouer aucun acte a la place des joueurs.
 * L'interdit vise les actes de JEU, pas le trajet d'arrivee : trop large,
 * il faisait sauter la couture entre le passe et le decor (constate sur
 * une ouverture reelle, 6 decembre 2026), le MJ n'osant plus raconter
 * comment le personnage entre dans la scene.
 */
it('exige de l ouverture un texte limpide qui commence au moment present', function (): void {
    $systeme = collect(app(ScenePromptBuilder::class)->construire($this->partie)->blocs)
        ->firstWhere('nom', 'systeme');

    expect($systeme->contenu)
        ->toContain('COMMENCE AU MOMENT PRESENT')
        ->toContain('les actes de JEU qu\'il aurait deja faits sur place')
        ->toContain('Le trajet')
        ->toContain('Comment tu racontes : en maitre du jeu, pas en ecrivain');
});

/**
 * Les deux signatures du registre de reference que la premiere ouverture
 * reelle n'avait pas : la ligne d'ancrage (moment et lieu, en une ligne
 * nue) et l'appel final par nom, qui dit a chaque joueur que c'est a lui
 * d'ecrire. La question d'un PNJ dans la scene ne remplace pas l'appel.
 */
it('demande a l ouverture la ligne d ancrage et l appel final par nom', function (): void {
    $systeme = collect(app(ScenePromptBuilder::class)->construire($this->partie)->blocs)
        ->firstWhere('nom', 'systeme');

    expect($systeme->contenu)
        ->toContain('ligne courte et nue qui pose le moment et le lieu')
        ->toContain('appelle par son nom chaque personnage')
        ->toContain('que fais-tu ?');
});

/**
 * Constate le 8 decembre 2026 : « explorer le monde », « a l'aise en
 * foret », « ennemis jures : morts-vivants », et le MJ a servi une
 * campagne de chasse aux morts-vivants en foret. Un ennemi jure et un
 * terrain de predilection disent ou le personnage est bon, pas ce que le
 * monde contient : les servir au joueur, c'est lui rendre sa commande.
 * L'interdit est etroit a dessein : le metier et le passe restent le
 * materiau du MJ, une consigne trop large serait enfreinte partout comme
 * l'a ete l'interdit de jouer a la place des joueurs.
 */
it('interdit de deriver le decor des avantages mecaniques, et d eux seuls', function (): void {
    $systeme = collect(app(ScenePromptBuilder::class)->construire($this->partie)->blocs)
        ->firstWhere('nom', 'systeme');

    expect($systeme->contenu)
        ->toContain('UN SEUL INTERDIT')
        ->toContain('AVANTAGES MECANIQUES')
        ->toContain('ennemi jure')
        ->toContain('terrain de predilection')
        // Et le levier que le MJ garde : situer le metier au passe ou au
        // present, pour nouer le groupe.
        ->toContain('ancien soldat');
});

/**
 * Meme origine : l'ouverture doit poser PLUSIEURS pistes, aucune imposee.
 * Le joueur explore le monde comme il veut, et c'est le MJ qui s'adapte,
 * pas l'inverse. « L'accroche » au singulier invitait a mettre LA quete
 * dans les bras de la table au premier tour.
 */
it('demande des pistes au pluriel, aucune imposee', function (): void {
    $systeme = collect(app(ScenePromptBuilder::class)->construire($this->partie)->blocs)
        ->firstWhere('nom', 'systeme');

    expect($systeme->contenu)
        ->toContain('PLUSIEURS PISTES, AUCUNE IMPOSEE')
        ->toContain('c\'est toi qui t\'adaptes')
        ->not->toContain('une accroche');

    $outil = app(ScenePromptBuilder::class)->construire($this->partie)->outils[0];

    expect($outil['input_schema']['properties']['journal']['description'])
        ->toContain('les pistes ouvertes')
        ->not->toContain('accroche');
});

/**
 * Deux clics rapproches ou deux workers concurrents passaient tous les deux
 * les verifications et payaient deux fois la scene d'ouverture : la
 * reclamation atomique ne laisse passer que le premier.
 */
it('ne paie pas une seconde ouverture pendant qu une premiere est en cours', function (): void {
    $this->partie->forceFill(['opening_claimed_at' => now()])->save();

    $this->mj->repondra(narration: 'Scene.', cloture: ouverture());

    lancerOuverture($this->partie->id);

    expect($this->partie->fresh()->status)->toBe(CampaignStatus::Brouillon)
        ->and(AiCall::count())->toBe(0);
});

it('rend la reclamation quand l ouverture echoue, pour que l hote relance', function (): void {
    // Le budget refuse : la reclamation doit etre rendue tout de suite,
    // sinon la relance de l'hote serait bloquee jusqu'a sa peremption.
    config()->set('jdr.budget.mensuel_usd', 0.0001);

    lancerOuverture($this->partie->id);

    $partie = $this->partie->fresh();

    expect($partie->status)->toBe(CampaignStatus::Brouillon)
        ->and($partie->opening_claimed_at)->toBeNull()
        ->and($partie->opening_error)->not->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Les histoires des personnages, et le lien du groupe
|--------------------------------------------------------------------------
|
| L'ouverture ne recevait que le nom et le resume de fiche : la motivation
| et le passe que le joueur avait REPONDUS a la creation n'arrivaient
| jamais jusqu'au MJ, qui posait des inconnus cote a cote sans dire
| pourquoi ils se retrouvaient la, surtout a plusieurs.
*/

it('donne au MJ les motivations et les passes repondus a la creation', function (): void {
    $this->pj->update(['creation_answers' => [
        'motivation' => 'Retrouver la trace de son frere disparu',
        'historique' => 'Ancien eclaireur du Rohan, chasse pour un crime qu\'il n\'a pas commis',
    ]]);

    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => User::factory()->create()->id,
        'name' => 'Luthien la Discrete',
        'creation_answers' => ['motivation' => 'Payer une dette de sang'],
    ]);

    $this->mj->repondra(narration: 'Il pleut sur Bree.', cloture: ouverture());

    lancerOuverture($this->partie->id);

    $blocs = collect($this->mj->dernierContexte()->blocs)->keyBy(fn ($b) => $b->nom);

    expect($blocs['demande']->contenu)
        ->toContain('Retrouver la trace de son frere disparu')
        ->toContain('Ancien eclaireur du Rohan')
        ->toContain('Payer une dette de sang')
        // Et la consigne : dire ou ils sont, pourquoi chacun y est, et ce
        // qui les lie.
        ->toContain('ce qui')
        ->and($blocs['systeme']->contenu)
        ->toContain('POURQUOI ILS SONT ENSEMBLE');
});

/*
 * L'introduction est OBLIGATOIRE et unique : un paragraphe pour toute la
 * table, adapte a la configuration du groupe. Constate en partie de test :
 * la partie demarrait sur « vous etes ici, que faites-vous ? » sans aucun
 * contexte, et le passe ecrit dans la fiche n'arrivait pas a l'ouverture.
 * Et elle se termine au seuil de la scene, ce que chacun faisait
 * aujourd'hui : l'exiger seulement par l'exemple ne suffisait pas, une
 * ouverture reelle sautait du passe lointain a la salle commune sans dire
 * comment le personnage y etait entre (6 decembre 2026).
 */
it('exige une introduction unique et donne au MJ le passe de la fiche', function (): void {
    $this->pj->update(['sheet' => [
        ...$this->pj->sheet,
        'passe' => 'Il a quitte la ferme familiale apres l\'incendie, une dette au dos.',
    ]]);

    $this->mj->repondra(narration: 'Il pleut sur Bree.', cloture: ouverture());

    lancerOuverture($this->partie->id);

    $blocs = collect($this->mj->dernierContexte()->blocs)->keyBy(fn ($b) => $b->nom);

    expect($blocs['systeme']->contenu)
        ->toContain('elle est obligatoire')
        // L'ouverture s'affranchit du reglage de longueur des tours
        // (demande de Cedric, 6 decembre 2026) : plus de contexte, jamais
        // plus d'inventaire.
        ->toContain('NE SUIT PAS le reglage de longueur')
        ->toContain('paragraphes, pour toute la table')
        ->toContain('PLUS DE CONTEXTE N\'EST PAS PLUS DE DESCRIPTION')
        ->toContain('TERMINE AU SEUIL DE LA SCENE')
        ->toContain('configuration du groupe')
        ->and($blocs['demande']->contenu)
        ->toContain('Il a quitte la ferme familiale');
});

/** Une reponse vide ne doit pas produire une ligne « Son passe : ». */
it('ne presente pas de rubrique vide au MJ', function (): void {
    $this->pj->update(['creation_answers' => ['motivation' => '  ']]);

    $this->mj->repondra(narration: 'Il pleut.', cloture: ouverture());

    lancerOuverture($this->partie->id);

    $blocs = collect($this->mj->dernierContexte()->blocs)->keyBy(fn ($b) => $b->nom);

    expect($blocs['demande']->contenu)
        ->not->toContain('Ce qui le pousse')
        ->not->toContain('Son passe');
});
