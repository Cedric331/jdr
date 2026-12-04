<?php

declare(strict_types=1);

namespace App\Services\Gm;

use Illuminate\Support\Facades\Log;

/**
 * Le dernier verrou sur le secret d'un message prive.
 *
 * Trois verrous de CODE protegent deja une reponse privee : le filtre en
 * base, le canal Reverb, et le tri cote navigateur. Le quatrieme etait une
 * CONSIGNE au MJ, « ne recopie pas dans la narration ce que tu dis en
 * prive », et c'est le seul qui ait deja cede en vraie partie.
 *
 * Une narration publique part a toute la table en direct et ne se rattrape
 * pas. Mieux vaut donc une phrase coupee qu'un secret livre.
 *
 * CE QUE CE GARDE ATTRAPE, et c'est a dire clairement : la RECOPIE. Une
 * phrase identique au mot pres, celle d'un copier-coller, celle que le MJ
 * ecrit deux fois « pour que ce soit clair ». C'est le cas constate.
 *
 * CE QU'IL N'ATTRAPE PAS : la paraphrase, l'allusion, le detail qui
 * trahit sans citer. Aucune comparaison de texte ne sait les voir, et un
 * garde qui pretendrait le faire couperait des narrations innocentes. Pour
 * cela, la consigne du prompt reste le seul recours, et elle demeure.
 *
 * Le seuil est volontairement HAUT : quarante signes identiques d'affilee
 * ne sont pas une coincidence de style, c'est une reprise. En dessous, on
 * couperait des tournures ordinaires qu'un MJ emploie partout.
 */
class GardeDuSecret
{
    /**
     * La longueur a partir de laquelle une reprise n'est plus un hasard.
     *
     * Mesure a l'oeil sur des narrations reelles : les phrases de liaison
     * (« Il se detourne sans repondre. ») font une trentaine de signes, et
     * se repetent legitimement. Au-dela de quarante, c'est le meme propos.
     */
    private const SIGNES_SUSPECTS = 40;

    /**
     * Retire de la narration publique ce qui redit un message prive.
     *
     * @param  list<string>  $prives  Le texte des reponses privees du tour
     * @return array{0: string, 1: list<string>} La narration, et ce qui en a ete retire
     */
    public function filtrer(string $narration, array $prives): array
    {
        $prives = array_values(array_filter(array_map('trim', $prives)));

        if ($narration === '' || $prives === []) {
            return [$narration, []];
        }

        $secrets = array_map(fn (string $p): string => $this->aplat($p), $prives);

        $gardees = [];
        $coupees = [];

        foreach ($this->phrases($narration) as $phrase) {
            if ($this->redit($phrase, $secrets)) {
                $coupees[] = trim($phrase);

                continue;
            }

            $gardees[] = $phrase;
        }

        if ($coupees === []) {
            return [$narration, []];
        }

        // Le MJ l'a fait, et il faut pouvoir le constater : c'est ce qui
        // dira s'il faut durcir la consigne, ou si le garde suffit.
        Log::warning('Narration publique expurgee : elle redisait une reponse privee', [
            'phrases' => count($coupees),
            'extrait' => mb_substr($coupees[0], 0, 120),
        ]);

        // Recoller SANS rien ajouter : chaque phrase porte deja son
        // separateur et ses sauts de ligne, et l'invariant est le meme que
        // pour l'affichage : concatener les parties redonne le texte exact,
        // moins ce qu'on a decide de retirer. Un implode(' ') y glissait
        // une espace de plus et mangeait les paragraphes.
        return [trim(implode('', $gardees)), $coupees];
    }

    /**
     * Cette phrase reprend-elle un passage d'un secret ?
     *
     * @param  list<string>  $secrets
     */
    private function redit(string $phrase, array $secrets): bool
    {
        $nue = $this->aplat($phrase);

        if (mb_strlen($nue) < self::SIGNES_SUSPECTS) {
            return false;
        }

        foreach ($secrets as $secret) {
            if (str_contains($secret, $nue)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Les phrases de la narration, separateurs compris.
     *
     * Concatener les morceaux doit redonner le texte exact : on ne retire
     * que ce qu'on a decide de retirer, jamais une espace au passage.
     *
     * Pas de regard arriere : une expression invalide ici ferait taire une
     * narration entiere, et le projet s'en garde deja ailleurs pour la
     * meme raison.
     *
     * @return list<string>
     */
    private function phrases(string $texte): array
    {
        $parts = preg_split(
            '/([.!?…]+[»"\)]*\s+)/u',
            $texte,
            -1,
            PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY,
        ) ?: [$texte];

        $phrases = [];
        $courante = '';

        foreach ($parts as $part) {
            $courante .= $part;

            // Le separateur ferme la phrase : on avance d'un cran.
            if (preg_match('/[.!?…]+[»"\)]*\s+$/u', $part) === 1) {
                $phrases[] = $courante;
                $courante = '';
            }
        }

        if (trim($courante) !== '') {
            $phrases[] = $courante;
        }

        return $phrases;
    }

    /**
     * Le texte reduit a ce qui compte pour la comparaison.
     *
     * `Normalizer` et non `iconv` : la translitteration ASCII remplace un
     * accent par une APOSTROPHE (« levée » devient « lev'ee »), que la
     * reduction suivante transforme en espace. Le mot se coupait en deux,
     * et la comparaison echouait sur le seul changement qu'on voulait
     * justement ignorer.
     */
    private function aplat(string $texte): string
    {
        return trim((string) preg_replace(
            '/[^a-z0-9]+/',
            ' ',
            self::sansAccents(mb_strtolower($texte)),
        ));
    }

    /**
     * Les accents retires sans toucher aux lettres.
     *
     * Decomposition canonique, puis suppression des signes combinants :
     * « é » devient « e » et rien d'autre ne bouge.
     */
    public static function sansAccents(string $texte): string
    {
        $decompose = \Normalizer::normalize($texte, \Normalizer::FORM_D);

        if ($decompose === false) {
            return $texte;
        }

        return (string) preg_replace('/\p{Mn}/u', '', $decompose);
    }
}
