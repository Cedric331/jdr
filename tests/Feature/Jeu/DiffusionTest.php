<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\MessageChannel;
use App\Events\MessagePosted;
use App\Events\PlayerReady;
use App\Events\PrivateMessage;
use App\Events\TurnStatusChanged;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\User;
use App\Services\Jeu\MessageService;
use App\Services\Jeu\TurnService;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    $this->hote = User::factory()->create();
    $this->joueur = User::factory()->create();

    $this->partie = Campaign::factory()->create(['owner_id' => $this->hote->id]);
    $this->partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);

    app(TurnService::class)->ouvrir($this->partie);
});

it('diffuse un message public a toute la table', function (): void {
    Event::fake([MessagePosted::class, PrivateMessage::class]);

    app(MessageService::class)->poster(
        $this->partie, $this->joueur, 'Je pousse la porte.', MessageChannel::Public,
    );

    Event::assertDispatched(MessagePosted::class);
    Event::assertNotDispatched(PrivateMessage::class);
});

/**
 * Le hors-jeu est muet cote IA, pas cote joueurs : il doit bien arriver
 * chez tout le monde en direct.
 */
it('diffuse le hors-jeu a la table sans le destiner a l IA', function (): void {
    Event::fake([MessagePosted::class]);

    $message = app(MessageService::class)->poster(
        $this->partie, $this->joueur, 'Pause de cinq minutes.', MessageChannel::HorsJeu,
    );

    Event::assertDispatched(MessagePosted::class);
    expect($message->channel->estEnvoyeAIa())->toBeFalse();
});

/**
 * Le point le plus sensible : un message prive ne doit JAMAIS transiter par
 * le canal partage de la partie, meme pour etre filtre cote navigateur.
 */
it('ne fait jamais passer un message prive par le canal partage', function (): void {
    Event::fake([MessagePosted::class, PrivateMessage::class]);

    app(MessageService::class)->poster(
        $this->partie, $this->joueur, 'Je vole la bourse.', MessageChannel::PriveMj,
    );

    Event::assertNotDispatched(MessagePosted::class);
    Event::assertDispatched(
        PrivateMessage::class,
        fn (PrivateMessage $e) => $e->destinataireId === $this->joueur->id,
    );
});

it('adresse la reponse privee du MJ au seul destinataire', function (): void {
    Event::fake([PrivateMessage::class]);

    $message = Message::factory()->duMj()->create([
        'campaign_id' => $this->partie->id,
        'channel' => MessageChannel::PriveMj,
        'recipient_user_id' => $this->joueur->id,
    ]);

    PrivateMessage::dispatch($message, $message->recipient_user_id);

    Event::assertDispatched(
        PrivateMessage::class,
        fn (PrivateMessage $e) => $e->broadcastOn()->name
            === "private-campaign.{$this->partie->id}.user.{$this->joueur->id}",
    );
});

it('annonce qu un joueur a valide son tour', function (): void {
    Event::fake([PlayerReady::class]);

    $this->actingAs($this->joueur)->post(route('parties.tour.valider', $this->partie));

    Event::assertDispatched(
        PlayerReady::class,
        fn (PlayerReady $e) => $e->joueur->id === $this->joueur->id,
    );
});

it('annonce la prise du verrou pour allumer « le MJ ecrit »', function (): void {
    Event::fake([TurnStatusChanged::class]);

    app(TurnService::class)->verrouiller($this->partie->tourCourant());

    Event::assertDispatched(TurnStatusChanged::class);
});

it('nomme les canaux attendus par le navigateur', function (): void {
    $message = Message::factory()->create(['campaign_id' => $this->partie->id]);

    $public = new MessagePosted($message);
    $prive = new PrivateMessage($message, $this->joueur->id);

    expect($public->broadcastOn()->name)->toBe("presence-campaign.{$this->partie->id}")
        ->and($public->broadcastAs())->toBe('message.poste')
        ->and($prive->broadcastOn()->name)
        ->toBe("private-campaign.{$this->partie->id}.user.{$this->joueur->id}")
        ->and($prive->broadcastAs())->toBe('message.prive');
});

/*
|--------------------------------------------------------------------------
| Autorisation des canaux
|--------------------------------------------------------------------------
|
| Les canaux doivent dire exactement la meme chose que les policies HTTP :
| sinon le temps reel ouvre une porte que le reste de l'application ferme.
|
*/

/**
 * En test, le diffuseur par defaut est `null`, et son `auth()` autorise
 * tout : ces tests ne prouveraient rien. On bascule donc sur le diffuseur
 * reel, dont l'autorisation est purement locale — verification puis
 * signature — sans le moindre appel reseau.
 *
 * Les canaux doivent etre reenregistres apres la bascule : `Broadcast::channel()`
 * les attache au driver COURANT, et le nouveau driver nait vierge. Sans ce
 * rechargement, aucun motif ne correspond et tout le monde recoit un 403,
 * y compris les membres legitimes.
 */
beforeEach(function (): void {
    config()->set('broadcasting.default', 'reverb');

    require base_path('routes/channels.php');
});

it('ouvre le canal de la partie a ses membres', function (): void {
    $this->actingAs($this->joueur)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "presence-campaign.{$this->partie->id}",
        ])
        ->assertOk();
});

it('ferme le canal de la partie a un etranger', function (): void {
    $etranger = User::factory()->create();

    $this->actingAs($etranger)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "presence-campaign.{$this->partie->id}",
        ])
        ->assertForbidden();
});

it('interdit d ecouter le canal prive d un autre joueur', function (): void {
    $this->actingAs($this->joueur)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-campaign.{$this->partie->id}.user.{$this->hote->id}",
        ])
        ->assertForbidden();
});

it('autorise un joueur sur son propre canal prive', function (): void {
    $this->actingAs($this->joueur)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-campaign.{$this->partie->id}.user.{$this->joueur->id}",
        ])
        ->assertOk();
});
