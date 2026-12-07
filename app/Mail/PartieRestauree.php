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
 * « Finalement, la partie reste. »
 *
 * La corbeille previent chaque joueur qu'une table va disparaitre dans
 * sept jours, avec le lien pour emporter ses donnees. Si l'hote se
 * ravise, personne ne le sait : ils restent sur l'annonce d'une fin qui
 * n'arrivera pas, et certains auront exporte pour rien. Une boucle qui
 * s'ouvre doit se refermer.
 */
class PartieRestauree extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $titre,
        public readonly string $prenom,
        public readonly string $lienPartie,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "« {$this->titre} » ne sera pas supprimée",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.partie-restauree',
        );
    }
}
