<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\AuthorType;
use App\Enums\CampaignRole;
use App\Enums\MessageChannel;
use App\Events\PrivateMessage;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Message;
use App\Models\Ruleset;
use App\Models\User;
use App\Services\Gm\ContextBuilder;
use App\Services\Gm\ToolRegistry;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Jeu\MessageService;
use App\Services\Jeu\TurnService;
use Illuminate\Support\Facades\Event;

/**
 * Ce qui est dit au MJ en prive doit le rester.
 *
 * Le secret se joue a QUATRE endroits, et il suffit qu'un seul cede : la
 * base (qui peut lire), l'ecran (ce qu'on envoie au navigateur), le temps
 * reel (sur quel canal), et le PROMPT (ce que l'IA accepte de reveler).
 * Les trois premiers sont du code ; le dernier est une consigne, et c'est
 * le plus facile a oublier.
 */
beforeEach(function (): void {
    // ContextBuilder refuse d'assembler un prompt sans modele actif.
    AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-test', 'min_cacheable_tokens' => 10]);

    $this->hote = User::factory()->create(['name' => 'Cedric']);
    $this->joueur = User::factory()->create(['name' => 'Elwen']);
    $this->tiers = User::factory()->create(['name' => 'Thrain']);

    $this->partie = Campaign::factory()->create([
        'ruleset_id' => Ruleset::factory()->create([
            'core_prompt' => str_repeat('Regle condensee. ', 50),
        ])->id,
    ]);

    $this->partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);
    $this->partie->members()->attach($this->tiers->id, ['role' => CampaignRole::Joueur->value]);

    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Elwen',
    ]);

    $this->tour = app(TurnService::class)->ouvrir($this->partie);
});

/*
|--------------------------------------------------------------------------
| Ce que le joueur envoie
|--------------------------------------------------------------------------
*/

it('cache aux autres joueurs un message prive adresse au MJ', function (): void {
    app(MessageService::class)->poster(
        $this->partie,
        $this->joueur,
        'Je glisse la main vers la bourse du marchand.',
        MessageChannel::PriveMj,
    );

    // L'auteur le voit.
    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->has('messages', 1));

    // Les autres, non. Pas meme l'hote.
    foreach ([$this->tiers, $this->hote] as $autre) {
        $this->actingAs($autre)
            ->get(route('parties.show', $this->partie))
            ->assertInertia(fn ($page) => $page->has('messages', 0));
    }
});

it('cache une question de regles aux autres joueurs', function (): void {
    app(MessageService::class)->poster(
        $this->partie,
        $this->joueur,
        'Est-ce que la blessure grave se cumule avec la fatigue ?',
        MessageChannel::PriveMj,
        horsFiction: true,
    );

    $this->actingAs($this->tiers)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->has('messages', 0));

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->has('messages', 1)
            ->where('messages.0.horsFiction', true));
});

/*
|--------------------------------------------------------------------------
| Ce que le MJ repond
|--------------------------------------------------------------------------
*/

it('n adresse la reponse du MJ qu au joueur concerne', function (): void {
    Event::fake([PrivateMessage::class]);

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'messages_prives' => [[
            'joueur' => 'Elwen',
            'contenu' => 'Tu sens la bourse ceder. Personne ne t a vue.',
        ]],
    ]);

    $reponse = Message::where('author_type', AuthorType::Mj)->sole();

    expect($reponse->channel)->toBe(MessageChannel::PriveMj)
        ->and($reponse->recipient_user_id)->toBe($this->joueur->id);

    // Lisible par son destinataire seulement.
    expect($this->joueur->can('view', $reponse))->toBeTrue()
        ->and($this->tiers->can('view', $reponse))->toBeFalse();

    // Et diffusee sur le canal prive de ce joueur, jamais sur celui de la
    // partie : le temps reel ne doit pas trahir ce que la base protege.
    Event::assertDispatched(
        PrivateMessage::class,
        fn (PrivateMessage $e) => $e->broadcastOn()->name
            === "private-campaign.{$this->partie->id}.user.{$this->joueur->id}",
    );
});

it('ne montre pas la reponse du MJ aux autres, meme a l hote', function (): void {
    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'messages_prives' => [[
            'joueur' => 'Elwen',
            'contenu' => 'La bourse contient trente pieces.',
        ]],
    ]);

    $this->actingAs($this->hote)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->has('messages', 0));

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->has('messages', 1));
});

/*
|--------------------------------------------------------------------------
| Ce que le PROMPT demande
|--------------------------------------------------------------------------
*/

it('marque les actions privees comme telles dans le prompt', function (): void {
    app(MessageService::class)->poster(
        $this->partie,
        $this->joueur,
        'Je fouille discretement le coffre.',
        MessageChannel::PriveMj,
    );

    app(MessageService::class)->poster(
        $this->partie,
        $this->tiers,
        'Je monte la garde a la porte.',
        MessageChannel::Public,
    );

    $contexte = app(ContextBuilder::class)->construire($this->tour->fresh());

    $tourCourant = collect($contexte->blocs)->firstWhere('nom', 'tour_courant')->contenu;

    expect($tourCourant)->toContain('prive="oui"')
        // L'action publique ne doit PAS porter la marque.
        ->and($tourCourant)->toContain('Je monte la garde')
        ->and(substr_count($tourCourant, 'prive="oui"'))->toBe(1);
});

it('interdit au MJ de reveler une action privee dans la narration publique', function (): void {
    // Le marquage ne suffit pas : sans consigne, rien n'empeche l'IA de
    // resumer l'action privee dans un texte lu par toute la table. Et une
    // narration diffusee ne se rattrape pas.
    $systeme = collect(app(ContextBuilder::class)->construire($this->tour)->blocs)
        ->firstWhere('nom', 'systeme')->contenu;

    expect($systeme)->toContain('prive="oui"')
        ->and($systeme)->toContain('ne la laisse pas deviner')
        ->and($systeme)->toContain('messages_prives')
        // La question de regles n'existe pas dans la fiction.
        ->and($systeme)->toContain('question_hors_fiction');
});

it('tient le hors-jeu entierement hors du prompt', function (): void {
    app(MessageService::class)->poster(
        $this->partie,
        $this->joueur,
        'On fait une pause dans dix minutes ?',
        MessageChannel::HorsJeu,
    );

    $contexte = app(ContextBuilder::class)->construire($this->tour->fresh());

    $tout = collect($contexte->blocs)->pluck('contenu')->implode("\n");

    // Pas « envoye puis ignore » : jamais charge depuis la base.
    expect($tout)->not->toContain('pause dans dix minutes');
});

/*
|--------------------------------------------------------------------------
| Le quatrieme endroit : ce que le prompt interdit au MJ
|--------------------------------------------------------------------------
|
| La base filtre, le canal Reverb separe, le navigateur range a part. Le
| dernier verrou est une CONSIGNE, et c'est le seul qui ait cede : une
| reponse privee recopiee dans la narration part a toute la table en
| direct et ne se rattrape pas.
*/
it('interdit au MJ de repeter un message prive dans la narration', function (): void {
    $systeme = collect(app(ContextBuilder::class)
        ->construire($this->tour)->blocs)
        ->firstWhere('nom', 'systeme');

    expect($systeme->contenu)
        ->toContain('`messages_prives` ne doit paraitre')
        ->and($systeme->cachable)->toBeTrue();

    $schema = app(ToolRegistry::class)
        ->definitionCloture($this->partie);

    expect($schema['input_schema']['properties']['messages_prives']['description'])
        ->toContain('NE DOIT PARAITRE NULLE PART');
});

/**
 * La consigne vit dans le bloc en cache, lue une fois puis relue de loin.
 * Le rappel, lui, tombe au tour ou le secret se joue vraiment.
 */
it('rappelle le secret au tour qui en porte', function (): void {
    app(MessageService::class)->poster(
        $this->partie,
        $this->joueur,
        'Je fouille la bourse du marchand.',
        MessageChannel::PriveMj,
    );

    $contenu = collect(app(ContextBuilder::class)
        ->construire($this->tour->fresh())->blocs)
        ->firstWhere('nom', 'tour_courant')->contenu;

    expect($contenu)->toContain('<secret>');
});

/** Un tour sans rien de secret ne paie pas le rappel. */
it('ne rappelle rien quand le tour est entierement public', function (): void {
    app(MessageService::class)->poster(
        $this->partie,
        $this->joueur,
        'Je salue le marchand.',
        MessageChannel::Public,
    );

    $contenu = collect(app(ContextBuilder::class)
        ->construire($this->tour->fresh())->blocs)
        ->firstWhere('nom', 'tour_courant')->contenu;

    expect($contenu)->not->toContain('<secret>');
});
