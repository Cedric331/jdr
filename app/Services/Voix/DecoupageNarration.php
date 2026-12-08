<?php

declare(strict_types=1);

namespace App\Services\Voix;

/**
 * Separe le recit des repliques dans une narration du MJ.
 *
 * Un seul endroit decide de ce qui est une replique, et deux usages s'en
 * servent : la VOIX, qui doit jouer le dialogue autrement que le decor, et
 * l'AFFICHAGE, qui le met en italique. Les deux repondent a la meme question
 * et ne doivent jamais y repondre differemment, sinon on entendrait une
 * replique la ou on n'en voit pas.
 *
 * Le decoupage est fait par le SERVEUR, jamais demande au MJ. Lui faire
 * baliser ses repliques couterait des tokens de SORTIE a chaque tour, et la
 * sortie represente deja 60 a 80 % du cout d'un tour. Des guillemets
 * suffisent, et le prompt lui demande d'en mettre.
 */
class DecoupageNarration
{
    /**
     * Les marques de dialogue, dans l'ordre ou on les rencontre en francais.
     *
     * Les guillemets francais peuvent courir sur plusieurs lignes, c'est la
     * typographie normale d'une replique longue. Les autres marques sont
     * bornees a leur ligne : une paire de guillemets droits sert souvent a
     * souligner un mot, et sans cette borne un simple accent d'insistance
     * avalerait deux paragraphes de recit.
     */
    private const MARQUES = '/«\s*(?<francais>.+?)\s*»'
        .'|“\s*(?<courbes>[^\n]+?)\s*”'
        .'|"\s*(?<droits>[^\n]+?)\s*"'
        .'|^[—–]\s*(?<tiret>[^\n]+)/mus';

    /** @var list<string> */
    private const GROUPES = ['francais', 'courbes', 'droits', 'tiret'];

    /**
     * Le texte en segments a DIRE, chacun d'un seul ton.
     *
     * Les marques de dialogue disparaissent : elles ont fait leur travail en
     * designant la replique, et c'est la direction de jeu qui dit desormais
     * qu'on parle.
     *
     * @return list<array{texte: string, dialogue: bool}>
     */
    public function decouper(string $texte): array
    {
        $texte = trim($texte);

        if ($texte === '') {
            return [];
        }

        $segments = [];
        $curseur = 0;

        foreach ($this->repliques($texte) as $replique) {
            $this->ajouter(
                $segments,
                substr($texte, $curseur, $replique['debut'] - $curseur),
                false,
            );
            $this->ajouter($segments, $replique['nu'], true);

            $curseur = $replique['debut'] + strlen($replique['entier']);
        }

        $this->ajouter($segments, substr($texte, $curseur), false);

        return $segments;
    }

    /**
     * Le meme texte marque pour l'AFFICHAGE, sans perdre un caractere.
     *
     * Rien n'est retire ici, ni les guillemets, ni les espaces, ni les sauts
     * de ligne : concatener les parties redonne le texte exact. C'est la
     * garantie qui permet de mettre les repliques en italique sans jamais
     * reecrire ce que le MJ a ecrit.
     *
     * Chaque replique porte en plus `seule` : vraie quand elle occupe sa
     * ligne a elle, c'est-a-dire quand rien d'autre que du blanc ne la
     * precede ni ne la suit jusqu'aux sauts de ligne voisins. C'est elle, et
     * elle seule, que l'ecran detache en bloc avec sa ligne d'air. Une
     * replique ENCHASSEE dans une phrase (« ... », dit-il, ou Il se
     * pencha : « ... ») reste en ligne : la detacher laissait son incise
     * orpheline, commencant par une virgule (bug du 8 decembre 2026). Pas
     * de liste de verbes d'incise a entretenir : la mise en page du MJ dit
     * deja ce qu'il voulait.
     *
     * @return list<array{texte: string, dialogue: bool, seule?: bool}>
     */
    public function marquer(string $texte): array
    {
        if ($texte === '') {
            return [];
        }

        $parties = [];
        $curseur = 0;

        foreach ($this->repliques($texte) as $replique) {
            $recit = substr($texte, $curseur, $replique['debut'] - $curseur);

            if ($recit !== '') {
                $parties[] = ['texte' => $recit, 'dialogue' => false];
            }

            $parties[] = [
                'texte' => $replique['entier'],
                'dialogue' => true,
                'seule' => $this->seuleSurSaLigne(
                    $texte,
                    $replique['debut'],
                    strlen($replique['entier']),
                ),
            ];

            $curseur = $replique['debut'] + strlen($replique['entier']);
        }

        $reste = substr($texte, $curseur);

        if ($reste !== '') {
            $parties[] = ['texte' => $reste, 'dialogue' => false];
        }

        return $parties;
    }

    /**
     * Une replique est seule sur sa ligne quand ce qui la precede jusqu'au
     * saut de ligne precedent est vide, et de meme apres. Le calcul se fait
     * sur le TEXTE ENTIER, pas sur la partie precedente : deux repliques qui
     * se suivent sur une meme ligne ne sont seules ni l'une ni l'autre.
     */
    private function seuleSurSaLigne(string $texte, int $debut, int $longueur): bool
    {
        $avant = substr($texte, 0, $debut);
        $apres = substr($texte, $debut + $longueur);

        return preg_match('/(^|\n)[ \t]*$/D', $avant) === 1
            && preg_match('/^[ \t]*(\n|$)/D', $apres) === 1;
    }

    /**
     * Les repliques du texte, reperees une seule fois.
     *
     * `entier` porte la marque et son contenu, `nu` le seul contenu : c'est
     * toute la difference entre ce qu'on affiche et ce qu'on prononce.
     *
     * @return list<array{debut: int, entier: string, nu: string}>
     */
    private function repliques(string $texte): array
    {
        $trouvees = [];
        preg_match_all(self::MARQUES, $texte, $trouvees, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $repliques = [];

        foreach ($trouvees as $trouvee) {
            $nu = $this->contenu($trouvee);

            if ($nu === null) {
                continue;
            }

            [$entier, $debut] = $trouvee[0];

            $repliques[] = ['debut' => $debut, 'entier' => $entier, 'nu' => $nu];
        }

        return $repliques;
    }

    /**
     * Le contenu d'une trouvaille, quelle que soit la marque qui l'a ouverte.
     *
     * @param  array<array-key, array{0: string, 1: int}>  $trouvee
     */
    private function contenu(array $trouvee): ?string
    {
        foreach (self::GROUPES as $groupe) {
            // Un groupe qui n'a pas participe rend un decalage de -1, et les
            // groupes non atteints manquent tout simplement.
            if (isset($trouvee[$groupe]) && $trouvee[$groupe][1] !== -1) {
                return $trouvee[$groupe][0];
            }
        }

        return null;
    }

    /**
     * Un segment n'entre dans la liste a DIRE que s'il se prononce.
     *
     * La virgule restee entre deux repliques n'ajouterait qu'un silence et
     * un segment de plus a diriger.
     *
     * @param  list<array{texte: string, dialogue: bool}>  $segments
     */
    private function ajouter(array &$segments, string $texte, bool $dialogue): void
    {
        $texte = trim($texte);

        if ($texte === '' || preg_match('/[\p{L}\p{N}]/u', $texte) !== 1) {
            return;
        }

        $segments[] = ['texte' => $texte, 'dialogue' => $dialogue];
    }
}
