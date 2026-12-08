<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\AuthorType;
use App\Enums\CampaignRole;
use App\Enums\MessageChannel;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Message;
use App\Models\Ruleset;
use App\Models\User;
use App\Services\Gm\ContextBuilder;
use App\Services\Jeu\TurnService;

/**
 * Trois regimes de lecture dans un meme fil.
 *
 * Le MJ decrit, ses personnages parlent, et le serveur lance les des. Les
 * trois arrivaient melanges : meme police, meme ton, meme bloc. Ce qui les
 * separe desormais tient a un seul endroit, le decoupage du serveur, et la
 * voix comme l'ecran s'en servent. Sans cela, on finirait par entendre une
 * replique la ou on n'en voit pas.
 */
beforeEach(function (): void {
    $this->joueur = User::factory()->create(['name' => 'Elwen']);

    $this->partie = Campaign::factory()->create();
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);
});

/*
|--------------------------------------------------------------------------
| Ce que recoit l'ecran
|--------------------------------------------------------------------------
*/

it('sert le recit du MJ deja decoupe', function (): void {
    Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'author_type' => AuthorType::Mj,
        'channel' => MessageChannel::Public,
        'content' => 'Il pose la chope. « Ne montez pas ce soir. » Il se détourne.',
    ]);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('messages.0.segments', [
                ['texte' => 'Il pose la chope. ', 'dialogue' => false],
                ['texte' => '« Ne montez pas ce soir. »', 'dialogue' => true, 'seule' => false],
                ['texte' => ' Il se détourne.', 'dialogue' => false],
            ]));
});

it('ne decoupe pas l action d un joueur', function (): void {
    Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'author_type' => AuthorType::Joueur,
        'channel' => MessageChannel::Public,
        'content' => 'Je dis « bonjour » et je m’approche.',
    ]);

    // Une action est courte, et rien n'y tient le role du dialogue : la
    // decouper ne ferait qu'alourdir ce qui part au navigateur.
    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->where('messages.0.segments', null));
});

it('decoupe aussi une reponse privee du MJ', function (): void {
    // Un message prive du MJ est du recit lui aussi : il merite la meme
    // lecture, a l'ecran comme a la voix.
    $prive = Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'author_type' => AuthorType::Mj,
        'channel' => MessageChannel::PriveMj,
        'recipient_user_id' => $this->joueur->id,
        'content' => '« Personne ne t’a vue », souffle une voix derrière toi.',
    ]);

    expect($prive->segments())->toBe([
        ['texte' => '« Personne ne t’a vue »', 'dialogue' => true, 'seule' => false],
        ['texte' => ', souffle une voix derrière toi.', 'dialogue' => false],
    ]);
});

it('rend le texte exact une fois les parties recollees', function (): void {
    $recit = "Le garde barre le passage.\n\n« Personne ne passe cette nuit. »\n\nIl ne bouge plus.";

    $message = Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'author_type' => AuthorType::Mj,
        'content' => $recit,
    ]);

    // L'invariant qui rend l'affichage sur : on met en italique, on ne
    // reecrit jamais ce que le MJ a ecrit.
    expect(collect($message->segments())->pluck('texte')->implode(''))->toBe($recit);
});

/*
|--------------------------------------------------------------------------
| Ce qu'on demande au MJ
|--------------------------------------------------------------------------
*/

it('demande les guillemets et interdit de rejouer les des, dans le bloc en cache', function (): void {
    AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-test', 'min_cacheable_tokens' => 10]);

    $this->partie->update([
        'ruleset_id' => Ruleset::factory()->create([
            'core_prompt' => str_repeat('Regle condensee. ', 50),
        ])->id,
    ]);

    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Elwen',
    ]);

    $tour = app(TurnService::class)->ouvrir($this->partie->fresh());

    $systeme = collect(app(ContextBuilder::class)->construire($tour)->blocs)
        ->firstWhere('nom', 'systeme');

    expect($systeme->contenu)
        ->toContain('guillemets')
        ->toContain('Ne reecris jamais un jet de des')
        // Le fil affiche le texte tel quel : une etoile de markdown s'y
        // lit comme une etoile.
        ->toContain('N\'emploie aucune marque de mise en forme')
        // La consigne vit dans le bloc systeme, donc en cache : elle ne
        // coute son plein tarif qu'une fois, pas a chaque tour.
        ->and($systeme->cachable)->toBeTrue();
});

/**
 * Les deux moities du bloc systeme doivent dire la meme chose.
 *
 * Le prompt condense et les consignes de format arrivent collees, dans le
 * meme bloc. Le condense demandait d'afficher les jets avec leur detail,
 * heritage d'une partie jouee dans une conversation ou le MJ tenait
 * lui-meme la feuille ; le format lui interdit de les reecrire, puisque le
 * serveur les affiche deja. Le MJ recevait les deux.
 *
 * Les regles, elles, ne bougent pas : c'est le RESUME qu'on redige, et
 * c'est lui qui devait s'aligner sur la plateforme.
 */
it('ne demande pas au MJ d afficher des jets que le serveur affiche deja', function (): void {
    $condense = (string) file_get_contents(
        base_path('database/data/core-prompt-terre-du-milieu.md'),
    );

    expect($condense)
        ->not->toContain('affiche les jets')
        ->toContain('ne réécris jamais un jet');
});

/**
 * Ne pas réécrire les chiffres d'un jet ne veut pas dire taire le jeu.
 *
 * Le serveur affiche le jet, il n'explique pas la règle qui l'a provoqué
 * ni ce qu'elle produit. Sans cette consigne, le MJ rendait une belle
 * prose où l'attaque gratuite, le malus d'encerclement et l'XP gagnée
 * n'apparaissaient nulle part : le joueur lisait une histoire au lieu de
 * jouer une partie.
 */
it('demande au MJ d expliquer la regle qu il applique', function (): void {
    AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-regles', 'min_cacheable_tokens' => 10]);

    $this->partie->update([
        'ruleset_id' => Ruleset::factory()->create([
            'core_prompt' => str_repeat('Regle condensee. ', 50),
        ])->id,
    ]);

    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Elwen',
    ]);

    $tour = app(TurnService::class)->ouvrir($this->partie->fresh());

    $systeme = collect(app(ContextBuilder::class)->construire($tour)->blocs)
        ->firstWhere('nom', 'systeme');

    expect($systeme->contenu)
        ->toContain('attaque gratuite')
        ->toContain('PV perdus, XP gagnes')
        // Et sans contredire la consigne qui la precede.
        ->toContain('Ne reecris jamais un jet de des');
});
