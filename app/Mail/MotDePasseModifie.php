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
 * « Votre mot de passe a change. »
 *
 * Le seul courriel du jeu qui s'adresse a quelqu'un qui n'a peut-etre
 * rien demande : c'est tout son interet. Un compte vole se reconnait a
 * ce message, et a lui seul. Il part du modele, donc quel que soit le
 * chemin : reglages du compte, lien de reinitialisation, administration.
 */
class MotDePasseModifie extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $prenom,
        public readonly string $lienOubli,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: config('app.name').' : votre mot de passe a été modifié',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.mot-de-passe-modifie',
        );
    }
}
