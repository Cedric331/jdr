<?php

declare(strict_types=1);

namespace App\Services\Jeu;

/**
 * Transforme une fiche en sections pretes a imprimer.
 *
 * La fiche est un JSON par systeme de jeu, et la page papier n'a pas a
 * connaitre chaque jeu : elle range par FORME. Un tableau associatif de
 * scalaires devient des paires, une liste d'objets devient une table, une
 * liste de scalaires une enumeration. Quelques cles connues recoivent un
 * traitement de faveur : l'identite monte en tete, les caracteristiques
 * deviennent des tuiles, les points de vie laissent un blanc a remplir au
 * crayon, parce qu'une fiche imprimee vit a la table, pas a l'ecran.
 */
class FichePourImpression
{
    /** Ce qui se dit en tete, sous le nom, et pas dans une section. */
    private const IDENTITE = [
        'peuple', 'race', 'sous_race', 'classe', 'role', 'origine', 'statut',
        'genre', 'alignement', 'historique', 'niveau',
    ];

    /** Les grands chiffres qu'on lit d'un coup d'oeil : des tuiles. */
    private const SCORES = [
        'defense', 'ca', 'initiative', 'vitesse', 'perception_passive',
        'bonus_maitrise', 'xp',
    ];

    /**
     * Les cles d'une fiche sont sans accent, parce qu'elles voyagent en
     * JSON jusqu'au MJ ; la feuille imprimee, elle, est du francais lu
     * par un joueur. Sans cette table, elle affichait « ETATS »,
     * « DEFENSE » et « DEXTERITE » a cote de « EXPÉRIENCE ».
     */
    private const LIBELLES = [
        'pv' => 'Points de vie',
        'ca' => 'Classe d\'armure',
        'xp' => 'Expérience',
        'dv' => 'Dés de vie',
        'des_de_vie' => 'Dés de vie',
        'de_de_vie' => 'Dé de vie',
        'argent_pa' => 'Argent (PA)',
        'argent_po' => 'Argent (PO)',
        'perception_passive' => 'Perception passive',
        'bonus_maitrise' => 'Bonus de maîtrise',
        'sous_race' => 'Sous-race',
        'pv_max' => 'PV maximum',
        'emplacements_de_sorts' => 'Emplacements de sorts',
        'dd_sorts' => 'DD des sorts',
        'age' => 'Âge',
        'age_categorie' => 'Catégorie d\'âge',
        'bonus_attaque' => 'Bonus d\'attaque',
        'caracteristique' => 'Caractéristique',
        'caracteristiques' => 'Caractéristiques',
        'competences' => 'Compétences',
        'dd_sauvegarde' => 'DD de sauvegarde',
        'defaut' => 'Défaut',
        'defense' => 'Défense',
        'degats' => 'Dégâts',
        'dex_max' => 'Dextérité maximum',
        'dexterite' => 'Dextérité',
        'epuisement' => 'Épuisement',
        'etats' => 'États',
        'maitrises' => 'Maîtrises',
        'max' => 'Maximum',
        'occupes' => 'Occupés',
        'ombre_lumiere' => 'Ombre et Lumière',
        'prepares' => 'Préparés',
        'quantite' => 'Quantité',
        'resume' => 'Résumé',
        'role' => 'Rôle',
        'sauvegardes' => 'Sauvegardes',
        'sequelles' => 'Séquelles',
        'solidite' => 'Solidité',
        'unite' => 'Unité',
    ];

    /**
     * @param  array<string, mixed>  $fiche
     * @return array{identite: array<string, string>, tuiles: array<string, string>, sections: list<array<string, mixed>>}
     */
    public function depuis(array $fiche): array
    {
        $identite = [];
        $tuiles = [];
        $sections = [];
        $paires = [];

        foreach ($fiche as $cle => $valeur) {
            if (in_array($cle, self::IDENTITE, true) && is_scalar($valeur)) {
                $identite[$this->libelle($cle)] = (string) $valeur;

                continue;
            }

            if (in_array($cle, self::SCORES, true) && is_scalar($valeur)) {
                $tuiles[$this->libelle($cle)] = (string) $valeur;

                continue;
            }

            // Les PV laissent un blanc : les actuels se vivent au crayon.
            if ($cle === 'pv' && is_array($valeur) && isset($valeur['max'])) {
                $tuiles['Points de vie'] = '......... / '.$valeur['max'];

                continue;
            }

            if ($cle === 'caracteristiques' && is_array($valeur) && $valeur !== []) {
                $sections[] = [
                    'titre' => 'Caractéristiques',
                    'type' => 'tuiles',
                    'donnees' => collect($valeur)
                        ->map(fn ($v) => $this->versTexte($v))
                        ->mapWithKeys(fn ($v, $k) => [$this->libelle((string) $k) => $v])
                        ->all(),
                ];

                continue;
            }

            if (is_scalar($valeur) || $valeur === null) {
                if (filled($valeur)) {
                    $paires[$this->libelle($cle)] = (string) $valeur;
                }

                continue;
            }

            $section = $this->sectionDepuis((string) $cle, (array) $valeur);

            if ($section !== null) {
                $sections[] = $section;
            }
        }

        if ($paires !== []) {
            $sections[] = ['titre' => 'Divers', 'type' => 'paires', 'donnees' => $paires];
        }

        return [
            'identite' => $identite,
            'tuiles' => $tuiles,
            'sections' => $sections,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $valeur
     * @return array<string, mixed>|null
     */
    private function sectionDepuis(string $cle, array $valeur): ?array
    {
        if ($valeur === []) {
            return null;
        }

        $titre = $this->libelle($cle);

        // Liste d'objets : une table, dont les colonnes sont l'union des
        // champs rencontres. C'est la forme d'un inventaire.
        if (array_is_list($valeur) && is_array($valeur[0] ?? null)) {
            $lignes = array_values(array_filter($valeur, 'is_array'));

            $colonnes = [];

            foreach ($lignes as $ligne) {
                foreach (array_keys($ligne) as $champ) {
                    $colonnes[(string) $champ] = $this->libelle((string) $champ);
                }
            }

            return [
                'titre' => $titre,
                'type' => 'table',
                'colonnes' => $colonnes,
                'donnees' => array_map(
                    fn (array $ligne) => array_map(
                        fn ($champ) => $this->versTexte($ligne[$champ] ?? null),
                        array_keys($colonnes),
                    ),
                    $lignes,
                ),
            ];
        }

        // Liste de scalaires : une enumeration.
        if (array_is_list($valeur)) {
            return [
                'titre' => $titre,
                'type' => 'liste',
                'donnees' => array_map(fn ($v) => $this->versTexte($v), $valeur),
            ];
        }

        // Tableau associatif : des paires libellees.
        return [
            'titre' => $titre,
            'type' => 'paires',
            'donnees' => collect($valeur)
                ->map(fn ($v) => $this->versTexte($v))
                ->mapWithKeys(fn ($v, $k) => [$this->libelle((string) $k) => $v])
                ->filter(fn (string $v) => $v !== '')
                ->all(),
        ];
    }

    private function versTexte(mixed $valeur): string
    {
        if (is_array($valeur)) {
            // « 3/4 » pour les paires actuels/max, sinon les valeurs jointes.
            if (isset($valeur['actuels'], $valeur['max'])) {
                return $valeur['actuels'].' / '.$valeur['max'];
            }

            return collect($valeur)
                ->map(fn ($v) => $this->versTexte($v))
                ->filter(fn (string $v) => $v !== '')
                ->implode(', ');
        }

        if (is_bool($valeur)) {
            return $valeur ? 'oui' : 'non';
        }

        return trim((string) ($valeur ?? ''));
    }

    private function libelle(string $cle): string
    {
        return self::LIBELLES[$cle]
            ?? ucfirst(str_replace('_', ' ', $cle));
    }
}
