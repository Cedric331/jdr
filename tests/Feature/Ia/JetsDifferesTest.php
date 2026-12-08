<?php

declare(strict_types=1);

use App\Enums\SceneStatus;
use App\Events\DiceRolled;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\DiceRoll;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\ContextBuilder;
use App\Services\Gm\ToolRegistry;
use App\Services\Gm\TurnOutcomeApplier;
use Illuminate\Support\Facades\Event;

/**
 * Les jets DIFFERES : declares a la cloture, tires par le serveur.
 *
 * Un jet dont l'effet n'est pas pour ce tour coutait quand meme un
 * aller-retour (4 a 8 secondes, et le prefixe relu). Mesure sur 219 tours
 * de banc : 39 tours n'avaient QUE des jets secrets, un aller-retour
 * entierement supprimable. Et l'equite y gagne : le MJ grave sa table des
 * issues dans une cloture qu'il ne peut plus reecrire, et ne decouvre le
 * resultat qu'au tour suivant, la ou un jet cache ordinaire lui montrait
 * le resultat avant d'ecrire sa narration.
 *
 * Zero impact sur le jeu, et c'est une exigence : rien n'est diffuse aux
 * joueurs, `lancer_des` cache reste disponible pour les secrets a effet
 * immediat, et une declaration illisible est un rejet journalise, jamais
 * un tour bloque.
 */
beforeEach(function (): void {
    $this->joueur = User::factory()->create();
    $this->partie = Campaign::factory()->create();
    $this->partie->members()->attach($this->joueur->id);

    $this->scene = Scene::factory()->create([
        'campaign_id' => $this->partie->id,
        'status' => SceneStatus::EnCours,
    ]);

    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->scene->id,
    ]);

    $this->applier = app(TurnOutcomeApplier::class);
});

it('tire le jet differe cote serveur, secret et jamais diffuse', function (): void {
    Event::fake([DiceRolled::class]);

    $this->applier->appliquer($this->tour, [
        'jets_differes' => [[
            'expression' => '1d100',
            'raison' => '1-20 : rien avant une semaine ; 21-70 : une offre dans deux jours ; 71-100 : un visiteur cette nuit.',
        ]],
    ]);

    $jet = DiceRoll::where('campaign_id', $this->partie->id)->sole();

    expect($jet->secret)->toBeTrue()
        ->and($jet->revealed_at)->toBeNull()
        ->and($jet->turn_id)->toBe($this->tour->id)
        ->and($jet->total)->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(100)
        ->and($jet->reason)->toContain('une offre dans deux jours');

    // Rien ne part aux joueurs : c'est l'exigence du zero impact.
    Event::assertNotDispatched(DiceRolled::class);
});

it('rattache le jet au personnage concerne quand il est nomme', function (): void {
    $perso = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Aldric',
    ]);

    $this->applier->appliquer($this->tour, [
        'jets_differes' => [[
            'expression' => '1d20+2',
            'raison' => 'Le suiveur le repere-t-il ?',
            'personnage' => 'aldric',
            'difficulte' => 15,
        ]],
    ]);

    $jet = DiceRoll::where('campaign_id', $this->partie->id)->sole();

    expect($jet->character_id)->toBe($perso->id)
        ->and($jet->difficulty)->toBe(15);
});

it('rejette la declaration illisible sans bloquer le reste de la cloture', function (): void {
    $resultat = $this->applier->appliquer($this->tour, [
        'narration' => 'La nuit tombe.',
        'journal' => [
            ['type' => 'lieu', 'cle' => 'relais', 'titre' => 'Le relais', 'contenu' => 'Une auberge au pied du col.'],
        ],
        'jets_differes' => [
            ['expression' => 'abracadabra', 'raison' => 'Table des issues.'],
            ['expression' => '1d6'],
            'pas un objet',
        ],
    ]);

    // Aucun jet fabrique, trois rejets, et le journal s'est applique.
    expect(DiceRoll::where('campaign_id', $this->partie->id)->count())->toBe(0)
        ->and($resultat['rejete'])->toHaveCount(3)
        ->and($this->partie->journalEntries()->count())->toBe(1);
});

it('revient au MJ au tour suivant dans le rappel des jets caches', function (): void {
    $this->applier->appliquer($this->tour, [
        'jets_differes' => [[
            'expression' => '1d100',
            'raison' => 'La rumeur se repand-elle ?',
        ]],
    ]);

    $this->tour->update(['status' => 'resolu']);

    $suivant = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->scene->id,
        'number' => 2,
    ]);

    $blocs = collect(app(ContextBuilder::class)->construire($suivant->fresh())->blocs);

    expect($blocs->last()->contenu)
        ->toContain('Jets caches non reveles')
        ->toContain('La rumeur se repand-elle ?');
});

/*
 * Le schema allege (Haiku) porte le champ ENTIER depuis l'audit du
 * 8 decembre 2026 : il etait deja plat (quatre champs de texte), et c'est
 * l'echappatoire que GardeDesJets offre a un modele prescriptif, le jet
 * declare pour plus tard au lieu du jet lance. La retirer fermait a Haiku
 * la seule porte de sortie du garde.
 */
it('offre le champ aux modeles alleges comme aux complets', function (): void {
    $complet = app(ToolRegistry::class)->definitionCloture(
        $this->partie,
        AiModel::factory()->create(['cloture_allegee' => false]),
    );
    $allege = app(ToolRegistry::class)->definitionCloture(
        $this->partie,
        AiModel::factory()->create(['cloture_allegee' => true]),
    );

    expect($complet['input_schema']['properties'])->toHaveKey('jets_differes')
        ->and($allege['input_schema']['properties'])->toHaveKey('jets_differes');
});
