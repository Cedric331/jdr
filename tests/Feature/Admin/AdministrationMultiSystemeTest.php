<?php

declare(strict_types=1);

use App\Enums\CharacterStatus;
use App\Enums\SheetStatus;
use App\Filament\Resources\Characters\Pages\EditCharacter;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Ruleset;
use App\Models\User;
use App\Services\Rules\PackImporter;
use Livewire\Livewire;

/**
 * L'administration devant un second jeu.
 *
 * Le danger n'etait pas qu'elle refuse une fiche de D&D : c'est qu'elle
 * l'ACCEPTE en lui appliquant les formules de la Terre du Milieu. Elle
 * recalculait « PV max = 10 + Endurance » ; une fiche de D&D n'a pas
 * d'Endurance, donc elle ramenait un guerrier de niveau 5 a dix points de
 * vie, puis le TUAIT parce qu'en Terre du Milieu zero point de vie tue.
 *
 * Une correction de fiche doit corriger, pas detruire.
 */
beforeEach(function (): void {
    $this->admin = User::factory()->create(['is_admin' => true]);

    $regles = app(PackImporter::class)->importer(
        dossier: base_path('tests/Fixtures/pack'),
        slug: 'pack-admin',
        label: 'Pack admin',
        systeme: 'dnd5e',
    );

    $this->partie = Campaign::factory()->create(['ruleset_id' => $regles->id]);

    $this->personnage = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'name' => 'Thalin',
        'status' => CharacterStatus::Vivant,
        'sheet_status' => SheetStatus::Prete,
        'creation_roll' => ['valeurs' => [16, 14, 14, 12, 10, 8]],
        'creation_answers' => ['race' => 'Nain', 'classe' => 'Guerrier'],
        'sheet' => [
            'race' => 'Nain',
            'classe' => 'Guerrier',
            'niveau' => 5,
            'de_de_vie' => 10,
            'caracteristiques' => [
                'force' => 16, 'dexterite' => 14, 'constitution' => 14,
                'intelligence' => 12, 'sagesse' => 10, 'charisme' => 8,
            ],
            'pv' => ['actuels' => 44, 'max' => 44, 'temporaires' => 0],
            'ca' => 18,
        ],
    ]);
});

function enregistrerLaFiche(User $admin, Character $personnage, array $changements = []): void
{
    $page = Livewire::actingAs($admin)
        ->test(EditCharacter::class, ['record' => $personnage->getKey()]);

    // `fillForm([])` VIDE le formulaire au lieu de le laisser tel quel :
    // on ne l'appelle donc que quand il y a vraiment quelque chose a
    // changer, sinon le test verifierait un enregistrement a blanc.
    if ($changements !== []) {
        $page->fillForm($changements);
    }

    $page->call('save')->assertHasNoFormErrors();
}

/**
 * LE bug que ce lot ferme : enregistrer sans rien changer ne doit rien
 * changer.
 */
it('ne detruit pas les points de vie d une fiche d un autre jeu', function (): void {
    enregistrerLaFiche($this->admin, $this->personnage);

    $fiche = $this->personnage->fresh()->sheet;

    expect($fiche['pv']['max'])->toBe(44)
        ->and($fiche['pv']['actuels'])->toBe(44)
        // Et aucune Defense de Tolkien ne s'invite sur une fiche de D&D.
        ->and($fiche)->not->toHaveKey('defense');
});

it('ne tue pas un personnage de D&D tombe a zero', function (): void {
    enregistrerLaFiche($this->admin, $this->personnage, ['sheet.pv.actuels' => 0]);

    $personnage = $this->personnage->fresh();

    // En D&D, zero point de vie rend inconscient : la mort demande trois
    // sauvegardes ratees.
    expect($personnage->status)->toBe(CharacterStatus::Vivant)
        ->and($personnage->sheet['pv']['actuels'])->toBe(0);
});

it('tue toujours un personnage de la Terre du Milieu tombe a zero', function (): void {
    $partie = Campaign::factory()->create([
        'ruleset_id' => Ruleset::factory()->create()->id,
    ]);

    $personnage = Character::factory()->create([
        'campaign_id' => $partie->id,
        'status' => CharacterStatus::Vivant,
        'sheet_status' => SheetStatus::Prete,
        'creation_roll' => ['valeurs' => [14, 12, 12, 10, 10, 8], 'fortune' => 30],
        'sheet' => [
            'peuple' => 'Homme',
            'caracteristiques' => [
                'force' => 14, 'endurance' => 12, 'dexterite' => 12,
                'intelligence' => 10, 'perception' => 10, 'charisme' => 8,
            ],
            'pv' => ['actuels' => 22, 'max' => 22],
        ],
    ]);

    enregistrerLaFiche($this->admin, $personnage, ['sheet.pv.actuels' => 0]);

    expect($personnage->fresh()->status)->toBe(CharacterStatus::Mort);
});

/**
 * La ligne d'etat suit le jeu : celle de D&D porte la classe d'armure, pas
 * la Defense.
 */
it('reecrit la ligne d etat avec celle du jeu', function (): void {
    enregistrerLaFiche($this->admin, $this->personnage);

    expect($this->personnage->fresh()->compact_line)
        ->toContain('CA 18')
        ->toContain('PV 44/44');
});
