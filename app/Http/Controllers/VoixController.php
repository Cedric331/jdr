<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\Message;
use App\Services\Ai\Contracts\SpeechProvider;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * L'audio d'un message, synthetise localement.
 *
 * Deux choses comptent ici.
 *
 * Le SECRET d'abord : l'audio d'un message prive ne doit pas etre
 * telechargeable par les autres joueurs. Une route qui servirait un son
 * sans verifier qui le demande annulerait tout ce que la policy protege du
 * cote du texte. L'autorisation est donc exactement la meme.
 *
 * Le COUT ensuite, en temps de calcul : une narration lue par quatre
 * joueurs ne doit etre synthetisee qu'une fois. Le fichier est nomme
 * d'apres l'empreinte du texte, donc deux messages identiques partagent le
 * meme son, et un message modifie en produit un nouveau.
 */
class VoixController extends Controller
{
    public function __construct(
        private readonly SpeechProvider $voix,
    ) {}

    public function __invoke(Campaign $partie, Message $message): Response
    {
        $this->authorize('view', $message);

        abort_unless($message->campaign_id === $partie->id, 404);
        abort_unless($this->voix->estActif(), 503, 'La voix du serveur est éteinte.');

        $texte = trim($message->content);

        abort_if($texte === '', 404);

        $chemin = 'voix/'.hash('sha256', $texte).'.wav';
        $disque = Storage::disk((string) config('jdr.voix.disque', 'local'));

        if (! $disque->exists($chemin)) {
            $audio = $this->voix->synthetiser($texte);

            if ($audio === null) {
                abort(503, 'La synthèse a échoué.');
            }

            $disque->put($chemin, $audio);
        }

        return response($disque->get($chemin), 200, [
            'Content-Type' => 'audio/wav',
            // Le contenu est nomme d'apres son empreinte : il ne changera
            // jamais. Le navigateur peut le garder sans limite, ce qui evite
            // de retelecharger plusieurs megaoctets a chaque reecoute.
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }
}
