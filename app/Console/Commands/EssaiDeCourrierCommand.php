<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Mail\CourrierDEssai;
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
            $this->warn("MAIL_MAILER={$transport} : rien ne partira vers une vraie boîte.");
            $this->line('Renseignez un transport SMTP dans le .env (voir docs/deploiement.md), '
                .'puis relancez la commande.');

            return self::FAILURE;
        }

        try {
            // Le MEME gabarit que les courriels du jeu : l'essai verifie
            // le transport, et montre du meme coup ce que les joueurs
            // recevront.
            Mail::to($adresse)->send(new CourrierDEssai($transport));
        } catch (Throwable $e) {
            $this->error('L\'envoi a échoué : '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Essai envoyé à {$adresse} via « {$transport} ». Vérifiez la boîte "
            .'(et le dossier indésirable).');

        return self::SUCCESS;
    }
}
