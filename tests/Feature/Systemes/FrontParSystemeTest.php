<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\SheetStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Ruleset;
use App\Models\User;
use App\Systemes\Registre;
use Tests\Support\SystemeAutreMonde;

/**
 * Le navigateur doit savoir QUEL JEU se joue.
 *
 * Sans cette cle, il n'a aucun moyen de choisir entre une fiche qui montre
 * une barre d'Ombre et des emplacements de sac, et une qui montrera une CA
 * et des emplacements de sorts. Resoudre a l'aveugle afficherait des
 * chiffres qui ne veulent rien dire, et le joueur n'aurait pas de quoi s'en
 * apercevoir.
 */
beforeEach(function (): void {
    app(Registre::class)->enregistrer('autre-monde', SystemeAutreMonde::class);

    $this->joueur = User::factory()->create();
});

function partiePourLeJeu(User $joueur, string $systeme): Campaign
{
    $partie = Campaign::factory()->create([
        'owner_id' => $joueur->id,
        'status' => CampaignStatus::EnCours,
        'ruleset_id' => Ruleset::factory()->create([
            'slug' => $systeme,
            'systeme' => $systeme,
        ])->id,
    ]);

    $partie->members()->attach($joueur->id, ['role' => CampaignRole::Hote->value]);

    return $partie;
}

it('annonce le jeu de la partie a la salle', function (string $systeme): void {
    $partie = partiePourLeJeu($this->joueur, $systeme);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $partie))
        ->assertInertia(fn ($page) => $page
            ->component('Parties/Salle')
            ->where('partie.systeme', $systeme));
})->with(['terre-du-milieu', 'autre-monde']);

it('annonce le jeu de la partie a l ecran de creation', function (string $systeme): void {
    $partie = partiePourLeJeu($this->joueur, $systeme);
    $partie->forceFill(['status' => CampaignStatus::Brouillon])->save();

    $this->actingAs($this->joueur)
        ->get(route('parties.personnage', $partie))
        ->assertInertia(fn ($page) => $page
            ->component('Parties/Personnage')
            ->where('partie.systeme', $systeme));
})->with(['terre-du-milieu', 'autre-monde']);

/**
 * La fiche affichee est celle du jeu, pas celle du moteur : la charge
 * portee se deduit de la Force et de l'inventaire selon les regles de CE
 * jeu, et n'est jamais ecrite en base.
 */
it('enrichit la fiche avec ce que le jeu en deduit', function (): void {
    $partie = partiePourLeJeu($this->joueur, 'terre-du-milieu');

    Character::factory()->create([
        'campaign_id' => $partie->id,
        'user_id' => $this->joueur->id,
        'sheet_status' => SheetStatus::Prete,
    ]);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $partie))
        ->assertInertia(fn ($page) => $page
            ->has('maFiche.sheet.charge.max')
            ->has('maFiche.sheet.charge.occupes')
            ->has('maFiche.sheet.charge.surcharge'));
});
