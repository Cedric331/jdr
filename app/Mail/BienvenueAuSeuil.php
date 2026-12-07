<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Le mot de bienvenue, pour un compte ne par la porte PUBLIQUE.
 *
 * L'invite, lui, vient de recevoir son invitation : deux courriels en
 * trente secondes seraient du bruit. Celui qui arrive de lui-meme, en
 * revanche, n'a recu rien du tout, et c'est aussi la premiere preuve que
 * son adresse fonctionne, le jour ou la verification se branchera.
 */
class BienvenueAuSeuil extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $prenom,
        public readonly string $lien,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Bienvenue à la table de '.config('app.name'),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.bienvenue',
        );
    }
}
