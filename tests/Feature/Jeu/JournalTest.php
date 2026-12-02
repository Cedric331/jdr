<?php

declare(strict_types=1);

use App\Enums\SceneStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\JournalEntry;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\TurnOutcomeApplier;

/**
 * Le journal de la partie.
 *
 * Il se lit dans l'ordre ou l'histoire s'est faite, et chaque entree porte
 * la date du CALENDRIER, pas l'heure reelle : une seance de deux heures
 * peut couvrir trois semaines de voyage.
 */
beforeEach(function (): void {
    $this->partie = Campaign::factory()->create();
    $this->joueur = User::factory()->create();
    $this->partie->members()->attach($this->joueur->id);

    $scene = Scene::factory()->create([
        'campaign_id' => $this->partie->id,
        'status' => SceneStatus::EnCours,
    ]);

    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $scene->id,
    ]);

    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
    ]);
});

function auJournal(array $entrees): void
{
    app(TurnOutcomeApplier::class)->appliquer(test()->tour, ['journal' => $entrees]);
}

it('date une entree du calendrier de jeu', function (): void {
    $this->partie->forceFill(['temps' => ['date' => '12 mars 3019']])->save();

    auJournal([[
        'type' => 'pnj',
        'cle' => 'dorgil',
        'titre' => 'Dorgil',
        'contenu' => 'Lieutenant de la porte est.',
    ]]);

    expect(JournalEntry::firstWhere('key', 'dorgil')->dateDeJeu())
        ->toBe('12 mars 3019');
});

it('garde la date de la premiere rencontre quand le PNJ revient', function (): void {
    $this->partie->forceFill(['temps' => ['date' => '12 mars 3019']])->save();

    auJournal([[
        'type' => 'pnj', 'cle' => 'dorgil', 'titre' => 'Dorgil',
        'contenu' => 'Lieutenant.',
    ]]);

    // Trois jours plus tard, on le revoit : son entree est mise a jour,
    // mais le jour ou on l'a RENCONTRE ne change pas.
    $this->partie->forceFill(['temps' => ['date' => '15 mars 3019']])->save();

    auJournal([[
        'type' => 'pnj', 'cle' => 'dorgil', 'titre' => 'Dorgil',
        'contenu' => 'Il a menace le groupe.',
    ]]);

    $dorgil = JournalEntry::firstWhere('key', 'dorgil');

    expect($dorgil->dateDeJeu())->toBe('12 mars 3019')
        ->and($dorgil->content)->toBe('Il a menace le groupe.');
});

it('n invente pas de date quand le MJ n en tient pas', function (): void {
    auJournal([[
        'type' => 'lieu', 'cle' => 'osgiliath', 'titre' => 'Osgiliath',
        'contenu' => 'Ruines sur les deux rives.',
    ]]);

    expect(JournalEntry::firstWhere('key', 'osgiliath')->dateDeJeu())->toBeNull();
});

it('se rabat sur le jour de l aventure quand aucune date n est tenue', function (): void {
    $this->partie->forceFill(['temps' => ['jours_ecoules' => 12]])->save();

    auJournal([[
        'type' => 'evenement', 'cle' => 'embuscade', 'titre' => 'Embuscade au gue',
        'contenu' => 'Trois orques.',
    ]]);

    // « Jour 12 » situe mieux qu'une ligne vide, et ne suppose pas un
    // calendrier que le MJ ne tient pas encore.
    expect(JournalEntry::firstWhere('key', 'embuscade')->dateDeJeu())->toBe('Jour 12');
});

it('separe les faits du recit, dans un ordre fixe', function (): void {
    auJournal([[
        'type' => 'pnj',
        'cle' => 'dorgil',
        'titre' => 'Dorgil',
        'contenu' => 'Il compte deux fois la dizaine.',
        'meta' => [
            'equipement' => 'Cotte de mailles, épée',
            'role' => 'Lieutenant de la porte est',
            'attitude' => 'mefiant',
        ],
    ]]);

    $faits = JournalEntry::firstWhere('key', 'dorgil')->faits();

    // L'ordre est celui du modele, pas celui ou le MJ les a envoyes : une
    // fiche dont les lignes changent de place ne se lit pas d'un coup
    // d'oeil. Et l'attitude n'en fait pas partie, elle a son etiquette.
    expect(array_column($faits, 'cle'))->toBe(['role', 'equipement']);
});

it('sert le journal dans l ordre de l histoire', function (): void {
    auJournal([['type' => 'lieu', 'cle' => 'bree', 'titre' => 'Bree', 'contenu' => '.']]);
    auJournal([['type' => 'pnj', 'cle' => 'aragorn', 'titre' => 'Grands-Pas', 'contenu' => '.']]);
    auJournal([['type' => 'quete', 'cle' => 'anneau', 'titre' => 'Porter l anneau', 'contenu' => '.']]);

    // Pas par type : un classement par type range bien, mais il perd ce qui
    // fait un journal, la suite des evenements.
    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('journal.0.title', 'Bree')
            ->where('journal.1.title', 'Grands-Pas')
            ->where('journal.2.title', 'Porter l anneau'));
});
