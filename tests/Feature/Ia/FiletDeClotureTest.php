<?php

declare(strict_types=1);

use Anthropic\Client;
use App\Enums\AiUsage;
use App\Models\AiModel;
use App\Services\Ai\Anthropic\AnthropicNarrationProvider;
use App\Services\Ai\Anthropic\PayloadBuilder;
use App\Services\Ai\PromptBlock;
use App\Services\Ai\PromptContext;

/**
 * Le filet de cloture.
 *
 * Un tour rendu sans `cloturer_tour` n'applique rien : il est paye pour
 * rien. La generation 5.5 refuse le verrou `tool_choice` par une 400, sa
 * discipline reposait donc sur la seule consigne, et une regle qui depend
 * de la vigilance du modele n'est pas une regle : quand la boucle s'acheve
 * sans cloture, UNE relance repart avec la consigne, en gardant la
 * narration deja payee.
 */

/** Un fournisseur dont les reponses sont ecrites d'avance, sans reseau. */
function fournisseurScenarise(array $scenario): AnthropicNarrationProvider
{
    return new class(new Client(apiKey: 'test'), new PayloadBuilder, $scenario) extends AnthropicNarrationProvider
    {
        /** @var array<int, array<string, mixed>> */
        public array $corpsRecus = [];

        public function __construct(Client $client, PayloadBuilder $payloads, private array $scenario)
        {
            parent::__construct($client, $payloads);
        }

        protected function appeler(array $corps): mixed
        {
            $this->corpsRecus[] = $corps;

            return array_shift($this->scenario)
                ?? throw new RuntimeException('Scenario epuise : appel de trop.');
        }
    };
}

function reponseTexte(string $texte): object
{
    return (object) [
        'usage' => (object) ['inputTokens' => 100, 'outputTokens' => 50],
        'stopReason' => 'end_turn',
        'model' => 'claude-sonnet-5-5',
        'content' => [(object) ['type' => 'text', 'text' => $texte]],
    ];
}

/** @param array<string, mixed> $entree */
function reponseOutil(string $nom, array $entree = [], string $id = 'tu_1'): object
{
    return (object) [
        'usage' => (object) ['inputTokens' => 100, 'outputTokens' => 80],
        'stopReason' => 'tool_use',
        'model' => 'claude-sonnet-5-5',
        'content' => [(object) [
            'type' => 'tool_use', 'id' => $id, 'name' => $nom,
            'input' => (object) $entree,
        ]],
    ];
}

function contexteDuFilet(AiModel $modele): PromptContext
{
    return new PromptContext(
        blocs: [
            new PromptBlock('systeme', 'Tu es le maitre du jeu.', 'system'),
            new PromptBlock('tour_courant', '<action joueur="Elwen">Je tire.</action>', 'user'),
        ],
        outils: [[
            'name' => 'cloturer_tour',
            'description' => 'Cloture le tour.',
            'input_schema' => ['type' => 'object', 'properties' => []],
        ]],
        modele: $modele,
        maxTokens: 900,
        cacheTtl: '5m',
        promptVersion: 'abc',
        tokensParBloc: ['systeme' => 2000, 'tour_courant' => 200],
    );
}

it('relance une fois un tour rendu en texte seul, et garde le recit paye', function (): void {
    // Un modele 5.5 : prescriptif mais sans tool_choice, le verrou
    // mecanique ne peut pas tirer.
    $modele = AiModel::factory()->pour(AiUsage::Narration)->create([
        'prompt_prescriptif' => true,
        'supporte_tool_choice' => false,
        'allers_retours_max' => 5,
    ]);

    $fournisseur = fournisseurScenarise([
        reponseTexte('Il pleut sur Bree, et la fleche part.'),
        reponseOutil('cloturer_tour', ['narration' => '', 'temps' => ['jours' => 1]]),
    ]);

    $resultat = $fournisseur->narrer(contexteDuFilet($modele));

    expect($resultat->narration)->toBe('Il pleut sur Bree, et la fleche part.')
        ->and($resultat->cloture)->toHaveKey('temps')
        ->and($resultat->clotureRendue)->toBeTrue()
        ->and($resultat->clotureRelancee)->toBeTrue()
        ->and($resultat->allersRetours)->toBe(2);

    // La relance porte la consigne, et le recit deja paye reste dans
    // l'historique envoye.
    $messages = json_encode($fournisseur->corpsRecus[1]['messages'], JSON_UNESCAPED_UNICODE);

    expect($messages)->toContain('cloturer_tour')
        ->and($messages)->toContain('ne la répète pas')
        ->and($messages)->toContain('Il pleut sur Bree');
});

it('ne relance qu une fois : un modele sourd ne coute pas une boucle', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Narration)->create([
        'prompt_prescriptif' => true,
        'supporte_tool_choice' => false,
        'allers_retours_max' => 5,
    ]);

    $fournisseur = fournisseurScenarise([
        reponseTexte('Premier texte.'),
        reponseTexte('Toujours pas de cloture.'),
        // Toute troisieme demande ferait echouer le scenario.
    ]);

    $resultat = $fournisseur->narrer(contexteDuFilet($modele));

    expect($resultat->allersRetours)->toBe(2)
        ->and($resultat->clotureRendue)->toBeFalse()
        ->and($resultat->clotureRelancee)->toBeTrue()
        // Le diagnostic comptera ce tour comme paye pour rien.
        ->and($resultat->cloture)->toBe([]);
});

it('relance aussi quand le plafond s epuise en lectures', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Narration)->create([
        'prompt_prescriptif' => true,
        'supporte_tool_choice' => false,
        'allers_retours_max' => 2,
    ]);

    $fournisseur = fournisseurScenarise([
        reponseOutil('consulter_fiche', ['personnage' => 'Elwen'], 'tu_1'),
        reponseOutil('consulter_fiche', ['personnage' => 'Berwen'], 'tu_2'),
        reponseOutil('cloturer_tour', ['narration' => 'La fleche part.'], 'tu_3'),
    ]);

    $resultat = $fournisseur->narrer(
        contexteDuFilet($modele),
        executerOutil: fn (string $nom, array $entree): array => ['fiche' => 'ok'],
    );

    expect($resultat->clotureRendue)->toBeTrue()
        ->and($resultat->clotureRelancee)->toBeTrue()
        ->and($resultat->allersRetours)->toBe(3);

    // La consigne voyage dans le message des resultats d'outils : deux
    // messages utilisateur de suite seraient refuses par l'API.
    $dernierUtilisateur = json_encode($fournisseur->corpsRecus[2]['messages'], JSON_UNESCAPED_UNICODE);

    expect($dernierUtilisateur)->toContain('tool_result')
        ->and($dernierUtilisateur)->toContain('RIEN de ce tour');
});

/**
 * Bug de l'audit du 8 decembre 2026 : la relance posait le plafond par une
 * affectation seche, `$plafond = $tour + 2`. Un texte seul tombe au PREMIER
 * appel, et le plafond passait de 5 a 2 : le MJ relance n'avait plus droit
 * a une seule lecture avant de cloturer. La relance ETEND la boucle, elle
 * ne la raccourcit jamais.
 */
it('ne raccourcit pas la boucle quand le texte seul tombe au premier appel', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Narration)->create([
        'prompt_prescriptif' => true,
        'supporte_tool_choice' => false,
        'allers_retours_max' => 5,
    ]);

    $fournisseur = fournisseurScenarise([
        reponseTexte('Il pleut sur Bree.'),
        // Relance : le MJ consulte une fiche AVANT de cloturer, ce que
        // l'ancien plafond amputait.
        reponseOutil('consulter_fiche', ['personnage' => 'Elwen'], 'tu_1'),
        reponseOutil('cloturer_tour', ['narration' => 'La fleche part.'], 'tu_2'),
    ]);

    $resultat = $fournisseur->narrer(
        contexteDuFilet($modele),
        executerOutil: fn (string $nom, array $entree): array => ['fiche' => 'ok'],
    );

    expect($resultat->clotureRendue)->toBeTrue()
        ->and($resultat->clotureRelancee)->toBeTrue()
        ->and($resultat->allersRetours)->toBe(3);
});

it('ne derange pas un tour qui cloture du premier coup', function (): void {
    $modele = AiModel::factory()->pour(AiUsage::Narration)->create([
        'prompt_prescriptif' => true,
        'supporte_tool_choice' => false,
    ]);

    $fournisseur = fournisseurScenarise([
        reponseOutil('cloturer_tour', ['narration' => 'Tout va bien.']),
    ]);

    $resultat = $fournisseur->narrer(contexteDuFilet($modele));

    expect($resultat->clotureRendue)->toBeTrue()
        ->and($resultat->clotureRelancee)->toBeFalse()
        ->and($resultat->allersRetours)->toBe(1);
});
