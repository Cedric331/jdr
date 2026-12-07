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
 * « Untel vous invite a sa table. »
 *
 * L'hote fabriquait un lien et se debrouillait pour le transmettre.
 * C'est tenable entre amis qui s'ecrivent deja ; ca ne l'est plus des
 * qu'on invite quelqu'un qu'on connait moins, et le lien colle dans une
 * conversation n'explique ni ce qu'est le jeu, ni qui invite.
 *
 * Des SCALAIRES, pas le modele : le courriel part en file, et la partie
 * peut avoir ete supprimee, ou l'invitation revoquee, avant que le
 * worker ne le traite.
 */
class InvitationALaTable extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $titre,
        public readonly string $hote,
        public readonly string $jeu,
        public readonly string $lien,
        public readonly string $expireLe,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "{$this->hote} vous invite à sa table : « {$this->titre} »",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.invitation-a-la-table',
        );
    }
}
