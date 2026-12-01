<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\MessageChannel;
use App\Models\Campaign;
use App\Models\Message;
use App\Services\Ai\Contracts\SpeechProvider;
use Illuminate\Http\Request;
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
    /** De quoi juger une voix : de la narration, pas un « bonjour ». */
    private const ESSAI = 'La pluie bat les volets de l’auberge. '
        .'Un homme encapuchonné vous observe depuis le fond de la salle, '
        .'sans toucher à sa chope.';

    public function __construct(
        private readonly SpeechProvider $voix,
    ) {}

    public function message(Request $requete, Campaign $partie, Message $message): Response
    {
        $this->authorize('view', $message);

        abort_unless($message->campaign_id === $partie->id, 404);

        // Une reponse privee se lit, elle ne s'ecoute pas.
        //
        // La policy ci-dessus protege deja l'audio des AUTRES joueurs. Ce
        // refus-ci vise le destinataire lui-meme : une voix de synthese
        // PARLE, et elle ne choisit pas qui l'entend. Deux joueurs dans la
        // meme piece, ou un salon vocal avec l'audio partage, et le secret
        // que la base, le canal Reverb et le prompt protegent se perd par le
        // haut-parleur. Le fil n'offre plus le bouton ; on le refuse aussi
        // ici, parce que le secret est une regle du serveur et pas une
        // absence de bouton.
        abort_if($message->channel === MessageChannel::PriveMj, 404);

        return $this->servir(trim($message->content), $requete);
    }

    /**
     * Un extrait pour entendre une voix avant de la choisir.
     *
     * Sans lui, le joueur devrait attendre la prochaine narration pour
     * savoir si son choix lui convient, et recommencer a chaque essai.
     */
    public function essai(Request $requete, Campaign $partie): Response
    {
        $this->authorize('view', $partie);

        return $this->servir(self::ESSAI, $requete);
    }

    private function servir(string $texte, Request $requete): Response
    {
        abort_unless($this->voix->estActif(), 503, 'La voix du serveur est éteinte.');
        abort_if($texte === '', 404);

        $choisie = $this->voixDemandee($requete);

        // Le chemin porte la voix : deux timbres du meme texte sont deux
        // fichiers, et une preference perimee ne sert jamais le mauvais son.
        $chemin = 'voix/'.($choisie ?? 'defaut').'/'.hash('sha256', $texte).'.wav';
        $disque = Storage::disk((string) config('jdr.voix.disque', 'local'));

        if (! $disque->exists($chemin)) {
            $audio = $this->voix->synthetiser($texte, $choisie);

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

    /**
     * La voix demandee, si elle existe vraiment.
     *
     * La verifier n'est pas du zele : le nom entre dans un chemin de
     * fichier, et une valeur libre laisserait un membre de la table
     * remplir le disque d'un repertoire par caprice.
     */
    private function voixDemandee(Request $requete): ?string
    {
        $demandee = trim((string) $requete->query('voix', ''));

        if ($demandee === '') {
            return null;
        }

        $connues = array_column($this->voix->voixDisponibles(), 'id');

        return in_array($demandee, $connues, true) ? $demandee : null;
    }
}
