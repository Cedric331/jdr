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
 * « Quelqu'un a rejoint votre table. » Pour l'HOTE, et lui seul.
 *
 * Il invite, puis guette : c'est lui qui lance la partie quand les
 * fiches sont pretes, et rien ne lui disait que l'invite etait arrive.
 * Sur une table asynchrone, l'invitation peut etre acceptee trois jours
 * plus tard.
 */
class JoueurARejoint extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $titre,
        public readonly string $prenom,
        public readonly string $arrivant,
        public readonly string $lienPartie,
        public readonly bool $partieLancee,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "{$this->arrivant} rejoint « {$this->titre} »",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.joueur-a-rejoint',
        );
    }
}
