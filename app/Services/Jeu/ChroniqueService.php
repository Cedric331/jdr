<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Models\Campaign;
use App\Models\ChronicleEntry;
use App\Models\User;
use App\Services\Ai\TokenEstimator;

/**
 * La Chronique du monde (regles, section 12).
 *
 * La seule chose qui franchit la frontiere d'une partie : ce que les anciens
 * personnages ont fait reste vrai pour les suivants.
 *
 * Deux disciplines la gouvernent, et aucune n'est negociable.
 *
 * Rien n'y entre sans l'accord du joueur. C'est son personnage, et ce qui
 * s'y inscrit sera relu par des tables qu'il ne connait pas.
 *
 * Elle n'est lue qu'a la CREATION d'une partie, jamais pendant. Son texte
 * est recopie dans le `world_prompt`, donc dans le bloc systeme, donc dans
 * le prefixe mis en cache : il est paye une fois a l'ecriture du cache et
 * zero token par tour. L'injecter a chaque tour en ferait un poste de cout
 * qui grandirait a chaque partie terminee.
 */
class ChroniqueService
{
    /**
     * Budget de la Chronique dans le prompt d'une nouvelle partie.
     *
     * Volontairement etroit : c'est de l'histoire ancienne, pas la partie en
     * cours. Au-dela, on garde les entrees les plus recentes et on s'arrete.
     */
    public const MAX_TOKENS = 200;

    public function __construct(
        private readonly TokenEstimator $estimateur,
    ) {}

    /**
     * Le bloc a coller dans le `world_prompt` d'une partie qui commence.
     *
     * CLOISONNE PAR JEU. Ce bloc dit au MJ que ces faits sont ETABLIS :
     * recopier la chute d'un Dunadan dans une campagne de Faerun ne serait
     * pas un detail d'ambiance, ce serait lui donner pour acquis un passe
     * qui n'existe pas dans ce monde.
     *
     * Vide s'il n'y a rien de publie : une premiere partie ne doit pas
     * trainer un titre de section sans contenu.
     */
    public function extraitPourNouvellePartie(string $systeme): string
    {
        $lignes = [];
        $tokens = 0;

        $entrees = ChronicleEntry::query()
            ->where('systeme', $systeme)
            ->publiee()
            // Les plus recentes d'abord : si le budget est atteint, ce sont
            // les plus anciennes qu'on laisse tomber, pas l'inverse.
            ->latest('id')
            ->get();

        foreach ($entrees as $entree) {
            $ligne = '- '.$entree->ligneCondensee();
            $cout = $this->estimateur->estimer($ligne);

            if ($tokens + $cout > self::MAX_TOKENS) {
                break;
            }

            $lignes[] = $ligne;
            $tokens += $cout;
        }

        if ($lignes === []) {
            return '';
        }

        return "## Ce que le monde garde des aventuriers passes\n\n"
            ."Ces faits sont ETABLIS : ils ont eu lieu dans d'autres parties et "
            ."restent vrais ici. Tu peux t'en servir, tu ne les contredis pas.\n\n"
            .implode("\n", $lignes);
    }

    /**
     * L'entree qu'un joueur doit confirmer, s'il en a une.
     *
     * Toujours cherchee sur l'identifiant de celui qui demande : il n'existe
     * aucun chemin vers l'entree d'un autre, pas meme pour l'hote.
     */
    public function entreeDe(Campaign $campagne, User $joueur): ?ChronicleEntry
    {
        return ChronicleEntry::query()
            ->where('campaign_id', $campagne->id)
            ->whereHas('character', fn ($q) => $q->where('user_id', $joueur->id))
            ->latest('id')
            ->first();
    }

    /**
     * Le joueur accepte que son personnage entre dans l'histoire du monde.
     */
    public function confirmer(ChronicleEntry $entree): void
    {
        $entree->forceFill(['published' => true])->save();
    }

    /**
     * Le joueur prefere que son personnage n'y entre pas.
     *
     * L'entree est SUPPRIMEE, pas simplement depubliee : laisser en base un
     * texte refuse ferait peser la decision sur le prochain qui ouvrirait
     * l'administration, et la reponse du joueur etait non.
     */
    public function refuser(ChronicleEntry $entree): void
    {
        $entree->delete();
    }
}
