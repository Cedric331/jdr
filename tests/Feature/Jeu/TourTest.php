<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\MessageChannel;
use App\Enums\TurnParticipationStatus;
use App\Jobs\ResoudreTourJob;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\User;
use App\Services\Jeu\CampaignService;
use App\Services\Jeu\TurnService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    // Ces tests verifient la DECISION de resoudre, pas la resolution
    // elle-meme : un test dedie couvre le tour complet.
    Bus::fake([ResoudreTourJob::class]);

    $this->hote = User::factory()->create();
    $this->joueur = User::factory()->create();

    $this->partie = Campaign::factory()->create(['owner_id' => $this->hote->id]);
    $this->partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);

    $this->tours = app(TurnService::class);
    $this->tour = $this->tours->ouvrir($this->partie);
});

it('attend tous les joueurs actifs a l ouverture du tour', function (): void {
    expect($this->tour->participants()->count())->toBe(2)
        ->and($this->tour->tousOntRepondu())->toBeFalse()
        ->and($this->tours->attendus($this->tour))->toHaveCount(2);
});

it('ne resout le tour que lorsque tout le monde a joue', function (): void {
    $this->actingAs($this->joueur)->post(route('parties.tour.valider', $this->partie));

    expect($this->tour->fresh()->tousOntRepondu())->toBeFalse();

    $this->actingAs($this->hote)->post(route('parties.tour.passer', $this->partie));

    expect($this->tour->fresh()->tousOntRepondu())->toBeTrue()
        ->and($this->tour->fresh()->doitEtreResolu())->toBeTrue();
});

it('compte un joueur qui passe comme ayant joue', function (): void {
    $this->actingAs($this->joueur)->post(route('parties.tour.passer', $this->partie));

    expect($this->tours->attendus($this->tour->fresh()))
        ->toHaveCount(1)
        ->and(collect($this->tours->attendus($this->tour->fresh()))->pluck('id'))
        ->not->toContain($this->joueur->id);
});

/**
 * Une validation est DEFINITIVE.
 *
 * Le bouton « revenir en arriere » existait, et il n'aurait pas du : des
 * que le dernier joueur valide, le tour part en resolution. Reprendre sa
 * parole apres coup revenait a retirer une action que le MJ pouvait deja
 * avoir lue, et la course entre les deux ne se voyait nulle part.
 */
it('ne laisse aucun chemin pour revenir sur une validation', function (): void {
    $this->actingAs($this->joueur)->post(route('parties.tour.valider', $this->partie));

    expect($this->tour->fresh()->participants()->whereKey($this->joueur->id)
        ->first()->pivot->status)->toBe(TurnParticipationStatus::Valide->value)
        ->and(Route::has('parties.tour.devalider'))->toBeFalse();
});

/**
 * Le minuteur part de la PREMIERE validation, pas de l'ouverture du tour :
 * tant que personne n'a joue, rien n'est impose.
 */
it('ne demarre le minuteur qu a la premiere validation', function (): void {
    expect($this->tour->first_ready_at)->toBeNull()
        ->and($this->tour->minuteurExpire())->toBeFalse();

    $this->actingAs($this->joueur)->post(route('parties.tour.valider', $this->partie));

    expect($this->tour->fresh()->first_ready_at)->not->toBeNull();
});

it('resout le tour quand le minuteur expire, meme si quelqu un manque', function (): void {
    $this->actingAs($this->joueur)->post(route('parties.tour.valider', $this->partie));

    $tour = $this->tour->fresh();
    $tour->forceFill(['first_ready_at' => now()->subMinutes(10)])->save();

    expect($tour->fresh()->tousOntRepondu())->toBeFalse()
        ->and($tour->fresh()->minuteurExpire())->toBeTrue()
        ->and($tour->fresh()->doitEtreResolu())->toBeTrue();
});

it('laisse l hote forcer la resolution, et personne d autre', function (): void {
    $this->actingAs($this->joueur)
        ->post(route('parties.tour.forcer', $this->partie))
        ->assertForbidden();

    $this->actingAs($this->hote)
        ->post(route('parties.tour.forcer', $this->partie))
        ->assertRedirect();

    expect($this->tour->fresh()->tousOntRepondu())->toBeTrue();
});

/**
 * Le verrou est ce qui garantit qu'un tour n'est jamais resolu deux fois,
 * donc qu'on ne paie jamais deux fois le meme appel a l'API.
 */
it('ne laisse prendre le verrou de resolution qu une seule fois', function (): void {
    $premier = $this->tours->verrouiller($this->tour);
    $second = $this->tours->verrouiller($this->tour->fresh());

    expect($premier)->not->toBeNull()
        ->and($second)->toBeNull()
        ->and($this->tour->fresh()->resolution_attempts)->toBe(1);
});

it('rend le verrou quand la resolution echoue', function (): void {
    $this->tours->verrouiller($this->tour);
    $this->tours->liberer($this->tour->fresh());

    expect($this->tours->verrouiller($this->tour->fresh()))->not->toBeNull();
});

it('fait entrer un arrivant en cours de partie sans bloquer le tour', function (): void {
    // La table accueille encore apres le lancement (6 decembre 2026), mais
    // l'arrivant n'a pas de personnage : il entre INACTIF, et le tour
    // ouvert ne l'attend pas. Il deviendra un joueur attendu quand sa
    // fiche sera prete et validee.
    $retardataire = User::factory()->create();

    app(CampaignService::class)->rejoindre($this->partie, $retardataire);

    expect($this->partie->members()->whereKey($retardataire->id)->exists())->toBeTrue()
        ->and($this->tour->fresh()->participants()->count())->toBe(2);
});

it('rattache les messages de jeu au tour courant, mais pas le hors-jeu', function (): void {
    $this->actingAs($this->joueur)->post(route('parties.messages.store', $this->partie), [
        'contenu' => 'Je pousse la porte de l auberge.',
        'canal' => 'public',
    ]);

    $this->actingAs($this->joueur)->post(route('parties.messages.store', $this->partie), [
        'contenu' => 'On se retrouve a 21h ?',
        'canal' => 'hors_jeu',
    ]);

    $public = Message::where('channel', MessageChannel::Public)->first();
    $horsJeu = Message::where('channel', MessageChannel::HorsJeu)->first();

    // Le temps du jeu est fige pendant une discussion entre joueurs.
    expect($public->turn_id)->toBe($this->tour->id)
        ->and($horsJeu->turn_id)->toBeNull();
});

it('marque une question de regles comme hors-fiction', function (): void {
    $this->actingAs($this->joueur)->post(route('parties.messages.store', $this->partie), [
        'contenu' => 'HJ : la charge donne bien -3 ?',
        'canal' => 'prive_mj',
        'hors_fiction' => true,
    ]);

    expect(Message::first()->estHorsFiction())->toBeTrue();
});

it('n accepte pas une question hors-fiction sur un autre canal que le prive MJ', function (): void {
    $this->actingAs($this->joueur)->post(route('parties.messages.store', $this->partie), [
        'contenu' => 'Je frappe.',
        'canal' => 'public',
        'hors_fiction' => true,
    ]);

    // Sur le canal public, la case n'a pas de sens : le message reste une
    // action de personnage.
    expect(Message::first()->estHorsFiction())->toBeFalse();
});

it('interdit d ecrire dans une partie dont on n est pas membre', function (): void {
    $etranger = User::factory()->create();

    $this->actingAs($etranger)
        ->post(route('parties.messages.store', $this->partie), [
            'contenu' => 'Je passe par la.',
            'canal' => 'public',
        ])
        ->assertForbidden();
});

it('envoie le tour en resolution des que tout le monde a joue', function (): void {
    $this->actingAs($this->joueur)->post(route('parties.tour.valider', $this->partie));

    Bus::assertNotDispatched(ResoudreTourJob::class);

    $this->actingAs($this->hote)->post(route('parties.tour.valider', $this->partie));

    Bus::assertDispatched(
        ResoudreTourJob::class,
        fn (ResoudreTourJob $job) => $job->turnId === $this->tour->id,
    );
});

it('envoie le tour en resolution quand l hote force', function (): void {
    $this->actingAs($this->hote)->post(route('parties.tour.forcer', $this->partie));

    Bus::assertDispatched(ResoudreTourJob::class);
});

/**
 * Un tour ou personne n'a encore joue n'expire jamais : aucun appel
 * facture ne peut partir dans le dos des joueurs.
 */
it('n envoie rien quand personne n a encore joue', function (): void {
    $this->artisan('jdr:resoudre-tours-expires')->assertSuccessful();

    Bus::assertNotDispatched(ResoudreTourJob::class);
});

it('envoie le tour en resolution quand le minuteur a expire', function (): void {
    $this->actingAs($this->joueur)->post(route('parties.tour.valider', $this->partie));

    $this->tour->fresh()->forceFill(['first_ready_at' => now()->subMinutes(10)])->save();

    Bus::fake([ResoudreTourJob::class]);
    $this->artisan('jdr:resoudre-tours-expires')->assertSuccessful();

    Bus::assertDispatched(ResoudreTourJob::class);
});
