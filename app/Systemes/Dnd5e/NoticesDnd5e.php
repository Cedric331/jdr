<?php

declare(strict_types=1);

namespace App\Systemes\Dnd5e;

use App\Models\RuleSection;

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

        $entrees = RuleSection::query()
            ->where('ruleset_id', $rulesetId)
            ->whereIn('categorie', self::CATEGORIES)
            ->where(function ($q) use ($voulus): void {
                $q->whereIn('nom_fr', array_keys($voulus))
                    ->orWhereIn('cle', array_values(array_filter($voulus)));
            })
            ->get(['categorie', 'cle', 'nom_fr', 'content']);

        if ($entrees->isEmpty()) {
            return [];
        }

        $parNom = [];
        $parCle = [];

        foreach ($entrees as $entree) {
            $parNom[$this->aplat((string) $entree->nom_fr)] ??= $entree;
            $parCle[(string) $entree->cle] ??= $entree;
        }

        $notices = [];

        foreach ($voulus as $affiche => $cle) {
            $entree = ($cle !== null ? ($parCle[$cle] ?? null) : null)
                ?? ($parNom[$this->aplat((string) $affiche)] ?? null);

            if ($entree === null) {
                continue;
            }

            $texte = $this->extrait(
                (string) $entree->content,
                (string) $entree->nom_fr,
            );

            if ($texte === '') {
                continue;
            }

            $notices[(string) $affiche] = [
                'titre' => (string) $entree->nom_fr,
                'texte' => $texte,
                'section' => (string) $entree->categorie,
            ];
        }

        return $notices;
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

    /** Sans casse ni accents : le pack ecrit « Baton », la fiche « baton ». */
    private function aplat(string $texte): string
    {
        $sans = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texte);

        return mb_strtolower(trim($sans === false ? $texte : $sans));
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
        $contenu = (string) preg_replace('/\s*\(EN\s*:[^)]*\)/u', '', $contenu);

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
