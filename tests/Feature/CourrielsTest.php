<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Mail\JoueurARejoint;
use App\Mail\MotDePasseModifie;
use App\Mail\PartieEnCorbeille;
use App\Models\Campaign;
use App\Models\User;
use App\Services\Invitations\InvitationService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/**
 * La CONCORDANCE des courriels (7 decembre 2026).
 *
 * « Je veux une concordance entre tous les courriels, aussi simples
 * soient-ils. » Ce test la tient a la place de la vigilance : un
 * courriel neuf qui passerait par un gabarit a lui, ou qui arriverait
 * en anglais par un defaut de Laravel, fait echouer la suite au lieu de
 * partir chez un joueur.
 */
it('fait passer TOUS les courriels par le gabarit de la maison', function (): void {
    $classes = glob(app_path('Mail/*.php')) ?: [];

    expect($classes)->not->toBeEmpty();

    foreach ($classes as $fichier) {
        $source = (string) file_get_contents($fichier);
        $nom = basename($fichier);

        // Un Mailable qui rend une vue brute (`view:` ou `html:`) sort du
        // gabarit : ni en-tete au losange, ni pied, ni theme.
        // Le nom du fichier entre dans l'assertion : une suite rouge
        // doit dire LEQUEL des courriels sort du rang.
        expect([$nom, str_contains($source, 'markdown:')])->toBe([$nom, true]);
        expect([$nom, str_contains($source, 'view:')])->toBe([$nom, false]);
        expect([$nom, str_contains($source, 'html:')])->toBe([$nom, false]);

        preg_match("/markdown: '([^']+)'/", $source, $trouve);

        $gabarit = resource_path(
            'views/'.str_replace('.', '/', $trouve[1] ?? 'absent').'.blade.php',
        );

        expect([$nom, file_exists($gabarit)])->toBe([$nom, true]);
        expect(trim((string) file_get_contents($gabarit)))
            ->toStartWith('<x-mail::message>');
    }
});

it('habille le courrier de La Veillee, et pas du theme d usine', function (): void {
    expect(config('mail.markdown.theme'))->toBe('veillee');

    expect(file_exists(resource_path('views/vendor/mail/html/themes/veillee.css')))
        ->toBeTrue();

    // Le rendu complet, parce qu'un theme declare mais mal nomme passe
    // silencieusement sur celui d'usine : on verifie la couleur du
    // parchemin dans le HTML livre, et le pied en francais.
    $rendu = (new PartieEnCorbeille(
        titre: 'La Compagnie du Val',
        prenom: 'Aldric',
        suppressionLe: '14 décembre 2026',
        lienExport: 'https://exemple.fr/export',
        lienPartie: 'https://exemple.fr/partie',
    ))->render();

    expect($rendu)
        ->toContain('#fbf6ea')
        ->toContain('jeu de rôle narratif au tour de table')
        ->toContain('Mentions légales')
        ->not->toContain('All rights reserved');
});

/**
 * Les deux courriels que Laravel ecrit a notre place partaient en
 * anglais sur une application entierement francaise.
 */
it('reecrit les courriels de compte de Laravel', function (): void {
    $joueur = User::factory()->create();

    expect((new ResetPassword('jeton-factice'))->toMail($joueur)->markdown)
        ->toBe('mail.mot-de-passe-oublie');

    expect((new VerifyEmail)->toMail($joueur)->markdown)
        ->toBe('mail.verifier-adresse');
});

/**
 * Un `Mail::raw()` echappe a tout : pas de gabarit, pas de theme, pas de
 * pied. C'est par la que l'essai de courrier etait parti en texte brut.
 */
it('n envoie aucun courriel en texte brut', function (): void {
    $sources = [];

    $parcours = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(app_path()),
    );

    foreach ($parcours as $fichier) {
        if ($fichier->isFile() && $fichier->getExtension() === 'php') {
            $sources[$fichier->getPathname()] = (string) file_get_contents(
                $fichier->getPathname(),
            );
        }
    }

    $fautifs = array_keys(array_filter(
        $sources,
        fn (string $source) => str_contains($source, 'Mail::raw('),
    ));

    expect($fautifs)->toBeEmpty();
});

/**
 * L'hote invite, puis guette : c'est lui qui lance la partie quand les
 * fiches sont pretes, et rien ne lui disait que l'invite etait arrive.
 * Sur une table asynchrone, l'invitation s'accepte trois jours plus tard.
 */
it('previent l hote quand quelqu un rejoint sa table', function (): void {
    Mail::fake();

    $hote = User::factory()->create(['name' => 'Cédric']);
    $arrivant = User::factory()->create(['name' => 'Brenna']);

    $partie = Campaign::factory()->create(['owner_id' => $hote->id]);
    $partie->members()->attach($hote->id, ['role' => CampaignRole::Hote->value]);

    $invitations = app(InvitationService::class);
    $invitation = $invitations->pourUnePartie($partie, $hote);

    $invitations->accepter($invitation->fresh(), $arrivant);

    Mail::assertQueued(JoueurARejoint::class, function ($courriel) use ($hote) {
        expect($courriel->arrivant)->toBe('Brenna');

        return $courriel->hasTo($hote->email);
    });

    // Recliquer sur le lien ne previent pas une seconde fois : l'hote
    // recevrait un courriel a chaque visite de la salle.
    Mail::fake();
    $invitations->accepter($invitation->fresh(), $arrivant);
    Mail::assertNothingQueued();
});

/**
 * Le seul courriel qui s'adresse a quelqu'un qui n'a peut-etre rien
 * demande : c'est a cela qu'on reconnait un compte vole. Il part de
 * l'evenement du MODELE, donc quel que soit le chemin.
 */
it('previent le joueur quand son mot de passe change', function (): void {
    Mail::fake();

    $joueur = User::factory()->create(['name' => 'Aldric le Pisteur']);

    $joueur->forceFill(['password' => Hash::make('un-mot-de-passe-neuf')])->save();

    Mail::assertQueued(MotDePasseModifie::class, function ($courriel) use ($joueur) {
        expect($courriel->prenom)->toBe('Aldric le Pisteur');

        return $courriel->hasTo($joueur->email);
    });

    // Changer autre chose ne declenche rien : un courriel de securite qui
    // part pour un changement de nom perd tout son sens.
    Mail::fake();
    $joueur->forceFill(['name' => 'Aldric'])->save();
    Mail::assertNothingQueued();
});
