<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Le courriel d'essai de `jdr:courrier-essai`.
 *
 * Il passe par le MEME gabarit que les autres : l'essai doit dire si le
 * transport fonctionne, mais aussi montrer ce que les joueurs recevront.
 * Un essai en texte brut aurait valide la route sans jamais reveler
 * qu'une feuille de style ne suivait pas en production.
 *
 * Il ne part PAS en file : la commande doit rendre l'erreur a celui qui
 * la lance, pas la cacher dans un worker.
 */
class CourrierDEssai extends Mailable
{
    public function __construct(public readonly string $transport) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: config('app.name').' : essai de courrier',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.courrier-essai',
        );
    }
}
