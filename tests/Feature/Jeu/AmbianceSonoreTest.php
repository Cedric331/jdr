<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\ToolRegistry;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Jeu\AmbianceSonore;

/**
 * L'ambiance sonore : une bibliotheque de fichiers deposee sur le serveur,
 * un catalogue donne au MJ, et il pose le decor selon la scene. Dossier
 * vide, pas un token ; l'ecoute reste un choix par joueur.
 */
beforeEach(function (): void {
    $this->dossier = sys_get_temp_dir().'/ambiances-test-'.uniqid();
    mkdir($this->dossier);
    file_put_contents($this->dossier.'/taverne.ogg', 'faux-son');
    file_put_contents($this->dossier.'/pluie.mp3', 'faux-son');
    file_put_contents($this->dossier.'/notes.txt', 'pas un son');

    config(['jdr.ambiances_dossier' => $this->dossier]);

    $this->joueur = User::factory()->create();
    $this->partie = Campaign::factory()->create(['owner_id' => $this->joueur->id]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Hote->value]);

    $scene = Scene::factory()->create(['campaign_id' => $this->partie->id]);
    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $scene->id,
    ]);
});

afterEach(function (): void {
    foreach (glob($this->dossier.'/*') ?: [] as $fichier) {
        @unlink($fichier);
    }
    @rmdir($this->dossier);
});

it('donne le catalogue au MJ, et rien quand le dossier est vide', function (): void {
    $modele = AiModel::factory()->create();

    $schema = app(ToolRegistry::class)->definitionCloture($this->partie, $modele);

    expect($schema['input_schema']['properties'])->toHaveKey('ambiance')
        ->and($schema['input_schema']['properties']['ambiance']['enum'])
        ->toBe(['pluie', 'taverne', 'silence']);

    // Dossier vide : le champ n'existe pas, pas un token.
    config(['jdr.ambiances_dossier' => $this->dossier.'/vide']);

    $schema = app(ToolRegistry::class)->definitionCloture($this->partie, $modele);

    expect($schema['input_schema']['properties'])->not->toHaveKey('ambiance');
});

it('pose le decor a la cloture, et le silence le retire', function (): void {
    $applier = app(TurnOutcomeApplier::class);

    $applier->appliquer($this->tour, ['ambiance' => 'taverne']);

    expect($this->partie->fresh()->ambiance)->toBe('taverne');

    $applier->appliquer($this->tour, ['ambiance' => 'silence']);

    expect($this->partie->fresh()->ambiance)->toBeNull();
});

it('refuse un decor que la bibliotheque ne porte pas', function (): void {
    $this->partie->forceFill(['ambiance' => 'taverne'])->save();

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'ambiance' => 'orgue-invente',
    ]);

    expect($this->partie->fresh()->ambiance)->toBe('taverne');
});

it('sert le fichier a un compte, et refuse les noms inventes', function (): void {
    $this->actingAs($this->joueur)
        ->get(route('ambiances.ecouter', 'taverne'))
        ->assertOk();

    $this->actingAs($this->joueur)
        ->get(route('ambiances.ecouter', 'inconnu'))
        ->assertNotFound();

    // Le nom n'entre jamais tel quel dans un chemin : une traversee est
    // un nom inconnu comme un autre.
    $this->actingAs($this->joueur)
        ->get('/ambiances/'.urlencode('../../.env'))
        ->assertNotFound();

    auth()->logout();

    $this->get(route('ambiances.ecouter', 'taverne'))
        ->assertRedirect(route('login'));
});

/**
 * Le nom d'une ambiance EST le nom du fichier, et ce jeu se joue en
 * francais : une contrainte de route en ASCII listait « Forêt de nuit »
 * au catalogue, le proposait au joueur, puis rendait 404 a l'ecoute.
 */
it('sert une ambiance dont le nom porte des accents', function (): void {
    file_put_contents($this->dossier.'/Forêt de nuit.ogg', 'faux-son');

    expect(app(AmbianceSonore::class)->catalogue())
        ->toContain('Forêt de nuit');

    $this->actingAs($this->joueur)
        ->get(route('ambiances.ecouter', 'Forêt de nuit'))
        ->assertOk();
});
