<?php

declare(strict_types=1);

use App\Enums\MessageChannel;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\DiceRoll;
use App\Models\Message;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\GardeDesJets;

/**
 * Une tentative se joue aux des, elle ne se tranche pas dans la prose.
 *
 * Mesure du 7 decembre 2026 : Haiku 5.5 lance 0,78 a 1,45 de par tour
 * quand Opus en lance 3,17, sur le meme scenario. La consigne du prompt a
 * ete essayee et n'a pas deplace le chiffre au-dela de la variance ; la
 * regle devient donc du code, comme pour les acquisitions sans source.
 */
beforeEach(function (): void {
    $this->garde = app(GardeDesJets::class);

    $this->prescriptif = AiModel::factory()->create(['prompt_prescriptif' => true]);
    $this->complet = AiModel::factory()->create(['prompt_prescriptif' => false]);

    $this->joueur = User::factory()->create();
    $this->partie = Campaign::factory()->create();
    $this->partie->members()->attach($this->joueur->id, ['role' => 'joueur']);

    $scene = Scene::factory()->create(['campaign_id' => $this->partie->id]);
    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $scene->id,
    ]);
});

function actionDuJoueur(string $texte, bool $horsFiction = false): Message
{
    return Message::create([
        'campaign_id' => test()->partie->id,
        'turn_id' => test()->tour->id,
        'user_id' => test()->joueur->id,
        'author_type' => 'joueur',
        'channel' => MessageChannel::Public,
        'content' => $texte,
        'meta' => $horsFiction ? ['hors_fiction' => true] : null,
    ]);
}

it('rappelle le MJ quand une tentative se cloture sans un seul jet', function (): void {
    actionDuJoueur('Je fouille le coffre au fond de la cave.');

    $refus = $this->garde->refus($this->tour, [], $this->prescriptif);

    expect($refus)->toHaveCount(1)
        ->and($refus[0])->toContain('sans un seul jet')
        // Le rappel CITE l'action : un rappel general se contourne.
        ->and($refus[0])->toContain('Je fouille le coffre');
});

it('se tait quand le MJ a lance', function (): void {
    actionDuJoueur('Je fouille le coffre au fond de la cave.');

    DiceRoll::factory()->create([
        'campaign_id' => $this->partie->id,
        'turn_id' => $this->tour->id,
    ]);

    expect($this->garde->refus($this->tour, [], $this->prescriptif))->toBeEmpty();
});

/**
 * Un jet DECLARE pour apres la narration a deja confie le sort au hasard :
 * le serveur le tirera, le MJ n'a rien tranche.
 */
it('se tait quand le jet est differe a la cloture', function (): void {
    actionDuJoueur('Je fouille le coffre au fond de la cave.');

    $refus = $this->garde->refus($this->tour, [
        'jets_differes' => [['expression' => '1d20+5', 'raison' => 'Fouille']],
    ], $this->prescriptif);

    expect($refus)->toBeEmpty();
});

it('se tait quand rien d incertain n a ete tente', function (): void {
    actionDuJoueur('Je marche vers la porte et je salue le garde.');

    expect($this->garde->refus($this->tour, [], $this->prescriptif))->toBeEmpty();
});

/**
 * Une question de regles n'est pas une action : ce joueur n'a rien fait
 * dans la fiction ce tour-ci, et le temps de jeu n'avance pas.
 */
it('ne compte pas une question hors-fiction comme une tentative', function (): void {
    actionDuJoueur('HJ : si je fouille un coffre, c\'est quel jet ?', horsFiction: true);

    expect($this->garde->refus($this->tour, [], $this->prescriptif))->toBeEmpty();
});

/**
 * Opus lance deja ses des, et il paie ses allers-retours bien plus cher :
 * le garde ne le regarde pas. Decision de Cedric, 7 decembre 2026.
 */
it('laisse Opus tranquille', function (): void {
    actionDuJoueur('Je fouille le coffre au fond de la cave.');

    expect($this->garde->refus($this->tour, [], $this->complet))->toBeEmpty()
        ->and($this->garde->refus($this->tour, [], null))->toBeEmpty();
});

it('ne prend pas la narration du MJ pour une tentative de joueur', function (): void {
    Message::create([
        'campaign_id' => $this->partie->id,
        'turn_id' => $this->tour->id,
        'user_id' => null,
        'author_type' => 'mj',
        'channel' => MessageChannel::Public,
        'content' => 'Le garde fouille vos sacs sans un mot.',
    ]);

    expect($this->garde->refus($this->tour, [], $this->prescriptif))->toBeEmpty();
});
