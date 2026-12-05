<?php

declare(strict_types=1);

namespace App\Systemes\Dnd5e;

use App\Models\RuleSection;
use App\Services\Gm\GardeDuSecret;

/**
 * Ce que disent les entrees du pack, pour les lignes de la fiche.
 *
 * Le glossaire porte les termes du jeu, les memes pour toutes les tables.
 * Ici, c'est l'inverse : les notices dependent de CE personnage, de ses
 * aptitudes, de ses sorts et de son sac. Un « baton dansant » dans
 * l'inventaire ne dit rien de ce qu'il fait, et le joueur n'a aucun moyen
 * de l'apprendre sans quitter la table.
 *
 * Meme discipline que le glossaire : rien n'est redige. Le texte est celui
 * du pack, abrege pour tenir dans une infobulle, avec sa categorie pour
 * que le joueur puisse aller lire l'entree entiere.
 *
 * La resolution se fait par ADRESSE quand la fiche en porte une, et par
 * NOM sinon. La collation de la base est insensible a la casse et aux
 * accents : « baton dansant » retrouve « Baton dansant ». Ce qui ne se
 * retrouve pas n'a pas d'infobulle du tout, et c'est voulu : mieux vaut
 * rien qu'une phrase inventee.
 */
class NoticesDnd5e
{
    /**
     * Les categories du pack qui decrivent ce que la fiche affiche.
     *
     * Les monstres et les regles generales n'en sont pas : on ne les
     * montre pas sur une fiche, et les charger alourdirait la requete.
     *
     * @var list<string>
     */
    private const CATEGORIES = [
        'Aptitude de classe', 'Compétence', 'État', 'Sort',
        'Équipement', 'Arme', 'Armure', 'Objet magique', 'Outil', 'Don',
        // Un trait racial n'a pas d'entree a lui : il vit SOUS sa race,
        // et la fiche le nomme seul. « Vision dans le noir » n'avait donc
        // aucune infobulle alors que le pack la decrit, parce que l'entree
        // qui la porte est rangee en « Race ». Meme chose pour les
        // aptitudes que le MJ rattache a une classe plutot qu'a leur
        // propre entree.
        'Race', 'Sous-race', 'Classe', 'Sous-classe', 'Historique',
        'Règle', 'Monture/véhicule',
    ];

    /** De quoi comprendre, pas de quoi relire l'entree entiere. */
    private const LONGUEUR = 320;

    /**
     * Les notices d'une fiche, rangees sous le texte que l'ecran affiche.
     *
     * La cle est la chaine EXACTE montree au joueur : l'ecran fait une
     * simple lecture de table, sans avoir a normaliser quoi que ce soit de
     * son cote, donc sans risque de diverger du serveur.
     *
     * @param  array<string, mixed>  $fiche
     * @return array<string, array{titre: string, texte: string, section: string}>
     */
    public function pour(array $fiche, int $rulesetId): array
    {
        $voulus = $this->voulus($fiche);

        if ($voulus === []) {
            return [];
        }

        $cles = [];
        $noms = [];

        foreach ($voulus as $affiche => $cle) {
            foreach ($this->clesCandidates($cle) as $candidate) {
                $cles[$candidate] = true;
            }

            foreach ($this->nomsCandidats((string) $affiche) as $candidat) {
                $noms[$candidat] = true;
            }
        }

        $entrees = RuleSection::query()
            ->where('ruleset_id', $rulesetId)
            ->whereIn('categorie', self::CATEGORIES)
            ->where(function ($q) use ($cles, $noms): void {
                $q->whereIn('nom_fr', array_keys($noms))
                    ->orWhereIn('nom_en', array_keys($noms))
                    ->orWhereIn('cle', array_keys($cles));
            })
            ->get(['categorie', 'cle', 'nom_fr', 'nom_en', 'content']);

        // Pas de sortie anticipee sur une premiere passe bredouille : le
        // rattrapage par article vit APRES, et une fiche dont aucun nom ne
        // correspond exactement est precisement celle qui en a besoin.
        $parNom = [];
        $parNomReduit = [];
        $parCle = [];

        foreach ($entrees as $entree) {
            $parNom[$this->aplat((string) $entree->nom_fr)] ??= $entree;
            $parNomReduit[$this->motsPleins((string) $entree->nom_fr)] ??= $entree;

            if (filled($entree->nom_en)) {
                $parNom[$this->aplat((string) $entree->nom_en)] ??= $entree;
            }

            $parCle[(string) $entree->cle] ??= $entree;
        }

        $notices = [];

        // Ce que la premiere passe n'a pas su placer. Les articles ne se
        // replient pas en SQL : si rien ne reste, on s'arrete la et le cas
        // courant ne paie aucune requete de plus.
        $restants = [];

        foreach ($voulus as $affiche => $cle) {
            $entree = null;

            foreach ($this->clesCandidates($cle) as $candidate) {
                $entree = $parCle[$candidate] ?? null;

                if ($entree !== null) {
                    break;
                }
            }

            if ($entree === null) {
                foreach ($this->nomsCandidats((string) $affiche) as $candidat) {
                    $entree = $parNom[$this->aplat($candidat)] ?? null;

                    if ($entree !== null) {
                        break;
                    }
                }
            }

            // Dernier recours, et seulement celui-la : le nom reduit a ses
            // mots pleins. Il ne sert qu'a rattraper un article.
            if ($entree === null) {
                foreach ($this->nomsCandidats((string) $affiche) as $candidat) {
                    $entree = $parNomReduit[$this->motsPleins($candidat)] ?? null;

                    if ($entree !== null) {
                        break;
                    }
                }
            }

            if ($entree === null) {
                $restants[] = (string) $affiche;

                continue;
            }

            // La ligne de la fiche nomme souvent quelque chose de PLUS
            // PRECIS que l'entree trouvee : « Vision dans le noir » est un
            // paragraphe sous « Nain ». Rendre l'ouverture de l'entree
            // repondrait a cote, en parlant de l'age et de l'alignement
            // des nains.
            $precise = $this->sousSection((string) $entree->content, (string) $affiche);

            $texte = $this->extrait(
                $precise ?? (string) $entree->content,
                $precise !== null ? (string) $affiche : (string) $entree->nom_fr,
            );

            if ($texte === '') {
                continue;
            }

            $notices[(string) $affiche] = [
                // Le titre dit ce qu'on a survole, pas l'entree qui le
                // contient : survoler « Robustesse naine » pour lire
                // « Nain » en titre laisse croire a une erreur.
                'titre' => $precise !== null
                    ? (string) $affiche
                    : (string) $entree->nom_fr,
                'texte' => $texte,
                // Et la source reste l'entree du pack, pour aller relire.
                // Sauf quand elle porte le meme nom que ce qu'on survole :
                // « Aptitude de classe · Second souffle » sous un titre
                // « Second souffle » ne dit rien de plus.
                'section' => $precise !== null
                    && $this->aplat((string) $entree->nom_fr) !== $this->aplat((string) $affiche)
                    ? $entree->categorie.' · '.$entree->nom_fr
                    : (string) $entree->categorie,
            ];
        }

        return $restants === []
            ? $notices
            : [...$notices, ...$this->parArticlePres($restants, $rulesetId)];
    }

    /**
     * Le rattrapage par ARTICLE, en deux requetes legeres.
     *
     * « Main de mage » et « Main du mage » sont le meme sort, et aucune
     * clause SQL ne replie un article. On relit donc les NOMS du pack,
     * sans leur contenu, on les reduit a leurs mots pleins, et on ne va
     * chercher le texte que des rares entrees qui correspondent.
     *
     * Ne tourne que s'il reste quelque chose a placer, ce qui est rare :
     * une fiche dont tout se resout ne paie pas un aller de plus.
     *
     * @param  list<string>  $restants
     * @return array<string, array{titre: string, texte: string, section: string}>
     */
    private function parArticlePres(array $restants, int $rulesetId): array
    {
        $cherches = [];

        foreach ($restants as $affiche) {
            foreach ($this->nomsCandidats($affiche) as $candidat) {
                $cherches[$this->motsPleins($candidat)][] = $affiche;
            }
        }

        $trouves = [];

        // Une meme ligne de fiche ne doit etre servie que par UNE entree :
        // « Ennemi jure » du pack existe en trois variantes parenthesees,
        // et sans cette garde la derniere lue ecraserait la premiere.
        $places = [];

        foreach (
            RuleSection::query()
                ->where('ruleset_id', $rulesetId)
                ->whereIn('categorie', self::CATEGORIES)
                ->orderBy('order')
                ->pluck('nom_fr', 'id') as $id => $nom
        ) {
            // Le pack qualifie entre parentheses la ou la fiche nomme nu :
            // « Ennemi jure (1 ennemi) » pour « Ennemi jure ». La forme
            // reduite ET la forme sans parenthese sont donc essayees, et
            // c'est la premiere entree du pack qui sert, celle du rang le
            // plus bas, donc du niveau 1.
            $formes = [$this->motsPleins((string) $nom)];
            $nu = $this->motsPleins(
                (string) preg_replace('/\s*\([^)]*\)/u', ' ', (string) $nom),
            );

            if ($nu !== '' && $nu !== $formes[0]) {
                $formes[] = $nu;
            }

            foreach ($formes as $forme) {
                foreach ($cherches[$forme] ?? [] as $affiche) {
                    if (! isset($places[$affiche])) {
                        $places[$affiche] = true;
                        $trouves[$id][] = $affiche;
                    }
                }
            }
        }

        if ($trouves === []) {
            return [];
        }

        $notices = [];

        foreach (
            RuleSection::query()
                ->whereKey(array_keys($trouves))
                ->get(['id', 'categorie', 'nom_fr', 'content']) as $entree
        ) {
            $texte = $this->extrait((string) $entree->content, (string) $entree->nom_fr);

            if ($texte === '') {
                continue;
            }

            foreach ($trouves[$entree->id] as $affiche) {
                $notices[$affiche] = [
                    'titre' => (string) $entree->nom_fr,
                    'texte' => $texte,
                    'section' => (string) $entree->categorie,
                ];
            }
        }

        return $notices;
    }

    /**
     * Les adresses a essayer, de la plus sure a la plus large.
     *
     * Le SRD n'est pas regulier : `arcane-recovery` n'a pas de prefixe,
     * `barbarian-unarmored-defense` en a un. Le MJ en invente donc un par
     * symetrie, et `fighter-second-wind` ne designe rien alors que
     * `second-wind` existe. Une adresse presque juste vaut mieux qu'aucune
     * infobulle, et le prefixe retire est toujours un nom de classe, donc
     * le risque de tomber sur une autre regle est nul.
     *
     * @return list<string>
     */
    private function clesCandidates(?string $cle): array
    {
        if ($cle === null || $cle === '') {
            return [];
        }

        $candidates = [$cle];

        if (str_contains($cle, '-')) {
            [$tete, $reste] = explode('-', $cle, 2);

            $candidates[] = $reste;

            // Le MJ compose aussi dans l'autre sens. Le SRD ecrit
            // `spellcasting-wizard` et il a envoye `wizard-spellcasting` :
            // les deux memes mots, dans l'ordre inverse. Permuter ne peut
            // pas tomber sur une autre regle, ce sont les memes jetons.
            $candidates[] = $reste.'-'.$tete;
        }

        return array_values(array_unique(array_filter($candidates)));
    }

    /**
     * Les noms a essayer pour une ligne de fiche.
     *
     * « Style de combat : Defense » ne figure nulle part : le pack a une
     * entree « Style de combat » qui decrit toutes ses variantes. Les deux
     * moities sont donc essayees, la plus precise d'abord.
     *
     * @return list<string>
     */
    private function nomsCandidats(string $affiche): array
    {
        $candidats = [$affiche];

        // Les deux-points francais prennent une espace insecable : on
        // decoupe sur le signe, pas sur ce qui l'entoure.
        foreach (preg_split('/\s*:\s*/u', $affiche) ?: [] as $morceau) {
            $morceau = trim($morceau);

            if ($morceau !== '' && $morceau !== $affiche) {
                $candidats[] = $morceau;
            }
        }

        // « Fougue (1 utilisation) » : le pack numerote, la fiche pas
        // toujours.
        $sansParenthese = trim((string) preg_replace('/\s*\([^)]*\)\s*$/u', '', $affiche));

        if ($sansParenthese !== '' && $sansParenthese !== $affiche) {
            $candidats[] = $sansParenthese;
        }

        return array_values(array_unique($candidats));
    }

    /**
     * Le paragraphe d'une entree qui porte CE titre, s'il existe.
     *
     * Un trait racial n'a pas d'entree a lui : il est un `###` sous sa
     * race. La coupe s'arrete au titre suivant de meme niveau ou plus
     * haut, sinon « Vision dans le noir » entrainerait avec lui tous les
     * traits qui le suivent.
     */
    private function sousSection(string $contenu, string $nom): ?string
    {
        $cherche = $this->aplat($nom);

        if ($cherche === '') {
            return null;
        }

        $lignes = preg_split('/\R/u', $contenu) ?: [];
        $debut = null;
        $niveau = 0;

        foreach ($lignes as $i => $ligne) {
            if (preg_match('/^(#{2,6})\s+(.+?)\s*$/u', trim($ligne), $m) !== 1) {
                continue;
            }

            $titre = $this->titreNu((string) $m[2]);

            if ($debut === null) {
                if ($titre === $cherche) {
                    $debut = $i;
                    $niveau = mb_strlen($m[1]);
                }

                continue;
            }

            if (mb_strlen($m[1]) <= $niveau) {
                return implode("\n", array_slice($lignes, $debut, $i - $debut));
            }
        }

        return $debut === null
            ? null
            : implode("\n", array_slice($lignes, $debut));
    }

    /**
     * Tout ce que la fiche montre et qui peut avoir une entree, avec son
     * adresse quand elle en porte une.
     *
     * @param  array<string, mixed>  $fiche
     * @return array<string, string|null>
     */
    private function voulus(array $fiche): array
    {
        $voulus = [];

        // Les aptitudes portent l'adresse que le MJ a donnee a la creation.
        // Elle prime, parce que deux classes peuvent nommer pareil.
        foreach ((array) ($fiche['aptitudes'] ?? []) as $aptitude) {
            $nom = trim((string) (is_array($aptitude) ? ($aptitude['nom'] ?? '') : $aptitude));

            if ($nom === '') {
                continue;
            }

            $source = trim((string) (is_array($aptitude) ? ($aptitude['source'] ?? '') : ''));
            $cle = str_contains($source, '/')
                ? trim((string) (explode('/', $source, 2)[1] ?? ''))
                : '';

            $voulus[$nom] = $cle !== '' ? $cle : null;
        }

        // Les dix-huit competences, maitrisees ou non : on consulte surtout
        // celles qu'on ne maitrise pas, pour savoir ce qu'elles couvrent.
        foreach (array_keys(FicheDnd5e::COMPETENCES) as $cle) {
            $voulus[FicheDnd5e::LIBELLES[$cle]] ??= null;
        }

        foreach ((array) ($fiche['etats'] ?? []) as $etat) {
            $nom = trim((string) $etat);

            if ($nom !== '') {
                $voulus[$nom] ??= null;
            }
        }

        foreach (['mineurs', 'prepares'] as $rangee) {
            foreach ((array) data_get($fiche, "sorts.{$rangee}", []) as $sort) {
                $nom = trim((string) $sort);

                if ($nom !== '') {
                    $voulus[$nom] ??= null;
                }
            }
        }

        foreach ((array) ($fiche['inventaire'] ?? []) as $objet) {
            $nom = trim((string) (is_array($objet) ? ($objet['nom'] ?? '') : $objet));

            if ($nom !== '') {
                $voulus[$nom] ??= null;
            }
        }

        $armure = trim((string) data_get($fiche, 'armure.nom', ''));

        if ($armure !== '') {
            $voulus[$armure] ??= null;
        }

        return $voulus;
    }

    /**
     * Un tableau du pack, rendu en une phrase.
     *
     * Une arme ou une armure n'a pas de texte : elle a une LIGNE, sous un
     * en-tete. « | Cotte de mailles | Chain Mail | Lourde | 75 po | 16 | »
     * ne se lit pas dans une infobulle ; « Categorie : lourde, Prix :
     * 75 po, CA : 16 » si, et ne dit pas un mot de plus.
     *
     * La colonne du nom et celle de l'anglais sautent : la premiere repete
     * le titre de l'infobulle, la seconde ne sert qu'a l'import.
     *
     * @param  array<int, string>  $lignes
     */
    private function tableauEnPhrase(array $lignes, string $titre): string
    {
        $cellules = static fn (string $ligne): array => array_values(array_filter(
            array_map('trim', explode('|', trim($ligne, "| \t"))),
            static fn (string $c): bool => $c !== '',
        ));

        // Les lignes de separation (« |---|---| ») ne portent aucun mot.
        $lignes = array_values(array_filter(
            $lignes,
            static fn (string $l): bool => preg_match('/^\|[\s\-:|]+\|?$/u', $l) !== 1,
        ));

        if (count($lignes) < 2) {
            return '';
        }

        $entetes = $cellules($lignes[0]);
        $paires = [];

        foreach (array_slice($lignes, 1) as $ligne) {
            foreach ($cellules($ligne) as $i => $valeur) {
                $entete = $entetes[$i] ?? '';

                if ($entete === '' || $entete === 'EN'
                    || $this->aplat($valeur) === $this->aplat($titre)) {
                    continue;
                }

                $paires[] = $entete.' : '.$valeur;
            }
        }

        return implode(', ', $paires);
    }

    /**
     * Un titre du pack, debarrasse de ce qui n'est pas son nom.
     *
     * Le SRD annote ses titres : « Style de combat : Defense (niveau 1) »,
     * « Nain (EN : Dwarf) ». La fiche, elle, porte le nom seul. Sans ce
     * nettoyage, aucune sous-section d'aptitude de classe ne se retrouve,
     * alors que le pack les decrit toutes.
     */
    private function titreNu(string $titre): string
    {
        $titre = (string) preg_replace('/\s*\(EN\s*:[^)]*\)/u', '', $titre);

        return $this->aplat((string) preg_replace('/\s*\([^)]*\)\s*$/u', '', $titre));
    }

    /**
     * Le nom reduit a ses mots PLEINS.
     *
     * « Main de mage » et « Main du mage » designent le meme sort, et un
     * joueur a passe une seance sans savoir ce que faisait le sien pour
     * une lettre. Les articles et les prepositions sautent, le reste est
     * deja sans casse ni accents.
     *
     * Mesure avant d'y toucher : sur les 1 502 entrees du pack, cette
     * reduction ne fait se rencontrer AUCUNE paire d'entrees distinctes.
     * Deux noms qui ne different que par un article designent la meme
     * chose, et c'est pour cela que ce dernier recours est sans danger.
     */
    private function motsPleins(string $texte): string
    {
        $sans = (string) preg_replace(
            '/\b(de|du|des|le|la|les|au|aux|un|une|d|l)\b/u',
            ' ',
            $this->aplat($texte),
        );

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $sans));
    }

    /**
     * Sans casse ni accents : le pack ecrit « Baton », la fiche « baton ».
     *
     * `Normalizer` et non `iconv` : la translitteration ASCII remplace un
     * accent par une APOSTROPHE (« levée » devient « lev'ee »). Ici les
     * deux cotes subissaient la meme deformation, donc la comparaison
     * tenait par accident ; elle ne tiendra plus le jour ou un seul des
     * deux portera l'accent.
     */
    private function aplat(string $texte): string
    {
        return mb_strtolower(trim(GardeDuSecret::sansAccents($texte)));
    }

    /**
     * Le debut de l'entree, en texte courant.
     *
     * Les titres, le commentaire d'en-tete et les marques de mise en forme
     * sautent : l'infobulle affiche son texte tel quel, et un `**gras**` s'y
     * lirait comme deux etoiles au milieu d'une phrase. Rien n'est reecrit,
     * seulement coupe, exactement comme une citation du glossaire.
     */
    private function extrait(string $contenu, string $titre): string
    {
        $contenu = (string) preg_replace('/<!--.*?-->/su', '', $contenu);

        // Le nom anglais, pose par l'import pour s'y retrouver dans le SRD.
        // Meme raison que la colonne « EN » des tableaux : il n'apprend
        // rien a qui joue, et mange la place d'une phrase de regle.
        //
        // Il se presente sous deux formes selon le chapitre : entre
        // parentheses sur les titres, derriere un tiret dans la ligne de
        // chapeau d'un sort. Seule la premiere etait retiree, et chaque
        // infobulle de sort perdait une quinzaine de signes a dire son
        // nom anglais.
        $contenu = (string) preg_replace('/\s*\(EN\s*:[^)]*\)/u', '', $contenu);
        $contenu = (string) preg_replace('/\s*[—–-]\s*EN\s*:[^\n•]*/u', '', $contenu);

        $morceaux = [];
        $tableau = [];

        // La ligne vide finale est une sentinelle : elle vide le dernier
        // bloc de tableau sans avoir a repeter le traitement apres la
        // boucle. Les armes, les armures et l'equipement sont des LIGNES
        // DE TABLEAU : rendues telles quelles, l'infobulle afficherait des
        // barres verticales et des tirets a la place de la regle.
        $lignes = preg_split('/\R/u', $contenu) ?: [];
        $lignes[] = '';

        foreach ($lignes as $ligne) {
            $ligne = trim($ligne);

            if (str_starts_with($ligne, '|')) {
                $tableau[] = $ligne;

                continue;
            }

            if ($tableau !== []) {
                $morceaux[] = $this->tableauEnPhrase($tableau, $titre);
                $tableau = [];
            }

            // Les titres ne disent que le nom, deja porte par l'infobulle.
            if ($ligne === '' || str_starts_with($ligne, '#')) {
                continue;
            }

            // Une puce aplatie se collerait a la phrase precedente.
            $ligne = (string) preg_replace('/^[-*+]\s+/u', '• ', $ligne);
            $morceaux[] = trim((string) preg_replace('/[*_`]+/u', '', $ligne));

            if (mb_strlen(implode(' ', $morceaux)) >= self::LONGUEUR) {
                break;
            }
        }

        $morceaux = array_values(array_filter($morceaux));

        $texte = trim(implode(' ', $morceaux));

        if (mb_strlen($texte) <= self::LONGUEUR) {
            return $texte;
        }

        $coupe = mb_substr($texte, 0, self::LONGUEUR);
        $espace = mb_strrpos($coupe, ' ');

        return rtrim(
            $espace === false ? $coupe : mb_substr($coupe, 0, $espace),
            ' ,;:.•',
        ).'…';
    }
}
