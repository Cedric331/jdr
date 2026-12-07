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
 * « La partie commence. »
 *
 * Le moment le plus attendu d'une table asynchrone, et le seul que
 * personne ne pouvait prevoir : chacun cree sa fiche, puis attend que
 * l'hote lance, sans savoir quand. La scene d'ouverture s'ecrit en une
 * minute d'appel, souvent apres que tout le monde a ferme l'onglet.
 *
 * Des SCALAIRES, pas le modele : le courriel part en file.
 */
class PartieCommence extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $titre,
        public readonly string $prenom,
        public readonly string $scene,
        public readonly string $lienPartie,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "« {$this->titre} » : le récit commence",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.partie-commence',
        );
    }
}
