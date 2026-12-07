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
 * « L'histoire est close. »
 *
 * L'epilogue arrive apres un dernier appel, parfois une minute apres que
 * l'hote a ferme la table : les autres joueurs ne le lisent jamais si
 * rien ne les rappelle. Le courriel porte les deux choses qui ne valent
 * que maintenant : le livre a relier, et l'entree de Chronique qui
 * attend leur accord.
 */
class HistoireClose extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $titre,
        public readonly string $prenom,
        public readonly string $lienPartie,
        public readonly string $lienLivre,
        public readonly bool $chroniqueAConfirmer,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "« {$this->titre} » : l'histoire est close",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.histoire-close',
        );
    }
}
