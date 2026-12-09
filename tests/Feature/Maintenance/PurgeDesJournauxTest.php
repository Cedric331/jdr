<?php

declare(strict_types=1);

use App\Models\AiCall;
use Illuminate\Support\Facades\DB;

/**
 * La promesse « conserves brievement » se tient par une commande, pas par
 * la vigilance : le detail d'erreur d'ai_calls (du JSON libre qui peut
 * citer du texte de jeu) part apres un mois, la ligne comptable reste, et
 * les sessions expirees (adresse IP, navigateur) ne survivent pas a la
 * loterie du ramasse-miettes.
 */
it('vide les details d erreur anciens et garde la ligne comptable', function (): void {
    $vieille = AiCall::factory()->create([
        'error_payload' => ['message' => 'extrait de requete'],
        'created_at' => now()->subDays(45),
    ]);
    $recente = AiCall::factory()->create([
        'error_payload' => ['message' => 'echec d hier'],
        'created_at' => now()->subDay(),
    ]);

    $this->artisan('jdr:purger-journaux')->assertSuccessful();

    expect($vieille->fresh()->error_payload)->toBeNull()
        ->and($vieille->fresh()->cost_usd)->not->toBeNull()
        ->and($recente->fresh()->error_payload)->not->toBeNull();
});

it('supprime les sessions expirees et garde les vivantes', function (): void {
    $duree = (int) config('session.lifetime', 120);

    DB::table('sessions')->insert([
        [
            'id' => 'session-morte',
            'ip_address' => '192.0.2.1',
            'user_agent' => 'Navigateur',
            'payload' => '',
            'last_activity' => now()->subMinutes($duree + 60)->getTimestamp(),
        ],
        [
            'id' => 'session-vivante',
            'ip_address' => '192.0.2.2',
            'user_agent' => 'Navigateur',
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ],
    ]);

    $this->artisan('jdr:purger-journaux')->assertSuccessful();

    expect(DB::table('sessions')->where('id', 'session-morte')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'session-vivante')->exists())->toBeTrue();
});

it('ne purge rien quand la retention est a zero', function (): void {
    $vieille = AiCall::factory()->create([
        'error_payload' => ['message' => 'extrait'],
        'created_at' => now()->subDays(45),
    ]);

    $this->artisan('jdr:purger-journaux', ['--jours' => 0])->assertSuccessful();

    expect($vieille->fresh()->error_payload)->not->toBeNull();
});
