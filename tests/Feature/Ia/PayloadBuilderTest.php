<?php

declare(strict_types=1);

use Anthropic\Client;
use App\Enums\AiUsage;
use App\Models\AiModel;
use App\Services\Ai\Anthropic\AnthropicSummaryProvider;
use App\Services\Ai\Anthropic\PayloadBuilder;
use App\Services\Ai\PromptBlock;
use App\Services\Ai\PromptContext;

/**
 * Ce que l'on envoie reellement a l'API.
 *
 * Ces tests tournent SANS cle : ils verifient la forme de la requete, pas
 * la reponse. C'est precisement ce dont on a besoin ici, parce que les deux
 * erreurs les plus cheres du projet sont des erreurs de requete.
 */
beforeEach(function (): void {
    $this->payloads = new PayloadBuilder;
});

function contextePour(AiModel $modele, bool $cache = true, string $ttl = '5m'): PromptContext
{
    return new PromptContext(
        blocs: [
            new PromptBlock('systeme', 'Tu es le maitre du jeu.', 'system', $cache, $ttl),
            new PromptBlock('memoire', 'La compagnie a quitte la Comte.', 'user', $cache, $ttl),
            new PromptBlock('tour_7_narration', 'Le vent se leve.', 'assistant'),
            new PromptBlock('tour_courant', '<action joueur="Elwen">Je tire.</action>', 'user'),
        ],
        outils: [[
            'name' => 'lancer_des',
            'description' => 'Lance les des.',
            'input_schema' => ['type' => 'object', 'properties' => []],
        ]],
        modele: $modele,
        maxTokens: 900,
        cacheTtl: $ttl,
        promptVersion: 'abc',
        tokensParBloc: ['outils' => 100, 'systeme' => 2000, 'memoire' => 500,
            'tour_7_narration' => 300, 'tour_courant' => 200],
    );
}

/*
|--------------------------------------------------------------------------
| Les deux pieges qui coutent le plus cher
|--------------------------------------------------------------------------
*/

/**
 * Le piege n'est pas d'activer la reflexion, c'est de l'OUBLIER : sur les
 * modeles concernes, omettre le parametre l'active, et ses tokens sont
 * factures au prix de SORTIE, environ cinq fois celui d'entree.
 */
it('eteint toujours la reflexion explicitement', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Narration)
        ->reflexionParDefaut()->create();

    $corps = $this->payloads->construire(contextePour($modele));

    expect($corps)->toHaveKey('thinking')
        ->and($corps['thinking'])->toBe(['type' => 'disabled']);
});

it('l eteint meme sur un modele qui ne l active pas de lui-meme', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Narration)->create([
        'reflexion_active_par_defaut' => false,
        'supporte_reflexion' => true,
    ]);

    // On ne depend pas du comportement par defaut du modele : on le dit.
    expect($this->payloads->construire(contextePour($modele))['thinking'])
        ->toBe(['type' => 'disabled']);
});

/**
 * `temperature` est refuse par les modeles recents : l'envoyer ferait
 * echouer l'appel entier avec une 400. Le projet ne s'en sert pas de toute
 * facon, la variete vient du prompt, pas du tirage.
 */
it('n envoie jamais de parametre d echantillonnage', function (string $parametre): void {
    $modele = AiModel::factory()->pour(AiUsage::Narration)
        ->create(['supporte_temperature' => true]);

    expect($this->payloads->construire(contextePour($modele)))
        ->not->toHaveKey($parametre);
})->with(['temperature', 'topP', 'top_p', 'topK', 'top_k']);

it('borne la longueur de la reponse', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Narration)->create();

    // Les tokens de sortie coutent environ cinq fois ceux d'entree.
    expect($this->payloads->construire(contextePour($modele))['maxTokens'])->toBe(900);
});

it('precise l effort pour ne pas subir le defaut de l API', function (): void {
    config()->set('jdr.prompt.effort', 'low');

    $modele = AiModel::factory()->pour(AiUsage::Narration)->create();

    expect($this->payloads->construire(contextePour($modele))['outputConfig'])
        ->toBe(['effort' => 'low']);
});

/*
 * Un modele prescriptif rendait parfois un tour en TEXTE SEUL, sans jamais
 * appeler `cloturer_tour` : rien n'etait applique, le tour etait paye pour
 * rien (constate sur Sonnet 5, banc du 5 decembre 2026, et la consigne
 * repetee n'a pas suffi). `tool_choice: any` rend cette reponse impossible
 * cote API. Les modeles complets gardent le choix libre : Opus cloture
 * toujours, et forcer changerait son comportement pour rien.
 */
it('force un appel d outil pour un modele prescriptif', function (): void {
    $prescriptif = AiModel::factory()->pour(AiUsage::Narration)
        ->create(['prompt_prescriptif' => true]);
    $complet = AiModel::factory()->pour(AiUsage::Narration)->create();

    expect($this->payloads->construire(contextePour($prescriptif))['toolChoice'])
        ->toBe(['type' => 'any'])
        ->and($this->payloads->construire(contextePour($complet)))
        ->not->toHaveKey('toolChoice');
});

/*
 * Le piege de `any` : force d'appeler UN outil a chaque aller-retour, le
 * modele peut enchainer les lectures jusqu'au plafond de la boucle sans
 * jamais cloturer, et le tour se resout muet (constate sur Sonnet 5 au
 * tour 6 du banc). Au dernier aller-retour, seule la cloture est permise.
 */
it('ne laisse que la cloture au dernier aller-retour d un modele prescriptif', function (): void {
    $prescriptif = AiModel::factory()->pour(AiUsage::Narration)
        ->create(['prompt_prescriptif' => true]);

    $corps = $this->payloads->construire(
        contextePour($prescriptif), [], forcerLaCloture: true,
    );

    expect($corps['toolChoice'])->toBe(['type' => 'tool', 'name' => 'cloturer_tour']);
});

/*
 * Constate contre l'API vivante le 5 decembre 2026 : Haiku 4.5 rejette
 * `output_config.effort` par une 400, et l'envoyer sans condition rendait
 * tout modele sans effort incapable de narrer. Le registre tranche, comme
 * pour `mode_reflexion`.
 */
/*
 * L'effort du registre prime sur le reglage global : high convient a la
 * narration d'Opus et de Sonnet mais faisait mettre 36 s par tour a
 * Haiku 5.5, choisi precisement pour sa vitesse. Nul, le champ s'efface
 * derriere le global, et rien ne change pour les autres modeles.
 */
it('laisse l effort du registre primer sur le reglage global', function (): void {
    config()->set('jdr.prompt.effort', 'high');

    $rapide = AiModel::factory()->pour(AiUsage::Narration)->create(['effort' => 'medium']);
    $ordinaire = AiModel::factory()->pour(AiUsage::Narration)->create();

    expect($this->payloads->construire(contextePour($rapide))['outputConfig'])
        ->toBe(['effort' => 'medium'])
        ->and($this->payloads->construire(contextePour($ordinaire))['outputConfig'])
        ->toBe(['effort' => 'high']);
});

it('tait l effort aupres d un modele qui ne le comprend pas', function (): void {
    config()->set('jdr.prompt.effort', 'high');

    $modele = AiModel::factory()->pour(AiUsage::Narration)
        ->create(['supporte_effort' => false]);

    expect($this->payloads->construire(contextePour($modele)))
        ->not->toHaveKey('outputConfig');
});

/*
|--------------------------------------------------------------------------
| Points de cache
|--------------------------------------------------------------------------
*/

it('pose le point de cache sur les blocs marques', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Narration)->create();

    $corps = $this->payloads->construire(contextePour($modele));

    expect($corps['system'][0])->toHaveKey('cacheControl')
        ->and($corps['system'][0]['cacheControl']['type'])->toBe('ephemeral')
        ->and($corps['messages'][0]['content'][0])->toHaveKey('cacheControl');
});

it('ne pose aucun point de cache sur les blocs qui changent', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Narration)->create();

    $corps = $this->payloads->construire(contextePour($modele));

    // Le dernier message est le tour courant : il change a chaque fois.
    $dernier = end($corps['messages']);

    expect($dernier['content'][0])->not->toHaveKey('cacheControl');
});

it('ne precise la duree que lorsqu elle sort du defaut', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Narration)->create();

    $court = $this->payloads->construire(contextePour($modele, ttl: '5m'));
    $long = $this->payloads->construire(contextePour($modele, ttl: '1h'));

    // Un parametre en moins, c'est un octet en moins dans le prefixe cache.
    expect($court['system'][0]['cacheControl'])->not->toHaveKey('ttl')
        ->and($long['system'][0]['cacheControl']['ttl'])->toBe('1h');
});

/*
|--------------------------------------------------------------------------
| Structure
|--------------------------------------------------------------------------
*/

it('separe le systeme des messages en gardant l ordre', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Narration)->create();

    $corps = $this->payloads->construire(contextePour($modele));

    expect($corps['system'])->toHaveCount(1)
        ->and($corps['messages'])->toHaveCount(3)
        ->and(array_column($corps['messages'], 'role'))
        ->toBe(['user', 'assistant', 'user']);
});

it('nomme le modele choisi dans le registre', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Narration)
        ->create(['model_id' => 'un-modele-precis']);

    expect($this->payloads->construire(contextePour($modele))['model'])
        ->toBe('un-modele-precis');
});

it('convertit les schemas d outils au format du SDK', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Narration)->create();

    $outil = $this->payloads->construire(contextePour($modele))['tools'][0];

    // Le SDK PHP attend `inputSchema` et convertit lui-meme vers le fil.
    expect($outil)->toHaveKeys(['name', 'description', 'inputSchema'])
        ->and($outil)->not->toHaveKey('input_schema');
});

it('ajoute l historique des outils apres les blocs du prompt', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Narration)->create();

    $corps = $this->payloads->construire(contextePour($modele), [
        ['role' => 'assistant', 'content' => 'demande d outil'],
        ['role' => 'user', 'content' => 'resultat'],
    ]);

    // L'historique vient APRES : il ne doit jamais s'inserer dans le
    // prefixe cache.
    expect($corps['messages'])->toHaveCount(5)
        ->and(end($corps['messages'])['content'])->toBe('resultat');
});

/*
|--------------------------------------------------------------------------
| Comment eteindre la reflexion depend du modele
|--------------------------------------------------------------------------
|
| Un 400 en pleine partie a appris la regle : les modeles recents REFUSENT
| `thinking.type = disabled` et exigent `adaptive`, le volume de reflexion
| se reglant alors par `output_config.effort`. La caracteristique vit dans
| le registre, pas dans une condition ecrite en dur.
|
*/

it('envoie le mode de reflexion declare par le modele', function (string $mode): void {
    $modele = AiModel::factory()->create([
        'supporte_reflexion' => true,
        'reflexion_active_par_defaut' => true,
        'mode_reflexion' => $mode,
    ]);

    $corps = $this->payloads->construire(contextePour($modele));

    expect($corps['thinking'])->toBe(['type' => $mode]);
})->with(['disabled', 'adaptive']);

it('se prononce toujours sur la reflexion, jamais par omission', function (): void {
    // L'omettre l'ACTIVE sur les modeles concernes, et ses tokens sont
    // factures au prix de sortie.
    $modele = AiModel::factory()->create([
        'supporte_reflexion' => true,
        'reflexion_active_par_defaut' => true,
        'mode_reflexion' => 'adaptive',
    ]);

    $corps = $this->payloads->construire(contextePour($modele));

    expect($corps)->toHaveKey('thinking')
        // En mode adaptatif, c'est `effort` qui borne la reflexion.
        ->and($corps['outputConfig']['effort'])->toBe(config('jdr.prompt.effort'));
});

/*
|--------------------------------------------------------------------------
| Les resumes tombent dans le meme piege
|--------------------------------------------------------------------------
*/

/**
 * Le mot pour eteindre la reflexion depend de la generation du modele.
 *
 * Les modeles recents refusent `disabled` par une 400 : il leur faut
 * `adaptive`, et c'est `output_config.effort` qui regle alors le volume.
 * C'est le registre qui porte ce mot, et le fournisseur de resumes
 * l'ecrivait en dur. Tant que les resumes tournaient sur Haiku, rien ne
 * cassait ; le jour ou un modele recent est choisi dans l'administration,
 * geste presente comme sans risque, tous les compactages tombaient.
 */
it('eteint la reflexion des resumes avec le mot que le modele accepte', function (string $mode): void {
    $modele = AiModel::factory()->pour(AiUsage::Resume)->create([
        'reflexion_active_par_defaut' => true,
        'mode_reflexion' => $mode,
    ]);

    $resumeur = new AnthropicSummaryProvider(new Client(apiKey: 'test'));

    expect($resumeur->corps('Resume.', 'La matiere.', $modele)['thinking'])
        ->toBe(['type' => $mode]);
})->with(['disabled', 'adaptive']);

/*
 * Un modele en reflexion adaptative sans consigne d'effort refléchit au
 * defaut du serveur, high, et paie cette profondeur au prix de sortie pour
 * un simple resume. Le resumeur applique la meme resolution que la
 * narration : l'effort du registre d'abord, le reglage global sinon, et le
 * silence pour un modele qui rejette le parametre.
 */
it('regle l effort des resumes depuis le registre', function (): void {
    config()->set('jdr.prompt.effort', 'high');

    $resumeur = new AnthropicSummaryProvider(new Client(apiKey: 'test'));

    $rapide = AiModel::factory()->pour(AiUsage::Resume)->create(['effort' => 'medium']);
    $ancien = AiModel::factory()->pour(AiUsage::Resume)->create(['supporte_effort' => false]);

    expect($resumeur->corps('Resume.', 'La matiere.', $rapide)['outputConfig'])
        ->toBe(['effort' => 'medium'])
        ->and($resumeur->corps('Resume.', 'La matiere.', $ancien))
        ->not->toHaveKey('outputConfig');
});

it('ne parle pas de reflexion a un modele qui n en a pas', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Resume)->create([
        'reflexion_active_par_defaut' => false,
        'supporte_reflexion' => false,
    ]);

    $resumeur = new AnthropicSummaryProvider(new Client(apiKey: 'test'));

    expect($resumeur->corps('Resume.', 'La matiere.', $modele))
        ->not->toHaveKey('thinking');
});

/**
 * Un resume n'a ni outils ni point de cache : la matiere change a chaque
 * fois, et le minimum cacheable de Haiku est de toute facon hors
 * d'atteinte. Payer une ecriture de cache jamais relue serait une depense
 * pure.
 */
it('n accroche ni outil ni cache a un resume', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Resume)->create();

    $corps = (new AnthropicSummaryProvider(new Client(apiKey: 'test')))
        ->corps('Resume.', 'La matiere.', $modele, 400);

    expect($corps)->not->toHaveKey('tools')
        ->and($corps['maxTokens'])->toBe(400)
        ->and(json_encode($corps))->not->toContain('cacheControl');
});
