<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\MessageChannel;
use App\Enums\TurnStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Message;
use App\Models\User;
use App\Services\Jeu\MessageService;
use App\Services\Jeu\TurnService;

/**
 * Se corriger avant que le MJ n'ait lu.
 *
 * La frontiere est la validation du tour, et non sa resolution : valider,
 * c'est dire qu'on a fini. Apres la resolution, le MJ a LU le message et a
 * pu batir son recit dessus ; le changer reecrirait l'histoire.
 */
beforeEach(function (): void {
    $this->joueur = User::factory()->create(['name' => 'Elwen']);
    $this->tiers = User::factory()->create(['name' => 'Thrain']);

    $this->partie = Campaign::factory()->create();
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Hote->value]);
    $this->partie->members()->attach($this->tiers->id, ['role' => CampaignRole::Joueur->value]);

    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
    ]);

    // Le tiers a sa fiche AVANT l'ouverture du tour : il en est un vrai
    // participant, et les refus se verifient sur un joueur ordinaire, pas
    // sur l'hote, a qui le masquage reste ouvert.
    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->tiers->id,
    ]);

    $this->tour = app(TurnService::class)->ouvrir($this->partie);

    $this->message = app(MessageService::class)->poster(
        $this->partie,
        $this->joueur,
        'Je pousse la porte.',
    );
});

it('laisse corriger son message tant que le tour n est pas valide', function (): void {
    $this->actingAs($this->joueur)
        ->patch(route('parties.messages.update', [$this->partie, $this->message]), [
            'contenu' => 'Je pousse la porte avec prudence.',
        ])
        ->assertRedirect();

    expect($this->message->fresh()->content)->toBe('Je pousse la porte avec prudence.');
});

it('laisse retirer son message prive au MJ, franchement et non en le masquant', function (): void {
    // Le tour se resout en UN appel, a la fin : au moment du retrait, le MJ
    // n'a rien lu et rien bati dessus. Et une vraie suppression plutot
    // qu'un masquage : un message masque reste en base et obligerait
    // `ContextBuilder` a l'ecarter, un filtre de plus sur le chemin du
    // prompt est exactement la ou les fuites se logent.
    $prive = app(MessageService::class)->poster(
        $this->partie,
        $this->joueur,
        'Je fouille la bourse du marchand sans que les autres le voient.',
        MessageChannel::PriveMj,
    );

    $this->actingAs($this->joueur)
        ->delete(route('parties.messages.destroy', [$this->partie, $prive]))
        ->assertRedirect();

    expect(Message::find($prive->id))->toBeNull();
});

it('refuse de retirer un message public, deja parti a toute la table', function (): void {
    // Les bornes du retrait ne se negocient pas (8 decembre 2026) : un
    // message public est parti en direct chez tous les joueurs, il ne se
    // rattrape pas. La correction, elle, reste ouverte. Verifie sur un
    // joueur ordinaire : l'hote, lui, garde le masquage.
    $duTiers = app(MessageService::class)->poster(
        $this->partie,
        $this->tiers,
        'Je reste en arriere.',
    );

    $this->actingAs($this->tiers)
        ->delete(route('parties.messages.destroy', [$this->partie, $duTiers]))
        ->assertForbidden();

    expect(Message::find($duTiers->id))->not->toBeNull();
});

it('refuse de retirer un message prive apres avoir valide', function (): void {
    $prive = app(MessageService::class)->poster(
        $this->partie,
        $this->tiers,
        'Je garde la carte pour moi.',
        MessageChannel::PriveMj,
    );

    $this->actingAs($this->tiers)->post(route('parties.tour.valider', $this->partie));

    $this->actingAs($this->tiers)
        ->delete(route('parties.messages.destroy', [$this->partie, $prive]))
        ->assertForbidden();

    expect(Message::find($prive->id))->not->toBeNull();
});

it('refuse de corriger apres avoir valide son tour', function (): void {
    $this->actingAs($this->joueur)->post(route('parties.tour.valider', $this->partie));

    $this->actingAs($this->joueur)
        ->patch(route('parties.messages.update', [$this->partie, $this->message]), [
            'contenu' => 'Trop tard.',
        ])
        ->assertForbidden();

    expect($this->message->fresh()->content)->toBe('Je pousse la porte.');
});

it('refuse de corriger un tour deja resolu', function (): void {
    // Le MJ a lu ce message et a pu batir son recit dessus.
    $this->tour->forceFill(['status' => TurnStatus::Resolu])->save();

    $this->actingAs($this->joueur)
        ->patch(route('parties.messages.update', [$this->partie, $this->message]), [
            'contenu' => 'Trop tard.',
        ])
        ->assertForbidden();
});

it('refuse de corriger le message d un autre joueur', function (): void {
    $this->actingAs($this->tiers)
        ->patch(route('parties.messages.update', [$this->partie, $this->message]), [
            'contenu' => 'Ce n est pas moi qui ai ecrit ca.',
        ])
        ->assertForbidden();
});

it('refuse un message qui appartient a une autre partie', function (): void {
    $autre = Campaign::factory()->create();
    $autre->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);

    $this->actingAs($this->joueur)
        ->patch(route('parties.messages.update', [$autre, $this->message]), [
            'contenu' => 'Ailleurs.',
        ])
        ->assertNotFound();
});

it('annonce a l ecran quels messages sont encore modifiables', function (): void {
    $duTiers = app(MessageService::class)->poster(
        $this->partie,
        $this->tiers,
        'Je reste en arriere.',
    );

    $prive = app(MessageService::class)->poster(
        $this->partie,
        $this->joueur,
        'Je glisse la lettre dans ma manche.',
        MessageChannel::PriveMj,
    );

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(function ($page) use ($duTiers, $prive) {
            $messages = collect($page->toArray()['props']['messages']);

            expect($messages->firstWhere('id', $this->message->id)['modifiable'])->toBeTrue()
                ->and($messages->firstWhere('id', $duTiers->id)['modifiable'])->toBeFalse()
                // Le retrait est plus etroit que la correction : le prive
                // au MJ seulement, un public ne se rattrape pas.
                ->and($messages->firstWhere('id', $this->message->id)['retirable'])->toBeFalse()
                ->and($messages->firstWhere('id', $prive->id)['retirable'])->toBeTrue();
        });
});

/*
|--------------------------------------------------------------------------
| Valider n'a de sens qu'apres avoir parle
|--------------------------------------------------------------------------
*/

it('dit a l ecran si le joueur a deja ecrit ce tour', function (): void {
    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->where('tour.jAiEcrit', true));

    // Celui qui n'a rien dit ne doit pas pouvoir valider.
    $this->actingAs($this->tiers)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->where('tour.jAiEcrit', false));
});

/**
 * Avoir parle n'est pas avoir agi DEVANT la table.
 *
 * Valider est definitif, et le cas le plus frequent n'est pas le choix de
 * se taire : c'est le texte reste dans le champ, ecrit et jamais envoye.
 * La salle demande alors confirmation, et il lui faut ce drapeau pour
 * savoir quand se taire.
 */
it('distingue avoir parle d avoir parle en public', function (): void {
    // Celui-ci a poste en public : rien a lui demander.
    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('tour.jAiEcrit', true)
            ->where('tour.jAiParlePublic', true));

    // Une question de regle au MJ compte comme un message du tour, et
    // validait donc sans que personne ne voie rien venir.
    app(MessageService::class)->poster(
        $this->partie,
        $this->tiers,
        'Est-ce que la surcharge se cumule ?',
        MessageChannel::PriveMj,
    );

    $this->actingAs($this->tiers)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('tour.jAiEcrit', true)
            ->where('tour.jAiParlePublic', false));
});

it('ne compte pas le hors-jeu comme une action du tour', function (): void {
    // Le hors-jeu n'appartient a aucun tour : le temps du jeu ne bouge pas.
    app(MessageService::class)->poster(
        $this->partie,
        $this->tiers,
        'On fait une pause ?',
        MessageChannel::HorsJeu,
    );

    $this->actingAs($this->tiers)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->where('tour.jAiEcrit', false));
});

/*
|--------------------------------------------------------------------------
| Le privilege d'administration ne reecrit pas la table
|--------------------------------------------------------------------------
*/

it('ne laisse pas un administrateur corriger le message d un autre', function (): void {
    // Le droit d'administration sert a lire et a masquer, pas a jouer :
    // reecrire ce qu'un joueur a dit changerait ce que le MJ a deja lu.
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->patch(route('parties.messages.update', [$this->partie, $this->message]), [
            'contenu' => 'Je reecris l histoire.',
        ])
        ->assertForbidden();

    expect($this->message->fresh()->content)->toBe('Je pousse la porte.');
});

it('fait masquer, et non supprimer, quand un administrateur retire le message d un autre', function (): void {
    // « Un message se lit et se masque, il ne se reecrit pas » : le
    // privilege couvre le masquage, jamais la suppression franche, qui
    // effacerait ce que la table a dit.
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->delete(route('parties.messages.destroy', [$this->partie, $this->message]))
        ->assertRedirect();

    $message = Message::find($this->message->id);

    expect($message)->not->toBeNull()
        ->and($message->hidden_at)->not->toBeNull();
});
