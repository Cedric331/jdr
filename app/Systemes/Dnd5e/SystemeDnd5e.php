<?php

declare(strict_types=1);

namespace App\Systemes\Dnd5e;

use App\Enums\CharacterStatus;
use App\Systemes\Contrat\SystemeDeJeu;

/**
 * Donjons & Dragons 5e, SRD 5.1, en francais.
 *
 * Cette classe ne REDIT aucune regle : elle les rassemble. Tout ce qui
 * chiffre vit dans ses voisines, et chacune a une raison d'exister a part.
 *
 * `FicheDnd5e` porte la GRAMMAIRE du jeu : la formule du modificateur, le
 * bonus de maitrise, les paliers, les quinze etats, les races et les
 * classes. Ces tables sont recopiees du pack, et un test les y confronte,
 * exactement comme le glossaire de la Terre du Milieu confronte ses
 * citations au document.
 *
 * `NormaliseurDnd5e` impose a l'IA ce que le serveur sait verifier,
 * `CreationDnd5e` tire les des et refuse ce qui n'existe pas, `TourDnd5e`
 * compte ce que le MJ declare, et `GlossaireDnd5e` ne cite que le document.
 *
 * LA DIFFERENCE A NE PAS TRANSPOSER de l'autre jeu : en Terre du Milieu,
 * 0 PV TUE. Ici, 0 PV rend INCONSCIENT, et la mort vient de trois
 * sauvegardes ratees ou de six niveaux d'epuisement.
 */
class SystemeDnd5e implements SystemeDeJeu
{
    public function __construct(
        private readonly NormaliseurDnd5e $normaliseur,
        private readonly CreationDnd5e $creation,
        private readonly TourDnd5e $tour,
        private readonly NoticesDnd5e $notices,
    ) {}

    public function cle(): string
    {
        return 'dnd5e';
    }

    public function nom(): string
    {
        return 'Donjons & Dragons 5e';
    }

    public function exempleDUnivers(): string
    {
        return 'Royaumes Oubliés, Côte des Épées. Héroïque et merveilleux : '
            .'donjons, magie courante, grands méchants.';
    }

    /*
    |---------------------------------------------------------------------
    | Phase C : creation du personnage (lots C1 et C2)
    |---------------------------------------------------------------------
    */

    /**
     * @return array<string, mixed>
     */
    public function questionsDeCreation(): array
    {
        return $this->creation->questions();
    }

    /**
     * @return array<string, mixed>
     */
    public function reglesDeCreation(): array
    {
        return $this->creation->regles();
    }

    /**
     * @param  array<string, mixed>  $reponses
     * @return array{champ: string, message: string}|null
     */
    public function refusDeCreation(array $reponses): ?array
    {
        return $this->creation->refus($reponses);
    }

    /**
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function tirageDeDepart(array $reponses): array
    {
        return $this->creation->tirer($reponses);
    }

    /**
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function tirageRejoue(array $tirage, array $reponses): array
    {
        return $this->creation->rejouer($tirage, $reponses);
    }

    /**
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function tirageAffiche(array $tirage, array $reponses): array
    {
        return $this->creation->tirageAffiche($tirage, $reponses);
    }

    /**
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function nettoyerLesReponses(array $reponses): array
    {
        return $this->creation->nettoyer($reponses);
    }

    /**
     * Les bornes naturelles de 4d6 dont on retire le moindre : de 3 a 18
     * avant bonus de race. Decision du 5 decembre 2026 : le tirage est un
     * capital, pas six valeurs a placer telles quelles.
     *
     * @return array{min: int, max: int, caracteristiques: list<string>}
     */
    public function bornesDeRepartition(): ?array
    {
        return [
            'min' => CreationDnd5e::REPARTITION_MIN,
            'max' => CreationDnd5e::REPARTITION_MAX,
            'caracteristiques' => FicheDnd5e::CARACTERISTIQUES,
        ];
    }

    /*
    |---------------------------------------------------------------------
    | Phase C : la fiche (lot C1)
    |---------------------------------------------------------------------
    */

    /**
     * @return array<string, mixed>
     */
    public function schemaDeFiche(): array
    {
        return FicheDnd5e::schemaPourLIa();
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array{0: array<string, mixed>, 1: array<int, string>}
     */
    public function normaliser(array $fiche, array $tirage, array $reponses): array
    {
        return $this->normaliseur->normaliser($fiche, $tirage, $reponses);
    }

    /**
     * Quand le joueur delegue la repartition, une copie des jets bruts
     * n'est pas une repartition.
     *
     * Constate en partie de test le 6 decembre 2026 : le MJ recopiait les
     * six 4d6 dans l'ordre du tirage, et la validation laissait passer,
     * puisque la copie somme exactement au capital. Le refus ne vise que
     * la copie A L'IDENTIQUE, dans l'ordre : toute autre repartition est
     * legale au regard des regles, meme plate, et la juger serait du
     * style, pas de la regle.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array<int, string>
     */
    public function refusDeFiche(array $fiche, array $tirage, array $reponses, int $rulesetId): array
    {
        return [
            ...$this->refusDesChoixDelegues($fiche, $reponses),
            ...$this->refusDeCopieDesJets($fiche, $tirage, $reponses),
            ...$this->refusDeMagieHorsNiveau($fiche),
            ...$this->refusDesLignesMuettes($fiche, $rulesetId),
        ];
    }

    /**
     * Aucun emplacement avant le niveau ou la classe gagne l'incantation.
     *
     * Constate sur une fiche reelle le 8 decembre 2026 : un rodeur de
     * niveau 1 rendu avec « Incantation », deux sorts prepares et deux
     * emplacements, quand sa table de progression ne lui donne rien avant
     * le niveau 2. Le tour de magie d'un trait racial reste permis : il
     * vit dans `mineurs` et ne consomme aucun emplacement.
     *
     * @param  array<string, mixed>  $fiche
     * @return array<int, string>
     */
    private function refusDeMagieHorsNiveau(array $fiche): array
    {
        $classe = FicheDnd5e::normaliserLeNom((string) ($fiche['classe'] ?? ''));

        if (! isset(FicheDnd5e::CLASSES[$classe])) {
            // Classe inconnue : c'est le refus des choix delegues qui parle.
            return [];
        }

        $debut = FicheDnd5e::debutDIncantation($classe);
        $niveau = max(1, (int) ($fiche['niveau'] ?? 1));

        if ($debut !== null && $niveau >= $debut) {
            return [];
        }

        $sorts = (array) ($fiche['sorts'] ?? []);

        $emplacements = array_filter(
            (array) ($sorts['emplacements'] ?? []),
            static fn (mixed $v): bool => (int) (is_array($v) ? ($v['max'] ?? 0) : $v) > 0,
        );
        $prepares = array_filter(
            array_map(static fn (mixed $s): string => trim((string) $s), (array) ($sorts['prepares'] ?? [])),
            static fn (string $s): bool => $s !== '',
        );

        if ($emplacements === [] && $prepares === []) {
            return [];
        }

        $raison = $debut === null
            ? "La classe {$classe} ne lance jamais de sorts"
            : "La classe {$classe} ne lance aucun sort avant le niveau {$debut} "
                ."(table de progression du document), et la fiche est au niveau {$niveau}";

        return ["{$raison} : retire les emplacements et les sorts prepares. Un tour "
            .'de magie venu d\'un trait racial reste permis, dans `mineurs`, sans '
            .'emplacement ni sort prepare.'];
    }

    /**
     * Quand la race ou la classe sont DELEGUEES, celles de la fiche doivent
     * exister dans le document : c'est le serveur qui applique leurs
     * chiffres (bonus, de de vie, sauvegardes), et une invention du MJ
     * donnerait un personnage sans regles. Repondues par le joueur, elles
     * ont ete verifiees avant l'appel et imposees a la fiche : rien a faire.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $reponses
     * @return array<int, string>
     */
    private function refusDesChoixDelegues(array $fiche, array $reponses): array
    {
        $refus = [];

        if (trim((string) ($reponses['race'] ?? '')) === '') {
            $race = FicheDnd5e::normaliserLeNom((string) ($fiche['race'] ?? ''));

            // Un champ VIDE n'est pas une invention : le schema impose a
            // l'IA de remplir race et classe, c'est lui qui garde cette
            // porte. Ici on ne refuse que ce qui est rempli ET inconnu.
            if ($race !== '' && ! isset(FicheDnd5e::RACES[$race])) {
                $refus[] = 'La race « '.((string) ($fiche['race'] ?? '')).' » n\'est pas '
                    .'dans le document. Le joueur te delegue le choix : prends-la parmi '
                    .implode(', ', array_keys(FicheDnd5e::RACES)).'.';
            } else {
                $sousRace = FicheDnd5e::normaliserLeNom((string) ($fiche['sous_race'] ?? ''));
                $connue = $sousRace === '' ? null : (FicheDnd5e::SOUS_RACES[$sousRace] ?? false);

                if ($connue === false || ($connue !== null && $connue['race'] !== $race)) {
                    $refus[] = 'La sous-race « '.((string) ($fiche['sous_race'] ?? '')).' » '
                        .'ne correspond pas a la race '.$race.' : prends une sous-race du '
                        .'document pour cette race, ou n\'en mets pas.';
                }
            }
        }

        if (trim((string) ($reponses['classe'] ?? '')) === '') {
            $classe = FicheDnd5e::normaliserLeNom((string) ($fiche['classe'] ?? ''));

            if ($classe !== '' && ! isset(FicheDnd5e::CLASSES[$classe])) {
                $refus[] = 'La classe « '.((string) ($fiche['classe'] ?? '')).' » n\'est pas '
                    .'dans le document. Le joueur te delegue le choix : prends-la parmi '
                    .implode(', ', array_keys(FicheDnd5e::CLASSES)).'.';
            }
        }

        return $refus;
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array<int, string>
     */
    private function refusDeCopieDesJets(array $fiche, array $tirage, array $reponses): array
    {
        // Le joueur a place lui-meme : le serveur imposera sa repartition,
        // rien a verifier ici.
        if ((array) ($reponses['repartition'] ?? []) !== []) {
            return [];
        }

        $jets = array_map('intval', (array) data_get($tirage, 'valeurs', []));

        if (count($jets) !== 6 || count(array_unique($jets)) === 1) {
            // Sans tirage lisible, ou avec six jets identiques, la copie
            // est indistinguable d'un choix : on ne refuse pas au hasard.
            return [];
        }

        $rendues = [];

        foreach (FicheDnd5e::CARACTERISTIQUES as $carac) {
            $rendues[] = (int) data_get($fiche, "caracteristiques.{$carac}", -1);
        }

        if ($rendues !== $jets) {
            return [];
        }

        return ['Les caracteristiques recopient les six jets du tirage dans leur '
            .'ordre : ce n\'est pas une repartition. Le capital de '.array_sum($jets)
            .' points se COMPOSE librement, de '.CreationDnd5e::REPARTITION_MIN
            .' a '.CreationDnd5e::REPARTITION_MAX.' par caracteristique : la '
            .'caracteristique de classe au plus haut, une vraie faiblesse, un '
            .'profil qui raconte le personnage.'];
    }

    /**
     * Un objet parle par son entree au pack, ou par la note du MJ.
     *
     * @param  array<string, mixed>|string  $objet
     */
    public function objetEstMuet(array|string $objet, int $rulesetId): bool
    {
        $nom = trim((string) (is_array($objet) ? ($objet['nom'] ?? '') : $objet));

        if ($nom === '') {
            return false;
        }

        if (is_array($objet) && trim((string) ($objet['note'] ?? '')) !== '') {
            return false;
        }

        return ! isset($this->notices->pour(
            ['inventaire' => [['nom' => $nom]]],
            $rulesetId,
        )[$nom]);
    }

    /**
     * Rien de MUET sur une fiche : chaque aptitude et chaque objet doit
     * repondre au survol.
     *
     * Constate en partie de test le 6 decembre 2026 : « Ennemi favori »,
     * « Explorateur ne » et « Piege de chasseur » ne resolvaient aucune
     * entree, et le joueur ne savait ni ce que faisait son aptitude ni a
     * quoi servait son piege. La resolution tolere l'approximation quand
     * elle est sans risque ; ce qui reste introuvable doit porter le nom
     * EXACT du pack, ou une note du MJ.
     *
     * @param  array<string, mixed>  $fiche
     * @return array<int, string>
     */
    private function refusDesLignesMuettes(array $fiche, int $rulesetId): array
    {
        $notices = $this->notices->pour($fiche, $rulesetId);
        $muettes = [];

        foreach ((array) ($fiche['aptitudes'] ?? []) as $aptitude) {
            $nom = trim((string) (is_array($aptitude) ? ($aptitude['nom'] ?? '') : $aptitude));
            $note = trim((string) (is_array($aptitude) ? ($aptitude['note'] ?? '') : ''));

            if ($nom !== '' && $note === '' && ! isset($notices[$nom])) {
                $muettes[] = "l'aptitude « {$nom} »";
            }
        }

        foreach ((array) ($fiche['inventaire'] ?? []) as $objet) {
            $nom = trim((string) (is_array($objet) ? ($objet['nom'] ?? '') : $objet));
            $note = trim((string) (is_array($objet) ? ($objet['note'] ?? '') : ''));

            if ($nom !== '' && $note === '' && ! isset($notices[$nom])) {
                $muettes[] = "l'objet « {$nom} »";
            }
        }

        // Les sorts aussi, et sans l'echappatoire de la note : la fiche
        // n'affiche pas de note sur un sort, donc un sort hors pack est
        // definitivement muet. Constate en vraie partie le 9 decembre
        // 2026 : « Murmure dissonant » (hors SRD) et « Feu feerique »
        // (le pack dit « Lueurs feeriques ») ne repondaient pas au survol.
        foreach (['mineurs', 'prepares'] as $rangee) {
            foreach ((array) data_get($fiche, "sorts.{$rangee}", []) as $sort) {
                $nom = trim((string) (is_array($sort) ? ($sort['nom'] ?? '') : $sort));

                if ($nom !== '' && ! isset($notices[$nom])) {
                    $muettes[] = "le sort « {$nom} »";
                }
            }
        }

        if ($muettes === []) {
            return [];
        }

        return [sprintf(
            'Ces lignes ne correspondent a AUCUNE entree du pack et ne portent '
            .'aucune note : %s. Pour une aptitude ou un objet, soit tu reprends '
            .'le nom EXACT du pack (verifie l\'orthographe et la traduction du '
            .'SRD : « Lueurs feeriques », pas « Feu feerique »), soit tu '
            .'fournis une `note` qui dit ce que c\'est, son effet en jeu, et '
            .'son prix si l\'objet a une valeur. Pour un SORT, il n\'y a pas de '
            .'note : reprends le nom exact du pack, ou remplace-le par un sort '
            .'du pack a l\'effet proche. Sans cela, la ligne reste muette au '
            .'survol et le joueur devra te demander en pleine partie ce que '
            .'fait son propre materiel.',
            implode(', ', $muettes),
        )];
    }

    /**
     * Ce que la fiche permet de CALCULER : modificateurs, sauvegardes,
     * competences, perception passive. Jamais ecrit en base, sinon chaque
     * point de caracteristique gagne ferait diverger la copie de sa source.
     *
     * @param  array<string, mixed>  $fiche
     * @return array<string, mixed>
     */
    public function ficheEnrichie(array $fiche): array
    {
        return [...$fiche, 'deduit' => FicheDnd5e::deduit($fiche)];
    }

    /**
     * @return array<string, mixed>
     */
    public function glossaire(): array
    {
        return GlossaireDnd5e::pourLaFiche();
    }

    /**
     * La progression se fait par paliers d'histoire, pas a l'experience
     * comptee : decision actee, et c'est l'option du document. Encore
     * faut-il que quelqu'un y pense, et le MJ n'y pensait jamais.
     */
    public function rappelDEtape(): ?string
    {
        return 'Une scene vient de s\'achever. Demande-toi si elle a conclu '
            .'une etape de l\'histoire : un objectif atteint, un adversaire '
            .'majeur abattu, un chapitre ferme. Si oui, et seulement si oui, '
            .'fais monter la table d\'un niveau par '
            .'`modifications_personnages.niveau`, en l\'annoncant dans ta '
            .'narration. Sinon, n\'en fais rien et ne dis rien : ce jeu ne '
            .'compte aucune experience, c\'est l\'histoire qui fait monter.';
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @return array<string, array{titre: string, texte: string, section: string}>
     */
    public function noticesDeFiche(array $fiche, int $rulesetId): array
    {
        return $this->notices->pour($fiche, $rulesetId);
    }

    /**
     * Rien a redresser ici, et c'est une difference de FOND entre les deux
     * jeux. Le SRD a un vrai catalogue d'objets, entree par entree, avec
     * ses degats et ses proprietes : la fiche s'y rattache par le nom, et
     * c'est l'infobulle qui va chercher les chiffres au lieu de les
     * recopier. La Terre du Milieu, elle, ne donne que des classes, donc
     * des chiffres a imposer.
     *
     * @param  array<int, mixed>  $inventaire
     * @param  array<int, string>  $corrections
     * @return array<int, mixed>
     */
    public function normaliserLInventaire(array $inventaire, array &$corrections): array
    {
        // Pas de table de solidite en D&D (les chiffres vivent au pack),
        // mais le meme redressement de forme qu'a la creation : un objet
        // ramasse en jeu sous la cle `objet` deviendrait muet partout.
        return FicheDnd5e::redresserLesObjets($inventaire);
    }

    public function prochainPalier(int $niveau): int
    {
        // Au niveau 20 il n'y a plus de palier suivant : on rend le dernier
        // plutot que null, pour que l'ecran affiche une barre pleine au lieu
        // d'un vide.
        return FicheDnd5e::PALIERS_XP[min(FicheDnd5e::NIVEAU_MAX, max(1, $niveau) + 1)];
    }

    /**
     * @return array<int, string>
     */
    public function caracteristiques(): array
    {
        return FicheDnd5e::CARACTERISTIQUES;
    }

    /*
    |---------------------------------------------------------------------
    | Phase C : le tour (lots C4 et C6)
    |---------------------------------------------------------------------
    */

    /**
     * @param  array<string, mixed>  $fiche
     */
    public function ligneDEtat(string $nom, array $fiche): string
    {
        return $this->tour->ligneDEtat($nom, $fiche);
    }

    /**
     * @return array<string, mixed>
     */
    public function champsDeJet(): array
    {
        return [
            'competence' => [
                'type' => 'string',
                'description' => 'Pour le test d\'un PERSONNAGE : le nom de la '
                    .'competence, en minuscules sans accent (athletisme, discretion, '
                    .'perception, tromperie...). Donne aussi `personnage`, et NE '
                    .'calcule PAS le modificateur : le serveur le lit sur la fiche, '
                    .'maitrise et expertise comprises.',
            ],
            'sauvegarde' => [
                'type' => 'string',
                'description' => 'Pour un jet de sauvegarde : la caracteristique, en '
                    .'minuscules sans accent (force, dexterite, constitution, '
                    .'intelligence, sagesse, charisme). Avec `personnage`.',
            ],
            'caracteristique' => [
                'type' => 'string',
                'description' => 'Pour un test de caracteristique brut, sans '
                    .'competence. Avec `personnage`.',
            ],
            'avantage' => [
                'type' => 'string',
                'enum' => ['avantage', 'desavantage'],
                'description' => 'Le serveur lance 2d20 et garde le bon de. A poser '
                    .'des que la situation le donne : Discretion en armure '
                    .'intermediaire bruyante ou lourde, attaque sur une cible a '
                    .'terre, aide d\'un allie...',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $demande
     * @return array{expression: string, detail: string}|array{erreur: string}|null
     */
    public function composerUnJet(array $fiche, array $demande): ?array
    {
        $competence = FicheDnd5e::normaliserLeNom((string) ($demande['competence'] ?? ''));
        $sauvegarde = FicheDnd5e::normaliserLeNom((string) ($demande['sauvegarde'] ?? ''));
        $caracteristique = FicheDnd5e::normaliserLeNom((string) ($demande['caracteristique'] ?? ''));

        if ($competence === '' && $sauvegarde === '' && $caracteristique === '') {
            return null;
        }

        $deduit = FicheDnd5e::deduit($fiche);

        if ($competence !== '') {
            if (! isset(FicheDnd5e::COMPETENCES[$competence])) {
                return ['erreur' => "Competence inconnue : « {$competence} ». Celles du "
                    .'document : '.implode(', ', array_keys(FicheDnd5e::COMPETENCES)).'.'];
            }

            $modificateur = (int) $deduit['competences'][$competence];
            $detail = $this->detailDeCompetence($fiche, $deduit, $competence, $modificateur);
        } elseif ($sauvegarde !== '') {
            if (! in_array($sauvegarde, FicheDnd5e::CARACTERISTIQUES, true)) {
                return ['erreur' => "Sauvegarde inconnue : « {$sauvegarde} ». Les six : "
                    .implode(', ', FicheDnd5e::CARACTERISTIQUES).'.'];
            }

            $modificateur = (int) $deduit['sauvegardes'][$sauvegarde];
            $maitrisee = in_array($sauvegarde, array_map('strval', (array) data_get($fiche, 'maitrises.sauvegardes', [])), true);
            $detail = sprintf(
                'sauvegarde de %s %+d%s',
                FicheDnd5e::LIBELLES[$sauvegarde],
                $modificateur,
                $maitrisee ? ' (maitrisee)' : '',
            );
        } else {
            if (! in_array($caracteristique, FicheDnd5e::CARACTERISTIQUES, true)) {
                return ['erreur' => "Caracteristique inconnue : « {$caracteristique} »."];
            }

            $modificateur = (int) $deduit['modificateurs'][$caracteristique];
            $detail = sprintf('test de %s %+d', FicheDnd5e::LIBELLES[$caracteristique], $modificateur);
        }

        $des = match ((string) ($demande['avantage'] ?? '')) {
            'avantage' => '2d20kh1',
            'desavantage' => '2d20kl1',
            default => '1d20',
        };

        if (($demande['avantage'] ?? '') !== '') {
            $detail .= ', '.$demande['avantage'];
        }

        return [
            'expression' => $modificateur === 0 ? $des : $des.sprintf('%+d', $modificateur),
            'detail' => $detail,
        ];
    }

    /**
     * D'ou vient ce modificateur : le joueur doit pouvoir le verifier
     * comme il verifie un de.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $deduit
     */
    private function detailDeCompetence(array $fiche, array $deduit, string $competence, int $modificateur): string
    {
        $carac = FicheDnd5e::COMPETENCES[$competence];
        $morceaux = [sprintf('%s %+d', FicheDnd5e::ABREVIATIONS[$carac], (int) $deduit['modificateurs'][$carac])];

        $maitrisees = array_map('strval', (array) data_get($fiche, 'maitrises.competences', []));
        $expertises = array_map('strval', (array) data_get($fiche, 'maitrises.expertises', []));

        if (in_array($competence, $expertises, true)) {
            $morceaux[] = sprintf('expertise %+d', 2 * (int) $deduit['bonus_maitrise']);
        } elseif (in_array($competence, $maitrisees, true)) {
            $morceaux[] = sprintf('maitrise %+d', (int) $deduit['bonus_maitrise']);
        }

        return sprintf(
            '%s %+d : %s',
            FicheDnd5e::LIBELLES[$competence],
            $modificateur,
            implode(', ', $morceaux),
        );
    }

    /**
     * Les conventions de des de D&D, et elles sont ecrites DES MAINTENANT.
     *
     * Elles ne dependent d'aucun moteur : ce sont celles du document, et
     * elles different de la Terre du Milieu sur les trois points. Une
     * difficulte annoncee a 30 dans une partie de D&D serait impossible a
     * atteindre, et le MJ l'annonce AVANT le jet : personne ne verrait
     * l'erreur, elle serait simplement jouee.
     *
     * @return array{expression: string, difficulte: string, critiques: string}
     */
    public function conventionsDeDes(): array
    {
        return [
            'expression' => 'Par exemple « 1d20+5 », « 1d8+3 », « 8d6 ». '
                .'AVANTAGE : « 2d20kh1+5 » (on garde le plus haut). '
                .'DESAVANTAGE : « 2d20kl1+5 » (on garde le plus bas). '
                .'Caracteristiques a la creation : « 4d6dl1 » (on retire le '
                .'moindre). Le modificateur comprend le bonus de '
                .'caracteristique et, si la maitrise s\'applique, le bonus '
                .'de maitrise.',
            'difficulte' => 'Degre de difficulte (DD) : 5 tres facile, '
                .'10 facile, 15 moyen, 20 difficile, 25 tres difficile, '
                .'30 quasi impossible. Pour une attaque, la difficulte est '
                .'la CA de la cible. A omettre pour un jet de degats ou de '
                .'soins.',
            'critiques' => 'Un 20 naturel touche toujours et double les des '
                .'de degats ; un 1 naturel rate toujours. Avec avantage ou '
                .'desavantage, c\'est le de GARDE qui decide.',
        ];
    }

    /**
     * @param  array<string, mixed>  $fiche
     */
    public function presentation(array $fiche): string
    {
        $race = trim((string) ($fiche['race'] ?? ''));
        $sousRace = trim((string) ($fiche['sous_race'] ?? ''));

        return trim(sprintf(
            '%s%s %s niveau %d',
            $race,
            $sousRace === '' ? '' : " ({$sousRace})",
            (string) ($fiche['classe'] ?? ''),
            max(1, (int) ($fiche['niveau'] ?? 1)),
        ));
    }

    /**
     * L'alignement tient lieu de RANG : D&D n'a pas de statut social, et
     * c'est ce qui situe un personnage pour qui lira la Chronique. L'epoque
     * n'existe pas non plus dans ce document, et rien ne sert de l'inventer.
     *
     * @param  array<string, mixed>  $fiche
     * @return array{people: ?string, era: ?string, rank: ?string}
     */
    public function identiteDeChronique(array $fiche): array
    {
        $race = trim((string) ($fiche['race'] ?? ''));
        $classe = trim((string) ($fiche['classe'] ?? ''));

        return [
            'people' => $race === '' ? null : $race,
            'era' => null,
            'rank' => $classe === '' ? ($fiche['alignement'] ?? null) : $classe,
        ];
    }

    /**
     * Ce que le MJ doit savoir pour composer une fiche de D&D.
     *
     * Les memes principes que l'autre jeu, et des mots entierement
     * differents : une race et une classe, pas un peuple et un role ; des
     * pieces d'or, pas des pieces d'argent ; un de de vie, pas une
     * Endurance.
     */
    public function consignesDeCreation(): string
    {
        return <<<'TXT'
        ### Les points sont deja tires

        Le serveur a lance six fois 4d6 en retirant le plus faible, et la
        somme de ces jets fait le CAPITAL du personnage. Le brief te dit
        lequel des deux cas s'applique :

        - les caracteristiques sont DEJA PLACEES par le joueur : tu les
          recopies telles quelles, sans en bouger une seule, meme si sa
          repartition te semble malavisee, c'est son personnage ;
        - ou le brief donne un capital : tu COMPOSES toi-meme six valeurs,
          de 3 a 18 chacune, dont la somme fait EXACTEMENT le capital. Les
          jets listes dans le brief ne sont que l'origine de cette somme :
          NE LES RECOPIE PAS, ni dans leur ordre ni dans un autre. Construis
          un profil qui raconte le personnage : sa caracteristique de classe
          au plus haut que le capital permet, une ou deux valeurs solides
          sur ce qui soutient son concept, et au moins une vraie faiblesse,
          un heros sans defaut est un personnage sans histoire.

        Il n'existe pas de relance : tu n'ajoutes ni ne retires aucun
        point.

        N'applique pas toi-meme le bonus de race : le serveur s'en charge
        apres ta repartition. Rends les valeurs AVANT bonus de race.

        Ne calcule ni les points de vie, ni la classe d'armure, ni les
        modificateurs, ni le bonus de maitrise, ni le degre de difficulte
        des sorts : ils decoulent des caracteristiques et du niveau, et le
        serveur les etablit.

        ### Ce que tu decides, toi

        Le nom, l'historique, l'alignement s'il n'a pas ete choisi, les
        maitrises de competences accordees par la classe et l'historique, les
        aptitudes de niveau 1, les sorts si la classe en lance, et
        l'equipement de depart de la classe.

        Donne le `de_de_vie` de la classe (6, 8, 10 ou 12) : le serveur en
        deduit les points de vie. Si le personnage porte une armure, decris-la
        dans `armure` avec sa CA de base et son plafond de Dexterite, et le
        serveur calcule la classe d'armure.

        Pour les maitrises de sauvegarde, donne les deux caracteristiques de
        la classe, en minuscules et sans accent : « force », « dexterite »,
        « constitution », « intelligence », « sagesse », « charisme ». Meme
        regle pour les competences : « athletisme », « discretion »,
        « tromperie ».

        Pour chaque aptitude, donne son NOM et son ADRESSE dans les regles
        (par exemple « Aptitude de classe/barbarian-rage »), jamais son
        texte : le serveur sait aller le chercher, et le recopier ferait
        payer deux fois la meme chose.

        Le NOM doit etre celui du pack, a la lettre. C'est par lui que la
        fiche du joueur retrouve l'explication a afficher au survol, et un
        nom approchant ne retrouve rien : le joueur doit alors demander au
        MJ ce que fait sa propre aptitude, ce qui coute un tour et des
        tokens pour une phrase deja ecrite. Dans le doute sur l'ADRESSE,
        donne le nom seul plutot qu'une adresse inventee.

        Une aptitude de race, de sous-classe ou de patron n'a souvent PAS
        d'entree a elle : elle vit dans l'entree qui la contient. Donne
        alors l'adresse du CONTENANT, « Race/dwarf » pour « Vision dans le
        noir », « Sous-classe/fiend » pour « Benediction du Tenebreux » :
        le serveur sait en extraire le paragraphe qui porte le nom exact.

        CERTAINES APTITUDES DEMANDENT UN CHOIX : le type d'ennemi jure du
        rodeur, son environnement privilegie, le style de combat du
        guerrier, le domaine du clerc. Quand le joueur ne l'a pas dit,
        c'est toi qui tranches, en cohérence avec son concept, et tu poses
        le choix dans la `note` de l'aptitude (« Ennemi jure (1 ennemi) »,
        note : « morts-vivants »). Puis tu LISTES ces choix dans
        `message_au_joueur`, en invitant le joueur a les changer s'ils ne
        lui conviennent pas : il peut te repondre, et tu reprendras la
        fiche.

        MEME REGLE POUR LES COMPETENCES : celles que le joueur a choisies
        s'imposent, et s'il n'en a pas choisi assez, tu COMPLETES au nombre
        que sa classe accorde, dans la liste de sa classe, en coherence
        avec son concept. Dis dans `message_au_joueur` lesquelles tu as
        ajoutees.

        MEME REGLE POUR L'EQUIPEMENT. « Vetements courants » et « Sac
        d'explorateur de donjon » ne retrouvent rien, quand le pack ecrit
        « Vetements communs » et « Paquetage d'explorateur de donjon » :
        deux objets de depart sans explication pour un synonyme. Et nomme
        l'objet ENTIER, tel que le pack l'ecrit : « Carreaux d'arbalete »,
        pas « Carreaux » ; « Plume a ecrire », pas « Plume ». Un raccourci
        ne retrouve rien non plus.

        Le pack porte un CATALOGUE complet : armes, armures, equipement,
        outils, montures, objets magiques. Sers-t'en d'abord, et nomme a la
        lettre ce que tu y prends. Tu gardes toute liberte d'inventer ce
        que l'aventure demande, mais appuie l'invention sur ce qui existe :
        une lame de garde des mines se chiffre comme l'arme du catalogue
        dont elle est proche, et herite de son de de degats et de ses
        proprietes. Un objet invente qui ne ressemble a rien oblige la
        table a te demander ce qu'il fait, chaque fois qu'elle s'en sert.

        Et tout objet SANS ENTREE au pack, qu'il soit invente ou
        simplement absent du SRD, un focaliseur arcanique par exemple,
        doit porter une `note` courte disant ce qu'il est, ce qu'il
        permet, et son prix s'il a une valeur. Le serveur REFUSE une
        fiche dont un objet ou une aptitude ne resout aucune entree et ne
        porte aucune note : la ligne serait muette au survol.

        MEME REGLE POUR LES SORTS, en plus stricte : tu n'en inventes
        aucun. Un sort est un paquet de regles chiffrees, portee, des,
        duree, concentration, qu'un nom invente n'a pas : le joueur
        survole un nom muet, et toi-meme n'as aucune regle a appliquer au
        premier lancer. Choisis les sorts mineurs et prepares DANS le
        pack, qui porte tous ceux du SRD, et nomme-les a la lettre :
        « Decharge occulte », pas « Explosion du pacte ». Attention, le
        SRD ne porte PAS tous les sorts du jeu : si celui que tu voulais
        n'y est pas, « Malefice » par exemple, prends-en un du pack a
        l'effet proche au lieu d'ecrire un nom que le pack ignore.

        ### Ce que le joueur a repondu

        Le brief liste ses reponses, et CES REPONSES S'IMPOSENT. Tu les
        completes, tu ne les contredis pas : un joueur qui a demande un Nain
        guerrier ne doit pas recevoir un Halfelin roublard. Quand le brief
        donne la race et la classe, elles ont deja ete verifiees contre le
        document : tu n'as pas a les refuser, et le serveur appliquera
        lui-meme le bonus de race.

        Ce qu'il te DELEGUE est marque « AU CHOIX DU MJ », et la race comme
        la classe peuvent en etre : un brief presque vide est un mandat
        entier, « cree-moi un personnage ». Compose alors un personnage
        coherent, race et classe prises DANS le document, et ANNONCE tes
        choix dans `message_au_joueur` : le joueur doit decouvrir qui il
        incarne sans avoir a deplier sa fiche, et pouvoir te repondre si le
        personnage ne lui ressemble pas.

        S'il n'a pas donne de nom, propose-en un adapte a sa race.

        ### Quand une reponse ne tient pas

        Ce que le joueur a laisse vide, tu le tranches. S'il a demande un
        historique ou un detail que ce document ne couvre pas, tu tranches au
        plus proche, puis tu le DIS dans `message_au_joueur`, en proposant une
        alternative. Il pourra te repondre et tu reprendras la fiche.
        TXT;
    }

    /**
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     */
    public function briefDeCreation(array $tirage, array $reponses): string
    {
        $libelles = [
            'race' => 'Race',
            'sous_race' => 'Sous-race',
            'classe' => 'Classe',
            'genre' => 'Genre (ce choix s\'impose : nom, description et recit suivent)',
            'historique' => 'Historique',
            'alignement' => 'Alignement',
            'nom' => 'Nom voulu',
            'motivation' => 'Motivation',
            'ambiance' => 'Ambiance souhaitee',
            // Les choix de classe du joueur : ils s'imposent au MJ comme la
            // race, et il les reporte dans la note de l'aptitude concernee.
            'ennemi_jure' => 'Ennemi jure choisi par le joueur',
            'terrain' => 'Terrain d\'Explorateur-ne choisi par le joueur',
            'style_de_combat' => 'Style de combat choisi par le joueur',
            'ancetre_draconique' => 'Ancetre draconique choisi par le joueur',
            // Le choix de la race (« une langue supplementaire de votre
            // choix ») : il s'impose au MJ, qui le reporte dans `langues`.
            'langue_supplementaire' => 'Langue supplementaire choisie par le joueur (mets-la dans `langues`)',
            'description' => 'En quelques mots',
            'precisions' => 'Precisions demandees apres relecture',
        ];

        $lignes = [];

        foreach ($libelles as $champ => $libelle) {
            $valeur = trim((string) ($reponses[$champ] ?? ''));

            if ($valeur !== '') {
                $lignes[] = $libelle.' : '.$valeur;
            }
        }

        // La race ou la classe non repondues sont DELEGUEES, et le brief le
        // dit en toutes lettres : une ligne absente se lit comme un oubli,
        // une ligne « AU CHOIX DU MJ » se lit comme un mandat.
        if (trim((string) ($reponses['race'] ?? '')) === '') {
            $lignes[] = 'Race : AU CHOIX DU MJ. Prends-la parmi les neuf du '
                .'document, sous-race comprise s\'il y a lieu : le serveur '
                .'refuse toute race hors SRD, et appliquera lui-meme son bonus.';
        }

        if (trim((string) ($reponses['classe'] ?? '')) === '') {
            $lignes[] = 'Classe : AU CHOIX DU MJ, parmi les douze du document, '
                .'avec le de de vie et les sauvegardes de cette classe. '
                .'Choisis aussi ses competences de depart, en nombre exact.';
        }

        if (trim((string) ($reponses['genre'] ?? '')) === '') {
            $lignes[] = 'Genre : AU CHOIX DU MJ, homme ou femme. Annonce-le '
                .'au joueur avec le reste.';
        }

        // Les competences choisies, en libelles lisibles : elles s'imposent
        // au MJ, le serveur les ecrira telles quelles dans la fiche.
        $competences = array_values(array_filter(array_map(
            static fn (mixed $c): string => FicheDnd5e::LIBELLES[(string) $c] ?? (string) $c,
            (array) ($reponses['competences'] ?? []),
        )));

        if ($competences !== []) {
            $lignes[] = 'Competences maitrisees, choisies par le joueur : '
                .implode(', ', $competences);
        }

        if ($lignes !== [] && ! isset($reponses['nom'])) {
            $lignes[] = 'Nom voulu : aucun, propose-en un adapte a sa race.';
        }

        // L'en-tete est rendu MEME sans reponse structuree : les points
        // tires sont ce que l'IA ne doit en aucun cas inventer.
        $valeurs = array_map('intval', (array) data_get($tirage, 'valeurs', []));
        $capital = array_sum($valeurs);
        $placees = array_map('intval', (array) ($reponses['repartition'] ?? []));

        if ($placees !== []) {
            $detail = implode(', ', array_map(
                static fn (string $carac, int $v): string => "{$carac} {$v}",
                array_keys($placees),
                array_values($placees),
            ));

            $entete = 'Caracteristiques DEJA PLACEES par le joueur, a recopier '
                ."telles quelles, bonus de race NON inclus : {$detail}";
        } else {
            // Le detail des jets reste a l'ecran du joueur, mais il ne
            // part PAS au MJ : le lui montrer l'invitait a recopier les
            // six valeurs telles quelles au lieu de composer un profil
            // depuis le capital, et c'est exactement ce qu'il faisait.
            $entete = 'Le joueur te delegue la repartition. Capital tire par le '
                .'serveur : '.$capital.' points, somme de six 4d6 dont on retire '
                .'le moindre. Compose six valeurs de '
                .CreationDnd5e::REPARTITION_MIN.' a '.CreationDnd5e::REPARTITION_MAX
                ." chacune, somme faisant exactement {$capital}, selon le concept "
                .'du personnage';
        }

        $classe = (array) data_get($tirage, 'classe', []);

        if (($classe['de'] ?? null) !== null) {
            $sauvegardes = implode(', ', (array) ($classe['sauvegardes'] ?? []));
            $entete .= "\nDe de vie de la classe : d{$classe['de']}"
                .($sauvegardes === '' ? '' : " · sauvegardes maitrisees : {$sauvegardes}");
        }

        $bonus = CreationDnd5e::bonusLisible((array) data_get($tirage, 'bonus_race', []));

        if ($bonus !== null) {
            $entete .= "\nBonus de race, deja fige, applique par le serveur : {$bonus}";
        }

        return $lignes === [] ? $entete : $entete."\n\n".implode("\n", $lignes);
    }

    /**
     * Ce que ce personnage possede deja : ses aptitudes et ses sorts.
     *
     * Les sorts MINEURS entrent comme les autres : ils se lancent a volonte,
     * donc plus souvent que tout le reste, et seraient la premiere chose
     * consultee a chaque round.
     *
     * @param  array<string, mixed>  $fiche
     * @return array<int, string>
     */
    public function acquisAConsulter(array $fiche): array
    {
        $adresses = [];

        foreach ((array) data_get($fiche, 'aptitudes', []) as $aptitude) {
            $source = trim((string) (is_array($aptitude) ? ($aptitude['source'] ?? '') : ''));

            if ($source !== '') {
                $adresses[] = $source;
            }
        }

        foreach (['mineurs', 'prepares'] as $rubrique) {
            foreach ((array) data_get($fiche, "sorts.{$rubrique}", []) as $sort) {
                $nom = trim((string) $sort);

                if ($nom !== '') {
                    // Le MJ ecrit « Boule de feu » ; l'adresse se devine a
                    // partir du nom, et le moteur retombe sur la recherche
                    // par nom quand la cle ne tombe pas juste.
                    $adresses[] = 'Sort/'.$nom;
                }
            }
        }

        return array_values(array_unique($adresses));
    }

    public function champMonetaire(): ?string
    {
        return 'argent_po';
    }

    /**
     * @return array<string, mixed>
     */
    public function champsDeCloture(): array
    {
        return $this->tour->champsDeCloture();
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @return array{0: array<string, mixed>, 1: array<int, string>}
     */
    public function appliquerAuPersonnage(array $fiche, array $declare): array
    {
        return $this->tour->appliquer($fiche, $declare);
    }

    /**
     * @param  array<string, mixed>  $fiche
     */
    public function destinImpose(array $fiche, CharacterStatus $declare): ?CharacterStatus
    {
        return $this->tour->destinImpose($fiche, $declare);
    }
}
