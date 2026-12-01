<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;

/**
 * Le WAV n'est pas compresse : sans menage, le disque se remplit en silence.
 * Mais une purge trop zelee effacerait l'audio du tour en cours pendant que
 * la table l'ecoute. Les deux bords comptent.
 */
beforeEach(function () {
    Storage::fake('local');
    config(['jdr.voix.disque' => 'local']);
});

/** Pose un fichier audio et le vieillit sur le disque. */
function audio(string $chemin, int $jours = 0): void
{
    Storage::disk('local')->put($chemin, 'de-l-audio');

    if ($jours > 0) {
        touch(Storage::disk('local')->path($chemin), now()->subDays($jours)->getTimestamp());
    }
}

it('efface les fichiers plus vieux que la retention', function () {
    audio('voix/siwis/vieux.wav', jours: 40);

    $this->artisan('jdr:purger-voix', ['--jours' => 30])->assertSuccessful();

    Storage::disk('local')->assertMissing('voix/siwis/vieux.wav');
});

it('garde ce qui est recent', function () {
    audio('voix/siwis/recent.wav', jours: 3);

    $this->artisan('jdr:purger-voix', ['--jours' => 30])->assertSuccessful();

    Storage::disk('local')->assertExists('voix/siwis/recent.wav');
});

it('passe sur tous les timbres, pas seulement celui par defaut', function () {
    // Le chemin porte la voix : une purge qui ne verrait qu'un repertoire
    // laisserait grossir tous les autres.
    audio('voix/tom/vieux.wav', jours: 40);
    audio('voix/jessica/vieux.wav', jours: 40);

    $this->artisan('jdr:purger-voix', ['--jours' => 30])->assertSuccessful();

    Storage::disk('local')->assertMissing('voix/tom/vieux.wav');
    Storage::disk('local')->assertMissing('voix/jessica/vieux.wav');
});

it('ne touche a rien hors du repertoire de la voix', function () {
    // Les sauvegardes de la base vivent sur le meme disque et ont leur
    // propre rotation : la purge de la voix n'a rien a y faire.
    audio('sauvegardes/jdr-vieille.sql.gz', jours: 400);

    $this->artisan('jdr:purger-voix', ['--jours' => 30])->assertSuccessful();

    Storage::disk('local')->assertExists('sauvegardes/jdr-vieille.sql.gz');
});

it('ne supprime rien quand la retention est a zero', function () {
    audio('voix/siwis/vieux.wav', jours: 400);

    $this->artisan('jdr:purger-voix', ['--jours' => 0])->assertSuccessful();

    Storage::disk('local')->assertExists('voix/siwis/vieux.wav');
});

it('ne supprime rien a blanc', function () {
    audio('voix/siwis/vieux.wav', jours: 40);

    $this->artisan('jdr:purger-voix', ['--jours' => 30, '--a-blanc' => true])
        ->assertSuccessful();

    Storage::disk('local')->assertExists('voix/siwis/vieux.wav');
});

it('prend la retention de la configuration quand on ne lui en donne pas', function () {
    config(['jdr.voix.retention_jours' => 7]);

    audio('voix/siwis/vieux.wav', jours: 10);
    audio('voix/siwis/recent.wav', jours: 2);

    $this->artisan('jdr:purger-voix')->assertSuccessful();

    Storage::disk('local')->assertMissing('voix/siwis/vieux.wav');
    Storage::disk('local')->assertExists('voix/siwis/recent.wav');
});
