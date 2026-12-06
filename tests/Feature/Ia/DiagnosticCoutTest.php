<?php

declare(strict_types=1);

use App\Enums\AuthorType;
use App\Enums\MessageChannel;
use App\Models\AiCall;
use App\Models\Campaign;
use App\Models\Message;

/**
 * `jdr:diagnostic` relit `ai_calls` a la place de l'oeil humain.
 *
 * La table enregistre tout depuis la phase 2, mais rien ne la relisait tour
 * par tour : le taux de cache, la repartition de la sortie et les
 * allers-retours reels ne se decouvraient qu'en fouillant la base a la
 * main, c'est-a-dire jamais. La commande designe le levier, elle ne juge
 * pas : la qualite de la narration prime sur son cout, decision actee.
 */
it('previent quand rien n a ete joue sur la fenetre', function (): void {
    $this->artisan('jdr:diagnostic')
        ->expectsOutputToContain('Aucune narration aboutie')
        ->assertSuccessful();
});

it('ne signale rien quand les leviers sont la ou on les attend', function (): void {
    // Cache a 86 %, recit majoritaire, quatre allers-retours : le profil
    // d'un tour sain, tel que CostGuard l'estime.
    AiCall::factory()->count(3)->create([
        'recit_signes' => 1_900,
        'reflexion_signes' => 900,
        'outils_signes' => 400,
        'allers_retours' => 4,
        'prompt_version' => 'v1',
    ]);

    $this->artisan('jdr:diagnostic')
        ->expectsOutputToContain('Rien a signaler')
        ->assertSuccessful();
});

it('signale un taux de cache sous la cible et les appels a froid', function (): void {
    // Tout plein tarif, aucune activite de cache : la signature d'un octet
    // volatil avant un point de cache, ou d'un point de cache absent.
    AiCall::factory()->count(2)->create([
        'input_tokens' => 9_000,
        'cache_read_tokens' => 0,
        'cache_write_tokens' => 0,
    ]);

    $this->artisan('jdr:diagnostic')
        ->expectsOutputToContain('octet volatil')
        ->expectsOutputToContain('sans AUCUNE activite de cache')
        ->assertSuccessful();
});

it('designe le schema de cloturer_tour quand les formulaires dominent la sortie', function (): void {
    AiCall::factory()->create([
        'recit_signes' => 200,
        'reflexion_signes' => 100,
        'outils_signes' => 900,
        'allers_retours' => 4,
    ]);

    $this->artisan('jdr:diagnostic')
        ->expectsOutputToContain('cloturer_tour')
        ->assertSuccessful();
});

it('previent quand CostGuard sous-evalue les allers-retours', function (): void {
    // Sept allers-retours reels pour quatre estimes : le garde-fou laisse
    // passer des appels qu'il devrait refuser, et c'est exactement ce que
    // la mesure existe pour attraper.
    AiCall::factory()->create([
        'recit_signes' => 1_900,
        'reflexion_signes' => 900,
        'outils_signes' => 400,
        'allers_retours' => 7,
    ]);

    $this->artisan('jdr:diagnostic')
        ->expectsOutputToContain('AI_ALLERS_RETOURS')
        ->assertSuccessful();
});

it('dit quand la mesure n existe pas encore, plutot que d afficher des zeros', function (): void {
    // Un appel anterieur aux compteurs : signes et allers-retours a null.
    AiCall::factory()->create([
        'recit_signes' => null,
        'reflexion_signes' => null,
        'outils_signes' => null,
        'allers_retours' => null,
    ]);

    $this->artisan('jdr:diagnostic')
        ->expectsOutputToContain('Pas encore mesuree')
        ->expectsOutputToContain('Pas encore mesures')
        ->assertSuccessful();
});

/*
 * Les narrations SANS accents, faute certaine et mesurable : un texte
 * francais de plus de 300 signes sans un seul caractere accentue n'existe
 * pas. Constate sur Haiku 5.5 a medium, des tours entiers sortaient ainsi
 * malgre la regle du bloc prescriptif. Le serveur compte, gratuitement, la
 * ou un humain devrait relire chaque seance.
 */
it('compte les narrations ecrites sans accents', function (): void {
    AiCall::factory()->create([
        'recit_signes' => 1_900, 'reflexion_signes' => 900,
        'outils_signes' => 400, 'allers_retours' => 4, 'prompt_version' => 'v1',
    ]);

    $partie = Campaign::factory()->create();

    Message::factory()->create([
        'campaign_id' => $partie->id,
        'author_type' => AuthorType::Mj,
        'channel' => MessageChannel::Public,
        'content' => str_repeat('Berwen s approche de la porte basse du moulin, le dos contre le mur. ', 6),
    ]);

    Message::factory()->create([
        'campaign_id' => $partie->id,
        'author_type' => AuthorType::Mj,
        'channel' => MessageChannel::Public,
        'content' => str_repeat('Aldric avance d une haie à l autre, sans quitter la piste des yeux. ', 6),
    ]);

    $this->artisan('jdr:diagnostic')
        ->expectsOutputToContain('1 narration(s) sur 2 sans un seul accent')
        ->expectsOutputToContain('sans aucun accent')
        ->assertSuccessful();
});
