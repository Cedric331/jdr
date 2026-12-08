<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\MapLink;
use App\Models\MapPlace;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\ToolRegistry;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Jeu\CarteDuMonde;

/**
 * La carte du monde : le MJ declare, le serveur dessine.
 *
 * Pas une image generee : une carte au trait, coherente par construction.
 * Les lieux naissent du journal et de la cloture, leurs coordonnees sont
 * choisies par le serveur et ne bougent plus jamais.
 */
beforeEach(function (): void {
    $this->joueur = User::factory()->create();
    $this->partie = Campaign::factory()->create(['owner_id' => $this->joueur->id]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Hote->value]);

    $scene = Scene::factory()->create(['campaign_id' => $this->partie->id]);
    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $scene->id,
    ]);

    $this->applier = app(TurnOutcomeApplier::class);
});

it('cree les lieux, la route et la position depuis la cloture', function (): void {
    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Aldric',
    ]);

    $this->applier->appliquer($this->tour, [
        'journal' => [[
            'type' => 'lieu',
            'cle' => 'lampe-borgne',
            'titre' => 'La Lampe Borgne',
            'contenu' => 'Une auberge au bord de la route.',
        ]],
        'carte' => [
            'liens' => [['de' => 'La Lampe Borgne', 'vers' => 'Mine de Karn-Dur']],
            'positions' => [['personnage' => 'Aldric', 'lieu' => 'La Lampe Borgne']],
        ],
    ]);

    expect(MapPlace::where('campaign_id', $this->partie->id)->count())->toBe(2)
        ->and(MapLink::where('campaign_id', $this->partie->id)->count())->toBe(1)
        ->and(Character::where('name', 'Aldric')->sole()->map_place_id)
        ->toBe(MapPlace::where('cle', 'lampe borgne')->sole()->id);
});

it('reconnait un lieu sous ses variantes, sans doublon ni deplacement', function (): void {
    $service = app(CarteDuMonde::class);

    $premier = $service->lieuOuCree($this->partie, 'La Lampe Borgne');
    $second = $service->lieuOuCree($this->partie, 'lampe borgne');

    expect($second->id)->toBe($premier->id)
        ->and((float) $second->x)->toBe((float) $premier->x);
});

it('n invente pas un personnage pour la carte', function (): void {
    $this->applier->appliquer($this->tour, [
        'carte' => [
            'positions' => [['personnage' => 'Inconnu Du Bataillon', 'lieu' => 'Bree']],
        ],
    ]);

    expect(Character::where('name', 'Inconnu Du Bataillon')->exists())->toBeFalse();
});

it('pose chaque lieu dans la toile, sans chevauchement, et sans hasard', function (): void {
    $service = app(CarteDuMonde::class);

    $noms = ['Bree', 'Fondcombe', 'Moria', 'Lorien', 'Edoras', 'Minas Tirith', 'Osgiliath', 'Erebor'];

    $precedent = null;

    foreach ($noms as $nom) {
        $lieu = $service->lieuOuCree($this->partie, $nom, $precedent);
        $precedent = $lieu;
    }

    $lieux = MapPlace::where('campaign_id', $this->partie->id)->get();

    expect($lieux)->toHaveCount(count($noms));

    foreach ($lieux as $lieu) {
        expect($lieu->x)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(100)
            ->and($lieu->y)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(75);

        foreach ($lieux as $autre) {
            if ($autre->id === $lieu->id) {
                continue;
            }

            $distance = sqrt(($autre->x - $lieu->x) ** 2 + ($autre->y - $lieu->y) ** 2);

            expect($distance)->toBeGreaterThan(6.0);
        }
    }
});

/*
|--------------------------------------------------------------------------
| Les faits attaches aux lieux (8 decembre 2026)
|--------------------------------------------------------------------------
|
| « On m'a annonce qu'un PNJ etait mort dans telle ville ; ca serait bien
| qu'il y ait un petit point, et au survol, tel PNJ est mort. » Le MJ
| declare le fait a la cloture, le serveur l'attache au lieu, la modale le
| montre au survol.
*/

it('attache un fait a son lieu depuis la cloture, et le sert a la modale', function (): void {
    $this->applier->appliquer($this->tour, [
        'carte' => [
            'faits' => [['lieu' => 'La Lampe Borgne', 'texte' => 'Le forgeron y est mort.']],
        ],
    ]);

    expect(MapPlace::where('cle', 'lampe borgne')->sole()->notes)
        ->toBe(['Le forgeron y est mort.']);

    $carte = $this->actingAs($this->joueur)
        ->getJson(route('parties.carte', $this->partie))
        ->json();

    expect($carte['lieux'][0]['faits'])->toBe(['Le forgeron y est mort.']);
});

it('garde les faits les plus recents et borne leur longueur', function (): void {
    $service = app(CarteDuMonde::class);

    // Un roman n'entre pas dans une infobulle.
    $service->annoter($this->partie, 'Bree', str_repeat('a', 500));

    foreach (range(1, 9) as $i) {
        $service->annoter($this->partie, 'Bree', "Fait numero {$i}.");
    }

    $faits = MapPlace::where('campaign_id', $this->partie->id)->sole()->notes;

    expect($faits)->toHaveCount(8)
        ->and($faits[0])->toBe('Fait numero 2.')
        ->and($faits[7])->toBe('Fait numero 9.')
        ->and(mb_strlen($service->pour($this->partie)['lieux'][0]['faits'][0]))
        ->toBeLessThanOrEqual(200);
});

/*
|--------------------------------------------------------------------------
| La position initiale de la compagnie
|--------------------------------------------------------------------------
|
| Mesure en production le 8 decembre 2026 : zero position sur toutes les
| parties, le MJ ne remplit pas `carte.positions` de lui-meme. Le serveur
| pose donc la compagnie sur le premier lieu de l'ouverture, et il ne
| reste au MJ qu'a declarer les deplacements.
*/

it('pose la compagnie entiere sur un lieu, sans toucher aux fanions deja places', function (): void {
    $service = app(CarteDuMonde::class);

    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Aldric',
    ]);

    $ailleurs = $service->lieuOuCree($this->partie, 'Fondcombe');
    $deja = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => User::factory()->create()->id,
        'name' => 'Brunehilde',
    ]);
    $deja->forceFill(['map_place_id' => $ailleurs->id])->save();

    $service->poserLaCompagnie($this->partie, 'Bree');

    $bree = MapPlace::where('campaign_id', $this->partie->id)->where('cle', 'bree')->sole();

    expect(Character::where('name', 'Aldric')->sole()->map_place_id)->toBe($bree->id)
        // Un fanion deja place raconte un voyage : on ne le teleporte pas.
        ->and(Character::where('name', 'Brunehilde')->sole()->map_place_id)->toBe($ailleurs->id);
});

it('sert la carte aux membres, et a eux seuls', function (): void {
    app(CarteDuMonde::class)->relier($this->partie, 'Bree', 'Fondcombe');

    $carte = $this->actingAs($this->joueur)
        ->getJson(route('parties.carte', $this->partie))
        ->assertOk()
        ->json();

    expect($carte['lieux'])->toHaveCount(2)
        ->and($carte['liens'])->toHaveCount(1);

    $this->actingAs(User::factory()->create())
        ->getJson(route('parties.carte', $this->partie))
        ->assertForbidden();
});

it('retire le champ carte du schema allege', function (): void {
    $complet = app(ToolRegistry::class)->definitionCloture(
        $this->partie,
        AiModel::factory()->create(['cloture_allegee' => false]),
    );
    $allege = app(ToolRegistry::class)->definitionCloture(
        $this->partie,
        AiModel::factory()->create(['cloture_allegee' => true]),
    );

    expect($complet['input_schema']['properties'])->toHaveKey('carte')
        ->and($allege['input_schema']['properties'])->not->toHaveKey('carte');
});
