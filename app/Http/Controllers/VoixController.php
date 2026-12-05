<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\MessageChannel;
use App\Models\Campaign;
use App\Models\Message;
use App\Services\Ai\Contracts\SpeechProvider;
use App\Services\Ai\OpenAi\OpenAiSpeechProvider;
use App\Services\Voix\ComptabiliteVoix;
use App\Services\Voix\CreditVoixEpuise;
use App\Services\Voix\VoixDeLaPartie;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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
    /** Le temps qu'une synthese peut prendre avant qu'on juge le verrou mort. */
    private const VERROU_SECONDES = 120;

    /** Et le temps qu'un joueur accepte d'attendre celui qui fabrique. */
    private const ATTENTE_SECONDES = 90;

    /** De quoi juger une voix : de la narration, pas un « bonjour ». */
    private const ESSAI = 'La pluie bat les volets de l’auberge. '
        .'Un homme encapuchonné vous observe depuis le fond de la salle, '
        .'sans toucher à sa chope.';

    public function __construct(
        private readonly VoixDeLaPartie $voixParPartie,
        private readonly ComptabiliteVoix $comptabilite,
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

        return $this->servir($partie, trim($message->content), $requete);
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

        return $this->servir($partie, self::ESSAI, $requete);
    }

    private function servir(Campaign $partie, string $texte, Request $requete): Response
    {
        // La voix de CETTE partie : l'hote peut avoir coupe la voix payante
        // dans ses reglages, et la marche gratuite reprend alors la main.
        $voix = $this->voixParPartie->pour($partie);

        abort_unless($voix->estActif(), 503, 'La voix du serveur est éteinte.');
        abort_if($texte === '', 404);

        $choisie = $this->voixDemandee($requete, $voix, $partie);

        // Le chemin porte la voix ET le format : deux timbres du meme
        // texte sont deux fichiers, une preference perimee ne sert jamais
        // le mauvais son, et changer de moteur ne fait pas servir un MP3
        // sous une extension `.wav`.
        $format = $voix->format();

        // Et l'empreinte de la DIRECTION, parce que le texte n'est pas seul
        // a decider du son : corriger l'accent sans toucher a la cle aurait
        // servi les anciens fichiers jusqu'a leur purge, et la correction ne
        // se serait entendue que sur les narrations neuves.
        //
        // « Pas de preference » se RESOUT en voix reelle avant d'entrer
        // dans le chemin : ranger sous `defaut` ce qui est cedar faisait
        // synthetiser deux fois le meme son, une pour qui n'a rien choisi,
        // une pour qui a choisi cedar explicitement. Meme texte, meme
        // timbre, deux factures.
        $chemin = sprintf(
            'voix/%s/%s/%s.%s',
            $choisie ?? $voix->timbreParDefaut() ?? 'defaut',
            $voix->empreinteDeDirection(),
            hash('sha256', $texte),
            $format,
        );

        $disque = Storage::disk((string) config('jdr.voix.disque', 'local'));

        if (! $disque->exists($chemin)) {
            $this->fabriquerUneSeuleFois(
                $partie, $voix, $disque, $chemin, $texte, $choisie,
            );
        }

        // `file()` et non `response($contenu)` : le fichier n'est plus
        // charge entier en memoire, et surtout la reponse accepte les
        // requetes de PLAGE. Sans elles, un element `audio` doit attendre
        // le telechargement complet avant de jouer la premiere seconde, et
        // ne sait pas se deplacer dans la piste.
        $reponse = response()->file($disque->path($chemin), [
            'Content-Type' => $format === 'mp3' ? 'audio/mpeg' : 'audio/wav',
        ]);

        // PRIVE, et pose explicitement : une reponse de fichier se declare
        // publique par defaut, et l'audio d'une partie n'a rien a faire
        // dans le cache d'un intermediaire partage.
        //
        // Le contenu est nomme d'apres son empreinte : il ne changera
        // jamais, et le navigateur peut le garder sans limite plutot que
        // de retelecharger a chaque reecoute.
        $reponse->setPrivate();
        $reponse->setMaxAge(31_536_000);
        $reponse->headers->addCacheControlDirective('immutable');

        return $reponse;
    }

    /**
     * Fabrique le son, et une seule fois pour toute la table.
     *
     * UN VERROU, parce que la narration arrive a tout le monde en meme
     * temps : quatre joueurs qui cliquent dans la meme seconde voyaient
     * tous les quatre un fichier absent, et le meme texte partait quatre
     * fois a la synthese. Quatre fois le prix, pour un fichier qui aurait
     * servi aux quatre.
     *
     * Celui qui tient le verrou fabrique ; les autres attendent, puis
     * RELISENT le disque, parce qu'entre-temps il y est. L'attente est
     * bornee : mieux vaut une synthese de trop qu'un joueur bloque sur un
     * bouton muet.
     *
     * @param  Filesystem  $disque
     */
    private function fabriquerUneSeuleFois(
        Campaign $partie,
        SpeechProvider $voix,
        $disque,
        string $chemin,
        string $texte,
        ?string $choisie,
    ): void {
        $verrou = Cache::lock('voix.'.$chemin, self::VERROU_SECONDES);

        try {
            $verrou->block(self::ATTENTE_SECONDES);
        } catch (LockTimeoutException) {
            // Personne n'a rendu la main a temps : on fabrique quand meme,
            // plutot que de refuser le son.
        }

        try {
            if (! $disque->exists($chemin)) {
                $this->fabriquer($partie, $voix, $disque, $chemin, $texte, $choisie);
            }
        } finally {
            $verrou->release();
        }
    }

    /**
     * Fabrique le son et le pose sur le disque.
     *
     * @param  Filesystem  $disque
     */
    private function fabriquer(
        Campaign $partie,
        SpeechProvider $voix,
        $disque,
        string $chemin,
        string $texte,
        ?string $choisie,
    ): void {
        try {
            $audio = $voix->synthetiser($texte, $choisie);
        } catch (CreditVoixEpuise) {
            // 402 et pas 503 : ce n'est pas une panne, c'est le credit.
            // Le navigateur du joueur l'affiche en toutes lettres au lieu
            // de basculer en silence sur sa propre voix.
            abort(402, 'Plus de crédit pour la voix.');
        }

        if ($audio === null) {
            abort(503, 'La synthèse a échoué.');
        }

        $disque->put($chemin, $audio);

        // La synthese vient d'etre PAYEE : c'est le seul endroit qui le
        // sait, les relectures du cache disque ne passant jamais ici. Seul
        // le moteur OpenAI facture ; Piper et le navigateur sont gratuits.
        if ($voix instanceof OpenAiSpeechProvider) {
            $this->comptabilite->enregistrer($partie, $texte);
        }
    }

    /**
     * La voix demandee, si elle existe vraiment.
     *
     * La verifier n'est pas du zele : le nom entre dans un chemin de
     * fichier, et une valeur libre laisserait un membre de la table
     * remplir le disque d'un repertoire par caprice.
     *
     * Et l'hote peut en IMPOSER une a toute la table. Ce n'est pas une
     * question de gout mais de facture : le son est garde sous l'empreinte
     * du texte ET du timbre, donc deux joueurs sur deux voix paient deux
     * syntheses du meme texte. Impose, le fichier est le meme pour tous et
     * la narration ne se paie qu'une fois, quel que soit le nombre de
     * joueurs qui l'ecoutent.
     */
    private function voixDemandee(
        Request $requete,
        SpeechProvider $voix,
        Campaign $partie,
    ): ?string {
        $imposee = trim((string) ($partie->reglage('voix_imposee') ?? ''));
        $voulue = $imposee !== ''
            ? $imposee
            : trim((string) $requete->query('voix', ''));

        // Le catalogue n'est demande QUE s'il y a un nom a verifier : chez
        // le moteur local, l'obtenir coute un aller-retour, et le cas
        // courant est de n'avoir rien choisi du tout.
        if ($voulue === '') {
            return null;
        }

        $connues = array_column($voix->voixDisponibles(), 'id');

        return in_array($voulue, $connues, true) ? $voulue : null;
    }
}
