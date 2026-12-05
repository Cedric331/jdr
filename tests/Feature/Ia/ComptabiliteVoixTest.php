<?php

declare(strict_types=1);

use App\Enums\AiPurpose;
use App\Models\AiCall;
use App\Models\Campaign;
use App\Services\Voix\ComptabiliteVoix;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * La voix etait le seul poste de depense hors comptabilite : son cout
 * n'entrait ni dans `ai_calls` ni dans le plafond mensuel de CostGuard, et
 * la rentabilite par client se calculait sans lui.
 */
it('enregistre une synthese au signe pres, et elle compte dans la depense du mois', function (): void {
    $partie = Campaign::factory()->create();
    $avant = AiCall::depenseMois();

    // Le tarif vient de la migration : 15 $ le million de signes.
    app(ComptabiliteVoix::class)->enregistrer($partie, str_repeat('a', 2000));

    $appel = AiCall::where('purpose', AiPurpose::Voix)->latest('id')->first();

    expect($appel)->not->toBeNull()
        ->and($appel->campaign_id)->toBe($partie->id)
        ->and($appel->recit_signes)->toBe(2000)
        // 2 000 signes a 15 $ le million : 0,03 $.
        ->and((float) $appel->cost_usd)->toBe(0.03)
        // Le plafond mensuel de CostGuard voit desormais la voix.
        ->and(AiCall::depenseMois())->toBeGreaterThan($avant);
});

/*
 * La lecon des douze images comptees a zero : un tarif absent se
 * JOURNALISE au lieu de passer pour une synthese gratuite.
 */
it('compte a zero et le dit quand le tarif manque', function (): void {
    Log::spy();

    DB::table('ai_prices')->where('provider', 'openai')->where('model', 'gpt-4o-mini-tts')->delete();

    $partie = Campaign::factory()->create();

    app(ComptabiliteVoix::class)->enregistrer($partie, 'Un extrait.');

    $appel = AiCall::where('purpose', AiPurpose::Voix)->latest('id')->first();

    expect((float) $appel->cost_usd)->toBe(0.0);

    Log::shouldHaveReceived('warning')->once();
});
