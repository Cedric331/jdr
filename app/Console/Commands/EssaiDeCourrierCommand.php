<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envoie un courriel d'essai, pour verifier le transport SANS attendre
 * qu'un joueur perde son mot de passe.
 *
 * Constate le 6 decembre 2026 : la production tournait en MAIL_MAILER=log,
 * « mot de passe oublie » annoncait un lien envoye et l'ecrivait dans un
 * fichier. Le transport se verifie donc d'un geste, et la commande DIT
 * quand le reglage courant n'envoie rien a personne.
 */
class EssaiDeCourrierCommand extends Command
{
    protected $signature = 'jdr:courrier-essai {adresse : La boite qui doit recevoir l\'essai}';

    protected $description = 'Envoie un courriel d\'essai pour verifier le transport';

    public function handle(): int
    {
        $adresse = (string) $this->argument('adresse');
        $transport = (string) config('mail.default');

        if (in_array($transport, ['log', 'array'], true)) {
            $this->warn("MAIL_MAILER={$transport} : rien ne partira vers une vraie boite.");
            $this->line('Renseignez un transport SMTP dans le .env (voir docs/deploiement.md), '
                .'puis relancez la commande.');

            return self::FAILURE;
        }

        try {
            Mail::raw(
                "Ceci est l'essai de courrier de La table.\n\n"
                ."S'il vous est parvenu, le transport de production fonctionne : "
                .'la recuperation de mot de passe et les courriels a venir partiront.',
                function ($message) use ($adresse): void {
                    $message->to($adresse)->subject('La table : essai de courrier');
                },
            );
        } catch (Throwable $e) {
            $this->error('L\'envoi a echoue : '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Essai envoye a {$adresse} via « {$transport} ». Verifiez la boite "
            .'(et le dossier indesirable).');

        return self::SUCCESS;
    }
}
