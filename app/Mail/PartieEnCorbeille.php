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
 * « Votre partie sera supprimee dans sept jours : telechargez vos donnees. »
 *
 * Envoye a chaque joueur quand l'hote met la partie a la corbeille. Des
 * SCALAIRES, pas le modele : le courriel part en file, et la partie peut
 * avoir ete purgee, ou restauree puis remise, avant que le worker ne le
 * traite. Un courriel d'adieu qui echoue en ModelNotFound n'avertirait
 * personne.
 */
class PartieEnCorbeille extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $titre,
        public readonly string $prenom,
        public readonly string $suppressionLe,
        public readonly string $lienExport,
        public readonly string $lienPartie,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "« {$this->titre} » sera supprimée le {$this->suppressionLe}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.partie-en-corbeille',
        );
    }
}
