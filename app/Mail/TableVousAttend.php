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
 * « La table vous attend. »
 *
 * La relance douce qui fait vivre une campagne ENTRE les seances : le
 * tour reste ouvert tant que chacun n'a pas joue, et celui qui retient
 * la table ne le sait souvent pas. Une seule relance par tour, c'est la
 * commande planifiee qui garantit la cadence.
 *
 * Des scalaires, pas le modele : le courriel part en file, et le tour
 * peut etre resolu, voire la partie supprimee, avant le worker.
 */
class TableVousAttend extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $titre,
        public readonly string $prenom,
        public readonly string $depuis,
        public readonly string $lienPartie,
        public readonly int $dejaPrets,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "La table de « {$this->titre} » vous attend",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.table-vous-attend',
        );
    }
}
