<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\SheetStatus;
use App\Jobs\OuvrirSceneJob;
use App\Mail\InvitationALaTable;
use App\Mail\PartieCommence;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Ruleset;
use App\Models\User;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\Fake\FakeNarrationProvider;
use App\Services\Gm\CostGuard;
use App\Services\Gm\ScenePromptBuilder;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Invitations\InvitationService;
use App\Services\Jeu\TurnService;
use App\Services\Rules\RulesImporter;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->hote = User::factory()->create();
    Ruleset::factory()->create();
});

it('cree une partie en brouillon, sans scene ni tour', function (): void {
    $this->actingAs($this->hote)
        ->post(route('parties.store'), [
            'title' => 'Les Ombres de Bree',
            'world_prompt' => 'Troisieme Age, ton sombre.',
        ])
        ->assertRedirect();

    $partie = Campaign::firstWhere('title', 'Les Ombres de Bree');

    expect($partie)->not->toBeNull()
        ->and($partie->slug)->toBe('les-ombres-de-bree')
        ->and($partie->owner_id)->toBe($this->hote->id)
        ->and($partie->status)->toBe(CampaignStatus::Brouillon)
        // Ni scene ni tour tant que les joueurs n'ont pas de personnage :
        // ouvrir un tour ici ferait payer une narration pour une table de
        // fiches vides.
        ->and($partie->scenes()->count())->toBe(0)
        ->and($partie->turns()->count())->toBe(0);
});

it('inscrit le createur comme hote', function (): void {
    $this->actingAs($this->hote)
        ->post(route('parties.store'), ['title' => 'Table de test']);

    $partie = Campaign::firstWhere('title', 'Table de test');

    expect($this->hote->estHoteDe($partie))->toBeTrue()
        ->and($partie->members()->count())->toBe(1);
});

it('refuse de lancer une partie dont les fiches ne sont pas pretes', function (): void {
    Queue::fake();

    $this->actingAs($this->hote)->post(route('parties.store'), ['title' => 'Trop tot']);

    $partie = Campaign::firstWhere('title', 'Trop tot');

    $this->actingAs($this->hote)
        ->post(route('parties.lancer', $partie))
        ->assertSessionHas('erreur');

    Queue::assertNotPushed(OuvrirSceneJob::class);
    expect($partie->fresh()->status)->toBe(CampaignStatus::Brouillon);
});

it('met l ouverture en file quand toutes les fiches sont pretes', function (): void {
    Queue::fake();

    $this->actingAs($this->hote)->post(route('parties.store'), ['title' => 'Prete']);

    $partie = Campaign::firstWhere('title', 'Prete');

    Character::factory()->create([
        'campaign_id' => $partie->id,
        'user_id' => $this->hote->id,
    ]);

    $this->actingAs($this->hote)
        ->post(route('parties.lancer', $partie))
        ->assertSessionHas('succes');

    Queue::assertPushed(OuvrirSceneJob::class);
});

it('ferme le bouton de lancement a un joueur qui n est pas l hote', function (): void {
    Queue::fake();

    $joueur = User::factory()->create();

    $this->actingAs($this->hote)->post(route('parties.store'), ['title' => 'Chasse gardee']);
    $partie = Campaign::firstWhere('title', 'Chasse gardee');
    $partie->members()->attach($joueur->id, ['role' => CampaignRole::Joueur->value]);

    $this->actingAs($joueur)
        ->post(route('parties.lancer', $partie))
        ->assertForbidden();
});

it('epingle la partie a la derniere version publiee des regles', function (): void {
    $importeur = app(RulesImporter::class);
    $importeur->importer('docs/regles.md', 'database/data/core-prompt-terre-du-milieu.md', slug: 'test-regles');
    $v2 = $importeur->importer('docs/regles.md', 'database/data/core-prompt-terre-du-milieu.md', slug: 'test-regles');

    $this->actingAs($this->hote)->post(route('parties.store'), [
        'title' => 'Partie epinglee',
        'ruleset_id' => $v2->id,
    ]);

    expect(Campaign::firstWhere('title', 'Partie epinglee')->ruleset_id)->toBe($v2->id);
});

it('ne retient que les reglages connus du formulaire', function (): void {
    $this->actingAs($this->hote)->post(route('parties.store'), [
        'title' => 'Reglages',
        'settings' => [
            'longueur_narration' => 'court',
            // `max_tokens` n'est plus un reglage de table : c'est un
            // garde-fou technique, le baisser coupe la reponse et le tour
            // est paye pour rien. Poste quand meme, il est ignore.
            'max_tokens' => 1200,
            // Un reglage inconnu ne doit pas se retrouver en base : c'est
            // `settings` qui pilote le cout d'un tour.
            'modele_secret' => 'gpt-maison',
        ],
    ]);

    $partie = Campaign::firstWhere('title', 'Reglages');

    expect($partie->reglage('longueur_narration'))->toBe('court')
        ->and($partie->reglage('max_tokens'))->toBe(16000)
        ->and($partie->settings)->not->toHaveKey('modele_secret');
});

it('refuse l acces a la salle d une partie dont on n est pas membre', function (): void {
    $partie = Campaign::factory()->create();
    $etranger = User::factory()->create();

    $this->actingAs($etranger)
        ->get(route('parties.show', $partie))
        ->assertForbidden();
});

it('ouvre la salle a un membre de la partie', function (): void {
    $partie = Campaign::factory()->create(['owner_id' => $this->hote->id]);
    $partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);

    $this->actingAs($this->hote)
        ->get(route('parties.show', $partie))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Parties/Salle')
            ->where('partie.estHote', true));
});

it('ne liste que les parties du joueur', function (): void {
    $sienne = Campaign::factory()->create();
    $sienne->members()->attach($this->hote->id);
    Campaign::factory()->create(); // celle d'un autre

    $this->actingAs($this->hote)
        ->get(route('parties.index'))
        ->assertInertia(fn ($page) => $page->has('parties', 1));
});

it('reserve la creation d invitations a l hote', function (): void {
    $partie = Campaign::factory()->create([
        'owner_id' => $this->hote->id,
        'status' => CampaignStatus::Brouillon,
    ]);
    $partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);

    $joueur = User::factory()->create();
    $partie->members()->attach($joueur->id, ['role' => CampaignRole::Joueur->value]);

    $this->actingAs($joueur)
        ->post(route('parties.invitations.store', $partie))
        ->assertForbidden();

    $this->actingAs($this->hote)
        ->post(route('parties.invitations.store', $partie))
        ->assertRedirect()
        ->assertSessionHas('invitation');

    expect($partie->invitations()->count())->toBe(1);
});

/**
 * L'hote invite aussi PAR COURRIEL (7 decembre 2026) : un lien nu colle
 * dans une conversation ne dit ni qui invite, ni a quoi. L'invitation
 * nominative ne vaut qu'une entree.
 */
it('envoie l invitation par courriel quand l hote donne une adresse', function (): void {
    Mail::fake();

    $partie = Campaign::factory()->create([
        'owner_id' => $this->hote->id,
        'status' => CampaignStatus::Brouillon,
        'title' => 'La Compagnie du Val',
    ]);
    $partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);

    $this->actingAs($this->hote)
        ->post(route('parties.invitations.store', $partie), [
            'email' => 'invite@exemple.fr',
        ])
        ->assertRedirect()
        ->assertSessionHas('succes');

    // Le courriel part en FILE, comme les autres : la reponse de l'hote
    // ne doit pas attendre un serveur SMTP.
    Mail::assertQueued(InvitationALaTable::class, function ($courriel) use ($partie) {
        expect($courriel->titre)->toBe($partie->title)
            ->and($courriel->hote)->toBe($this->hote->name)
            // Le lien part EN CLAIR : la base n'en garde que l'empreinte.
            ->and($courriel->lien)->toContain('/rejoindre/')
            ->and($courriel->envelope()->subject)->toContain('vous invite');

        return $courriel->hasTo('invite@exemple.fr');
    });

    expect($partie->invitations()->first()->max_uses)->toBe(1);
});

it('n envoie aucun courriel pour un simple lien partageable', function (): void {
    Mail::fake();

    $partie = Campaign::factory()->create([
        'owner_id' => $this->hote->id,
        'status' => CampaignStatus::Brouillon,
    ]);
    $partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);

    $this->actingAs($this->hote)
        ->post(route('parties.invitations.store', $partie))
        ->assertSessionMissing('succes');

    Mail::assertNothingQueued();
    Mail::assertNothingSent();
});

/**
 * La table ne se ferme plus au lever de rideau : une campagne qui perd un
 * joueur doit pouvoir en accueillir un autre (6 decembre 2026). Seule une
 * histoire CLOSE se refuse.
 */
it('laisse inviter en cours de partie, mais plus quand l histoire est close', function (): void {
    $partie = Campaign::factory()->create([
        'owner_id' => $this->hote->id,
        'status' => CampaignStatus::EnCours,
    ]);
    $partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);

    $this->actingAs($this->hote)
        ->post(route('parties.invitations.store', $partie))
        ->assertSessionHas('invitation');

    $partie->update(['status' => CampaignStatus::Terminee]);

    $this->actingAs($this->hote)
        ->post(route('parties.invitations.store', $partie))
        ->assertForbidden();

    // Et la salle ne propose plus le bouton sur une partie terminee.
    $this->actingAs($this->hote)
        ->get(route('parties.show', $partie))
        ->assertInertia(fn ($page) => $page->where('partie.peutInviter', false));
});

/**
 * Rejoindre une partie lancee : l'arrivant entre, mais INACTIF.
 *
 * Il n'a pas encore de personnage : compte parmi les joueurs attendus, il
 * bloquerait le tour en cours sur quelqu'un qui ne peut rien jouer. Il
 * devient actif quand sa fiche est prete et validee.
 */
it('accueille un arrivant en cours de partie, inactif le temps de sa fiche', function (): void {
    $partie = Campaign::factory()->create([
        'owner_id' => $this->hote->id,
        'status' => CampaignStatus::Brouillon,
    ]);
    $partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);

    $this->actingAs($this->hote)
        ->post(route('parties.invitations.store', $partie))
        ->assertSessionHas('invitation');

    $lien = session('invitation')['lien'];
    $jeton = basename(parse_url($lien, PHP_URL_PATH));

    $partie->update(['status' => CampaignStatus::EnCours]);

    $retardataire = User::factory()->create();

    $this->actingAs($retardataire)
        ->get(route('invitations.rejoindre', $jeton))
        ->assertRedirect(route('parties.show', $partie));

    $membre = $partie->members()->whereKey($retardataire->id)->first();

    expect($membre)->not->toBeNull()
        ->and((bool) $membre->pivot->active)->toBeFalse();

    // Une histoire CLOSE, elle, se refuse toujours.
    $partie->update(['status' => CampaignStatus::Terminee]);

    $autre = User::factory()->create();

    $this->actingAs($autre)
        ->get(route('invitations.rejoindre', $jeton))
        ->assertSessionHas('erreur');

    expect($partie->members()->whereKey($autre->id)->exists())->toBeFalse();
});

/**
 * Etre administrateur ne rouvre pas la table.
 *
 * Le contournement de `before()` accordait tout a un `is_admin` : l'hote
 * d'une partie close voyait donc encore son bouton « Inviter », simplement
 * parce qu'il etait administrateur. Le droit d'administration sert a VOIR
 * et a corriger, pas a defaire une regle du jeu.
 */
it('ferme les invitations meme a un hote administrateur', function (): void {
    $admin = User::factory()->create(['is_admin' => true]);

    $partie = Campaign::factory()->create([
        'owner_id' => $admin->id,
        'status' => CampaignStatus::Terminee,
    ]);
    $partie->members()->attach($admin->id, ['role' => CampaignRole::Hote->value]);

    $this->actingAs($admin)
        ->post(route('parties.invitations.store', $partie))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('parties.show', $partie))
        ->assertInertia(fn ($page) => $page->where('partie.peutInviter', false));
});

/**
 * Le proprietaire supprime sa partie, et personne d'autre.
 *
 * Pas meme un administrateur : la policy l'exclut explicitement, parce que
 * supprimer efface l'histoire de toute la table.
 */
it('laisse le proprietaire supprimer sa partie', function (): void {
    $partie = Campaign::factory()->create(['owner_id' => $this->hote->id]);
    $partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);

    $this->actingAs($this->hote)
        ->delete(route('parties.destroy', $partie))
        ->assertRedirect(route('parties.index'));

    // Plus de suppression seche : la partie attend a la corbeille, et
    // c'est la purge planifiee qui effacera pour de bon.
    expect($partie->fresh())->not->toBeNull()
        ->and($partie->fresh()->enCorbeille())->toBeTrue();
});

it('refuse la suppression a un joueur et a un administrateur', function (): void {
    $partie = Campaign::factory()->create(['owner_id' => $this->hote->id]);

    $joueur = User::factory()->create();
    $partie->members()->attach($joueur->id, ['role' => CampaignRole::Joueur->value]);

    $this->actingAs($joueur)
        ->delete(route('parties.destroy', $partie))
        ->assertForbidden();

    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->delete(route('parties.destroy', $partie))
        ->assertForbidden();

    expect(Campaign::find($partie->id))->not->toBeNull();
});

/**
 * L'ouverture laisse une trace que l'ecran peut lire.
 *
 * Sans elle, l'hote cliquait « Lancer la partie » et ne voyait plus rien
 * bouger : le POST rend la main avant que le MJ ait ecrit un mot.
 */
it('marque l ouverture en cours des le lancement', function (): void {
    Queue::fake();

    $this->actingAs($this->hote)->post(route('parties.store'), ['title' => 'En attente']);

    $partie = Campaign::firstWhere('title', 'En attente');

    Character::factory()->create([
        'campaign_id' => $partie->id,
        'user_id' => $this->hote->id,
    ]);

    expect($partie->opening_requested_at)->toBeNull();

    $this->actingAs($this->hote)->post(route('parties.lancer', $partie));

    expect($partie->fresh()->opening_requested_at)->not->toBeNull();

    $this->actingAs($this->hote)
        ->get(route('parties.show', $partie))
        ->assertInertia(fn ($page) => $page->where('partie.ouvertureEnCours', true));
});

/**
 * La table se ferme au lever de rideau, et ses liens avec elle.
 *
 * Un lien distribue pendant la mise en place ne peut plus admettre personne
 * une fois la partie lancee : la policy et l'acceptation le refusent toutes
 * les deux. Le laisser « Valide » en base faisait croire a l'hote que son
 * lien servait encore, et c'est exactement le signalement du lot 0.2 : il
 * l'avait reposte, et l'invite s'est fait refuser sans que personne
 * comprenne pourquoi.
 */
it('revoque les liens d invitation quand la scene s ouvre', function (): void {
    $mj = new FakeNarrationProvider;
    $mj->repondra(narration: 'La scene s ouvre.', cloture: [
        'narration' => 'La scene s ouvre.', 'titre_scene' => 'Ouverture',
    ]);
    app()->instance(NarrationProvider::class, $mj);

    AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-lancement', 'min_cacheable_tokens' => 10]);

    Mail::fake();

    $hote = User::factory()->create();
    $partie = Campaign::factory()->create([
        'owner_id' => $hote->id,
        'status' => CampaignStatus::Brouillon,
    ]);
    $partie->members()->attach($hote->id, ['role' => CampaignRole::Hote->value, 'active' => true]);

    Character::factory()->create([
        'campaign_id' => $partie->id,
        'user_id' => $hote->id,
        'sheet_status' => SheetStatus::Prete,
    ]);

    $invitation = app(InvitationService::class)->pourUnePartie($partie, $hote);

    (new OuvrirSceneJob($partie->id))->handle(
        app(ScenePromptBuilder::class),
        app(CostGuard::class),
        $mj,
        app(TurnOutcomeApplier::class),
        app(TurnService::class),
    );

    expect($partie->fresh()->status)->toBe(CampaignStatus::EnCours)
        ->and($invitation->fresh()->revoked_at)->not->toBeNull()
        ->and($invitation->fresh()->estValide())->toBeFalse();

    // Le moment le plus attendu d'une table asynchrone, et le seul que
    // personne ne peut prevoir : la scene s'ecrit en une minute d'appel,
    // souvent apres que tout le monde a ferme l'onglet.
    Mail::assertQueued(
        PartieCommence::class,
        fn ($courriel) => $courriel->hasTo($hote->email),
    );
});
