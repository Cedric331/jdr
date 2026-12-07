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
 * « La table vous est confiee. »
 *
 * Elle change de mains de deux facons : l'hote la confie, ou son compte
 * disparait et elle passe a quelqu'un. Dans le second cas surtout,
 * l'heritier ne l'a pas demande : il se reveille responsable d'une
 * table, du budget qu'elle depense et de sa fin. On le lui dit.
 */
class TableConfiee extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $titre,
        public readonly string $prenom,
        public readonly ?string $ancienHote,
        public readonly string $lienPartie,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Vous êtes l'hôte de « {$this->titre} »",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.table-confiee',
        );
    }
}
