<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Models\AiModel;
use App\Services\Ai\PromptBlock;
use App\Services\Ai\PromptContext;

/**
 * La bascule de CostGuard vers un modele moins cher.
 *
 * Audit Haiku du 8 decembre 2026 : `avecModele()` recopiait les OUTILS du
 * modele d'origine. Un retrogradage vers un modele a cloture allegee lui
 * servait donc le schema complet, avec les sections qu'on lui retire
 * expres parce qu'il les remplit mal. Les outils suivent le modele quand
 * l'appelant les redonne.
 */
function contexteDeBascule(AiModel $modele): PromptContext
{
    return new PromptContext(
        blocs: [new PromptBlock('systeme', 'Tu es le maitre du jeu.', 'system')],
        outils: [[
            'name' => 'cloturer_tour',
            'description' => 'Schema COMPLET du modele d\'origine.',
            'input_schema' => ['type' => 'object', 'properties' => ['menaces' => ['type' => 'array']]],
        ]],
        modele: $modele,
        maxTokens: 900,
        cacheTtl: '5m',
        promptVersion: 'abc',
        tokensParBloc: ['systeme' => 2000],
    );
}

it('fait suivre les outils du modele d arrivee quand on les lui redonne', function (): void {
    $complet = AiModel::factory()->pour(AiUsage::Narration)->create(['cloture_allegee' => false]);
    $allege = AiModel::factory()->pour(AiUsage::Narration)->create(['cloture_allegee' => true]);

    $outilsAlleges = [[
        'name' => 'cloturer_tour',
        'description' => 'Schema REDUIT du modele d\'arrivee.',
        'input_schema' => ['type' => 'object', 'properties' => []],
    ]];

    $bascule = contexteDeBascule($complet)->avecModele($allege, $outilsAlleges);

    expect($bascule->modele->is($allege))->toBeTrue()
        ->and($bascule->outils)->toBe($outilsAlleges);
});

it('garde les outils d origine quand rien n est redonne, et le meme contexte sans bascule', function (): void {
    $complet = AiModel::factory()->pour(AiUsage::Narration)->create(['cloture_allegee' => false]);
    $contexte = contexteDeBascule($complet);

    // Sans bascule, l'objet est rendu tel quel : rien n'est reconstruit.
    expect($contexte->avecModele($complet))->toBe($contexte)
        // Et sans outils redonnes, l'ancien comportement demeure.
        ->and($contexte->avecModele(
            AiModel::factory()->pour(AiUsage::Narration)->create(),
        )->outils)->toBe($contexte->outils);
});
