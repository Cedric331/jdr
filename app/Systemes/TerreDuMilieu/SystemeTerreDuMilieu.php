<?php

declare(strict_types=1);

namespace App\Systemes\TerreDuMilieu;

use App\Enums\CharacterStatus;
use App\Systemes\Contrat\SystemeDeJeu;

/**
 * Le jeu d'origine : la Terre du Milieu, telle que `docs/regles.md` la fixe.
 *
 * Cette classe ne REDIT aucune regle : elle les rassemble. Tout ce qui
 * chiffre vit dans ses voisines, `SheetSchema`, `SheetGlossaire` et
 * `CompactLineBuilder`, testees pour elles-memes depuis le debut. Les
 * laisser entieres pendant le demenagement evitait la seule erreur qui
 * comptait vraiment : recopier une regle en la deplacant.
 *
 * Ce qui vit desormais ICI et nulle part ailleurs, ce sont les regles qui
 * etaient DISPERSEES dans le moteur : les champs que ce jeu ajoute a
 * `cloturer_tour`, ce que le serveur en fait, et les destins qu'une fiche
 * impose quoi qu'ait declare le MJ. Rien ne disait qu'elles etaient propres
 * a un jeu, et un second systeme en aurait herite sans que personne le
 * veuille.
 */
class SystemeTerreDuMilieu implements SystemeDeJeu
{
    public function __construct(
        private readonly SheetSchema $schema,
        private readonly CompactLineBuilder $ligne,
    ) {}

    public function cle(): string
    {
        return 'terre-du-milieu';
    }

    public function nom(): string
    {
        return 'Terre du Milieu';
    }

    public function exempleDUnivers(): string
    {
        return 'Troisième Âge, environs de Bree. Ton sombre et réaliste, '
            .'peu de merveilleux.';
    }

    /*
    |---------------------------------------------------------------------
    | Creation du personnage
    |---------------------------------------------------------------------
    */

    /**
     * Les sept questions de la section 2.1, avec leurs choix proposes.
     *
     * Le joueur peut toujours repondre autre chose : les regles disent
     * « choix proposes, reponse libre possible ». La liste oriente, elle
     * n'enferme pas.
     *
     * @return array<string, mixed>
     */
    public function questionsDeCreation(): array
    {
        return [
            'peuples' => array_map(
                fn (string $p): array => [
                    'nom' => $p,
                    'bonus' => $this->schema->bonusLisible($p),
                ],
                SheetSchema::PEUPLES,
            ),
            'lieux' => SheetSchema::LIEUX,
            'epoques' => SheetSchema::EPOQUES,
            'ambiances' => SheetSchema::AMBIANCES,
            // Groupes par multiplicateur : le role decide de la fortune de
            // depart, le joueur doit le voir en choisissant.
            'roles' => $this->schema->rolesParFortune(),
            // Les talents sont une liste d'EXEMPLES par domaine (section
            // 18) : le joueur en choisit deux. Les afficher en clair lui
            // evite de deviner ce que le document autorise.
            'talents' => SheetSchema::TALENTS_PAR_DOMAINE,
            // Les bornes d'age de chaque peuple (section 2). Sans elles, le
            // joueur propose un age au hasard et se le fait refuser, ce qui
            // est exactement ce qu'il faut eviter.
            'ages' => array_map(
                static fn (array $t, string $cle): array => [
                    'peuple' => $cle,
                    'majorite' => $t['majorite'],
                    'max' => $t['max'],
                    'venerable' => $t['venerable'],
                ],
                SheetSchema::AGES_PAR_PEUPLE,
                array_keys(SheetSchema::AGES_PAR_PEUPLE),
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function reglesDeCreation(): array
    {
        return [
            // Le peuple et le role sont les deux seules reponses qui ont un
            // effet CHIFFRE : bonus de caracteristiques et fortune de
            // depart. Avec le genre, ce sont aussi les trois choix qui
            // RESTENT au joueur et ne se deleguent pas (demande de Cedric,
            // 8 decembre 2026, qui revient sur la delegation totale du 6) :
            // ils disent qui l'on incarne. Tout le reste nourrit le recit
            // et se delegue ou se laisse vide.
            'peuple' => ['required', 'string', 'max:60'],
            'role' => ['required', 'string', 'max:60'],
            'genre' => ['required', 'in:homme,femme'],
            'origine' => ['nullable', 'string', 'max:120'],
            'epoque' => ['nullable', 'string', 'max:120'],
            'lieu_depart' => ['nullable', 'string', 'max:120'],
            'motivation' => ['nullable', 'string', 'max:120'],
            'ambiance' => ['nullable', 'string', 'max:120'],
            'nom' => ['nullable', 'string', 'max:60'],
            // L'age modifie les caracteristiques et la facon dont les
            // autres traitent le personnage (section 2) : c'est le
            // troisieme choix a effet chiffre, apres le peuple et le role.
            // Delegue, le MJ le choisit dans les bornes du peuple retenu,
            // et la fiche est refusee en boucle s'il en sort.
            'age' => ['nullable', 'integer', 'min:1', 'max:10000'],
            // Deux talents a la creation (section 18), +3 aux jets ou ils
            // s'appliquent. En choisir moins, c'est deleguer le reste : la
            // fiche sans ses deux talents est deja refusee au MJ en boucle.
            'talents' => ['nullable', 'array', 'max:'.SheetSchema::TALENTS_A_LA_CREATION],
            // nullable aussi : le formulaire envoie deux cases, et une case
            // laissee vide arrive en null, pas absente.
            'talents.*' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:1500'],
        ];
    }

    /**
     * « Un age au-dela du maximum de son peuple, ou en dessous de la
     * majorite, est refuse : le MJ l'explique en une phrase et demande un
     * autre age. » Le refuser avant l'appel evite de payer une fiche qui
     * sera rejetee.
     *
     * @param  array<string, mixed>  $reponses
     * @return array{champ: string, message: string}|null
     */
    public function refusDeCreation(array $reponses): ?array
    {
        $peuple = trim((string) ($reponses['peuple'] ?? ''));
        $age = (int) ($reponses['age'] ?? 0);

        // L'un et l'autre se deleguent, mais pas l'un sans l'autre dans ce
        // sens : un age sans peuple n'a pas de bornes a verifier, et le MJ
        // pourrait choisir un peuple que cet age tue ou n'atteint pas.
        if ($age > 0 && $peuple === '') {
            return ['champ' => 'age', 'message' => 'Un âge ne se vérifie qu\'avec son '
                .'peuple : choisissez le peuple, ou laissez les deux au maître du jeu.'];
        }

        if ($peuple === '' || $age <= 0) {
            return null;
        }

        $refus = $this->schema->refusDAge($peuple, $age);

        return $refus === null ? null : ['champ' => 'age', 'message' => $refus];
    }

    /**
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function tirageDeDepart(array $reponses): array
    {
        return $this->schema->tirageDeDepart((string) ($reponses['role'] ?? ''));
    }

    /**
     * Les memes six d20, mais la fortune suit le role repondu AUJOURD'HUI :
     * son multiplicateur en vient.
     *
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function tirageRejoue(array $tirage, array $reponses): array
    {
        return $this->schema->tirageAvecRole($tirage, (string) ($reponses['role'] ?? ''));
    }

    /**
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function tirageAffiche(array $tirage, array $reponses): array
    {
        return [
            'valeurs' => array_map('intval', (array) data_get($tirage, 'valeurs', [])),
            'fortune' => (int) data_get($tirage, 'fortune', 0),
            'fortuneBrute' => (int) data_get($tirage, 'jets.fortune_brute', 0),
            'multiplicateur' => (float) data_get($tirage, 'jets.multiplicateur', 1),
            // Le bonus du peuple retenu, pour que le joueur retrouve d'ou
            // viennent les points ajoutes a ses valeurs tirees.
            'bonusPeuple' => $this->schema->bonusLisible(
                (string) ($reponses['peuple'] ?? ''),
            ),
        ];
    }

    /**
     * Pas de repartition libre ici : la section 2 des regles place les six
     * d20 tels quels, et les regles ne se reinterpretent pas. Le jour ou
     * elles seront amendees, comme pour l'age, ce `null` sautera.
     */
    public function bornesDeRepartition(): ?array
    {
        return null;
    }

    /**
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function nettoyerLesReponses(array $reponses): array
    {
        $propres = [];

        foreach ([...SheetSchema::CHAMPS_DE_CREATION, 'description'] as $champ) {
            // Les talents sont une LISTE, pas une reponse libre : les passer
            // par le meme moule les reduirait a « Array ».
            if ($champ === 'talents') {
                $talents = array_values(array_filter(
                    array_map(
                        static fn (mixed $t): string => mb_substr(trim((string) $t), 0, 60),
                        (array) ($reponses['talents'] ?? []),
                    ),
                    static fn (string $t): bool => $t !== '',
                ));

                if ($talents !== []) {
                    $propres['talents'] = array_slice(
                        $talents, 0, SheetSchema::TALENTS_A_LA_CREATION,
                    );
                }

                continue;
            }

            $valeur = trim((string) ($reponses[$champ] ?? ''));

            if ($valeur !== '') {
                $propres[$champ] = mb_substr($valeur, 0, $champ === 'description' ? 1500 : 120);
            }
        }

        return $propres;
    }

    /*
    |---------------------------------------------------------------------
    | La fiche
    |---------------------------------------------------------------------
    */

    /**
     * @return array<string, mixed>
     */
    public function schemaDeFiche(): array
    {
        return $this->schema->schemaPourLIa();
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array{0: array<string, mixed>, 1: array<int, string>}
     */
    public function normaliser(array $fiche, array $tirage, array $reponses): array
    {
        $fortune = (int) data_get($tirage, 'fortune', 0);

        // Role delegue : la fortune suit le role que le MJ a choisi sur la
        // fiche. Le jet brut ne bouge pas, seul le multiplicateur du role
        // s'y applique, exactement comme si le joueur avait repondu ce
        // role-la. Sans cela, un personnage voulu « roi » par le MJ
        // garderait la bourse d'un vagabond.
        if (trim((string) ($reponses['role'] ?? '')) === '') {
            $brute = (int) data_get($tirage, 'jets.fortune_brute', 0);

            if ($brute > 0) {
                $fortune = (int) floor($brute * $this->schema->multiplicateurDeRole(
                    (string) ($fiche['role'] ?? ''),
                ));
            }
        }

        return $this->schema->normaliser(
            $fiche,
            // Les six valeurs telles que le serveur les a sorties : elles ne
            // changent jamais, et c'est sur elles que la repartition rendue
            // par l'IA est verifiee.
            array_map('intval', (array) data_get($tirage, 'valeurs', [])),
            $fortune,
        );
    }

    /**
     * Les deux talents de depart (section 18) sont la seule exigence que le
     * serveur ne sait pas corriger : quand le joueur les a repondus, ils
     * s'imposent et rien n'est a refuser ; quand il ne les a pas donnes,
     * c'est au MJ de les choisir, et une fiche qui n'en porte pas deux est
     * refusee pour qu'il corrige dans la meme boucle. Constate sur le banc
     * du 6 decembre 2026 : Opus comme Sonnet 5.5 rendaient des fiches sans
     * talents, et personne ne le voyait avant la premiere seance.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array<int, string>
     */
    public function refusDeFiche(array $fiche, array $tirage, array $reponses, int $rulesetId): array
    {
        return [
            ...$this->refusDeTalents($fiche, $reponses),
            ...$this->refusDAgeDelegue($fiche, $reponses),
            ...$this->refusDObjetsMuets($fiche),
        ];
    }

    /**
     * L'age DELEGUE doit tenir dans les bornes du peuple de la fiche : le
     * joueur n'a pas pu etre refuse a la saisie puisqu'il n'a rien saisi,
     * c'est donc la fiche du MJ qui se verifie, dans la meme boucle que les
     * talents. Repondu par le joueur, l'age a deja ete verifie avant
     * l'appel : rien a faire ici.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $reponses
     * @return array<int, string>
     */
    private function refusDAgeDelegue(array $fiche, array $reponses): array
    {
        if ((int) ($reponses['age'] ?? 0) > 0) {
            return [];
        }

        $age = (int) ($fiche['age'] ?? 0);
        $peuple = trim((string) ($fiche['peuple'] ?? ($reponses['peuple'] ?? '')));

        if ($age <= 0 || $peuple === '') {
            return [];
        }

        $refus = $this->schema->refusDAge($peuple, $age);

        return $refus === null ? [] : [
            'L\'age de la fiche ne tient pas : '.$refus
            .' Choisis un age dans les bornes du peuple retenu.',
        ];
    }

    /**
     * Ce jeu n'a pas de catalogue : la seule description d'un objet est la
     * note du MJ, et un objet sans note ni solidite n'a pas d'infobulle du
     * tout. Les armes et armures parlent par leurs chiffres de la
     * section 7 ; tout le reste doit porter sa note.
     *
     * @param  array<string, mixed>  $fiche
     * @return array<int, string>
     */
    private function refusDObjetsMuets(array $fiche): array
    {
        $muets = [];

        foreach ((array) ($fiche['inventaire'] ?? []) as $objet) {
            if (! is_array($objet)) {
                continue;
            }

            $nom = trim((string) ($objet['nom'] ?? ''));
            $note = trim((string) ($objet['note'] ?? ''));
            $chiffre = isset($objet['solidite']) || isset($objet['degats']) || isset($objet['protection']);

            if ($nom !== '' && $note === '' && ! $chiffre) {
                $muets[] = "« {$nom} »";
            }
        }

        if ($muets === []) {
            return [];
        }

        return [sprintf(
            'Ces objets n\'ont ni note ni chiffres de la section 7 : %s. Donne '
            .'a chacun une `note` courte disant ce que c\'est, a quoi il sert, '
            .'et son prix si l\'objet a une valeur : sans elle, la ligne reste '
            .'muette au survol de la fiche.',
            implode(', ', $muets),
        )];
    }

    /**
     * Pas de catalogue ici : un objet parle par sa note, ou par les
     * chiffres de la section 7 quand c'est une arme ou une armure.
     *
     * @param  array<string, mixed>|string  $objet
     */
    public function objetEstMuet(array|string $objet, int $rulesetId): bool
    {
        if (! is_array($objet)) {
            // Un nom nu, sans note ni chiffres : rien ne l'expliquera.
            return trim((string) $objet) !== '';
        }

        $note = trim((string) ($objet['note'] ?? ''));
        $chiffre = isset($objet['solidite']) || isset($objet['degats']) || isset($objet['protection']);

        return $note === '' && ! $chiffre;
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $reponses
     * @return array<int, string>
     */
    private function refusDeTalents(array $fiche, array $reponses): array
    {
        $duJoueur = array_filter(
            array_map('trim', array_map('strval', (array) ($reponses['talents'] ?? []))),
            static fn (string $t): bool => $t !== '',
        );

        if (count($duJoueur) >= SheetSchema::TALENTS_A_LA_CREATION) {
            return [];
        }

        $rendus = array_filter(
            array_map('trim', array_map('strval', (array) ($fiche['talents'] ?? []))),
            static fn (string $t): bool => $t !== '',
        );

        if (count($rendus) >= SheetSchema::TALENTS_A_LA_CREATION) {
            return [];
        }

        return [sprintf(
            'La fiche doit porter %d talents de depart (section 18 des regles, +3 '
            .'aux jets concernes). Le joueur n\'en a pas choisi : choisis-en %d, '
            .'coherents avec son role, et renvoie-les dans le champ `talents`.',
            SheetSchema::TALENTS_A_LA_CREATION,
            SheetSchema::TALENTS_A_LA_CREATION,
        )];
    }

    /**
     * La charge n'est JAMAIS ecrite en base : un total stocke deviendrait
     * faux au premier objet ramasse. Elle se deduit a chaque lecture.
     *
     * @param  array<string, mixed>  $fiche
     * @return array<string, mixed>
     */
    public function ficheEnrichie(array $fiche): array
    {
        return [...$fiche, 'charge' => SheetSchema::charge($fiche)];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * Aucune : les regles de ce jeu tiennent dans un seul document, ses
     * termes sont au glossaire, et ses objets portent la note du MJ.
     *
     * @param  array<string, mixed>  $fiche
     * @return array<string, array{titre: string, texte: string, section: string}>
     */
    public function noticesDeFiche(array $fiche, int $rulesetId): array
    {
        return [];
    }

    /**
     * La section 7 donne des CLASSES d'armes et d'armures, pas un
     * catalogue : le MJ compose le nom, le tableau fixe les chiffres.
     *
     * @param  array<int, mixed>  $inventaire
     * @param  array<int, string>  $corrections
     * @return array<int, mixed>
     */
    public function normaliserLInventaire(array $inventaire, array &$corrections): array
    {
        return SheetSchema::solidiserLEquipement($inventaire, $corrections);
    }

    /**
     * Rien : ici l'experience se compte (section 8), et les paliers
     * tombent d'eux-memes. Rappeler une montee « aux grandes etapes »
     * ferait monter une table en dehors de ses propres regles.
     */
    public function rappelDEtape(): ?string
    {
        return null;
    }

    public function glossaire(): array
    {
        return SheetGlossaire::pourLaFiche();
    }

    public function prochainPalier(int $niveau): int
    {
        return SheetGlossaire::prochainPalier($niveau);
    }

    /**
     * @return array<int, string>
     */
    public function caracteristiques(): array
    {
        return SheetSchema::CARACTERISTIQUES;
    }

    /*
    |---------------------------------------------------------------------
    | Le tour
    |---------------------------------------------------------------------
    */

    /**
     * @param  array<string, mixed>  $fiche
     */
    public function ligneDEtat(string $nom, array $fiche): string
    {
        return $this->ligne->construire($nom, $fiche);
    }

    /**
     * @return array<string, mixed>
     */
    public function champsDeJet(): array
    {
        return [
            'caracteristique' => [
                'type' => 'string',
                'description' => 'Pour le jet d\'un PERSONNAGE : la caracteristique '
                    .'(force, endurance, dexterite, intelligence, perception, '
                    .'charisme), avec `personnage`. Le serveur ajoute la valeur de '
                    .'la fiche, le talent, et les malus de blessure grave et de '
                    .'surcharge : NE les calcule PAS toi-meme.',
            ],
            'talent' => [
                'type' => 'string',
                'description' => 'Le talent de la fiche qui s\'applique au jet, '
                    .'s\'il y en a un : il vaut +3.',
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
        $caracteristique = mb_strtolower(trim((string) ($demande['caracteristique'] ?? '')));
        $talent = trim((string) ($demande['talent'] ?? ''));

        if ($caracteristique === '' && $talent === '') {
            return null;
        }

        if (! in_array($caracteristique, SheetSchema::CARACTERISTIQUES, true)) {
            return ['erreur' => $caracteristique === ''
                ? 'Un talent ne se lance pas seul : donne aussi la caracteristique.'
                : "Caracteristique inconnue : « {$caracteristique} ». Les six : "
                    .implode(', ', SheetSchema::CARACTERISTIQUES).'.'];
        }

        $valeur = (int) data_get($fiche, "caracteristiques.{$caracteristique}", 0);
        $morceaux = [sprintf('%s %+d', ucfirst($caracteristique), $valeur)];
        $modificateur = $valeur;

        if ($talent !== '') {
            $connus = array_map(
                static fn (mixed $t): string => mb_strtolower(trim((string) $t)),
                (array) data_get($fiche, 'talents', []),
            );

            // Un talent qui n'est pas sur la fiche ne donne rien, et le dire
            // vaut mieux que l'ignorer : le MJ corrigera, ou le joueur verra
            // qu'on a tente de le bonifier a tort.
            if (! in_array(mb_strtolower($talent), $connus, true)) {
                return ['erreur' => "Le talent « {$talent} » n'est pas sur la fiche. "
                    .'Ses talents : '.(implode(', ', array_map('strval', (array) data_get($fiche, 'talents', []))) ?: 'aucun').'.'];
            }

            $modificateur += SheetSchema::BONUS_DE_TALENT;
            $morceaux[] = sprintf('talent %s %+d', $talent, SheetSchema::BONUS_DE_TALENT);
        }

        // Les deux malus que le MJ oublie, et que les regles imposent : la
        // blessure grave (section 5) et la surcharge (section 7) valent
        // chacune -3 a TOUS les jets. C'est precisement pour eux que la
        // composition existe.
        $pvMax = (int) data_get($fiche, 'pv.max', 0);

        if ($pvMax > 0 && (int) data_get($fiche, 'pv.actuels', $pvMax) <= intdiv($pvMax, 4)) {
            $modificateur -= 3;
            $morceaux[] = 'blesse -3';
        }

        if (SheetSchema::charge($fiche)['surcharge']) {
            $modificateur -= 3;
            $morceaux[] = 'surcharge -3';
        }

        return [
            'expression' => $modificateur === 0 ? '1d20' : '1d20'.sprintf('%+d', $modificateur),
            'detail' => sprintf('%+d : %s', $modificateur, implode(', ', $morceaux)),
        ];
    }

    /**
     * @return array{expression: string, difficulte: string, critiques: string}
     */
    public function conventionsDeDes(): array
    {
        return [
            'expression' => 'Par exemple « 1d20+7 », « 2d6 », « 1d100 », '
                .'« 1d10+3 ». Le modificateur comprend la caracteristique et '
                .'les bonus de situation.',
            'difficulte' => 'Total a atteindre : 20 facile, 25 moyenne, '
                .'30 difficile, 35 heroique. A omettre pour un jet de degats, '
                .'de soins ou de quantite.',
            'critiques' => 'Un 20 naturel est une reussite critique, un '
                .'1 naturel un echec critique.',
        ];
    }

    /**
     * @param  array<string, mixed>  $fiche
     */
    public function presentation(array $fiche): string
    {
        return trim(sprintf(
            '%s %s de %s',
            (string) ($fiche['peuple'] ?? ''),
            (string) ($fiche['role'] ?? ''),
            (string) ($fiche['origine'] ?? 'nulle part'),
        ));
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @return array{people: ?string, era: ?string, rank: ?string}
     */
    public function identiteDeChronique(array $fiche): array
    {
        return [
            'people' => $fiche['peuple'] ?? null,
            'era' => $fiche['epoque'] ?? null,
            'rank' => $fiche['statut'] ?? null,
        ];
    }

    /**
     * Ce que le MJ doit savoir pour composer une fiche de la Terre du Milieu.
     *
     * Ce texte vient du moteur, ou il etait ecrit en dur. Il n'a pas change
     * d'un mot en changeant de maison : un demenagement ne corrige rien, il
     * deplace.
     */
    public function consignesDeCreation(): string
    {
        return <<<'TXT'
        ### Les valeurs sont deja tirees

        Le serveur a lance les six d20 et la fortune de depart. Ces nombres te
        sont donnes. Tu les REPARTIS entre les six caracteristiques selon le
        concept du joueur, la plus forte valeur sur ce qui definit le
        personnage, mais tu n'en changes aucun, tu n'en ajoutes aucun, tu
        n'en retires aucun. Il n'existe pas de relance.

        N'applique pas toi-meme les bonus de peuple : le serveur s'en charge
        apres ta repartition. Donne les six valeurs brutes, telles qu'elles
        ont ete tirees.

        Ne calcule ni les points de vie, ni la Defense, ni la fortune : ils
        decoulent des caracteristiques et le serveur les etablit.

        ### Ce que tu decides, toi

        Le nom, le peuple, l'origine, le role, le statut social, et
        l'equipement de depart. L'equipement suit le role et la fortune : un
        vagabond n'a pas de cotte de mailles. Donne une arme principale, une
        arme secondaire, une armure adaptee, des rations pour trois jours, et
        deux ou trois objets qui racontent quelque chose du personnage.

        Chaque objet porte un `nom` ; une arme porte ses `degats` (par exemple
        « 1d8 ») et sa `solidite`, une armure sa `protection` et sa
        `solidite`.

        ### Ce que le joueur a repondu

        Il a repondu aux questions de creation des regles : peuple, origine,
        epoque, lieu de depart, role, motivation, ambiance, age et deux
        talents. CES REPONSES S'IMPOSENT. Tu les completes, tu ne les
        contredis pas : un joueur qui a demande un Nain forgeron du Mont
        Solitaire ne doit pas recevoir un Hobbit.

        L'age, les talents, les langues de depart et la position sur la barre
        Ombre et Lumiere sont tenus par le SERVEUR, comme les six des : les
        effets de l'age sur les caracteristiques sont deja appliques, et tu
        n'as ni a les recalculer ni a les renvoyer. Tu en tiens compte dans
        ce que tu ecris : un Nain de 210 ans ne se presente pas comme un
        jeune homme, et ses deux talents transparaissent dans son
        equipement et dans son `resume`.

        Une seule exception : si les reponses du joueur ne donnent PAS ses
        deux talents, c'est a toi de les choisir, deux exactement, coherents
        avec son role (section 18), et de les renvoyer dans le champ
        `talents`. Un personnage sans ses deux talents de depart est une
        fiche incomplete.

        S'il n'a pas donne de nom, propose-en un adapte a son peuple et a sa
        langue, sindarin, rohirrique, khuzdul, Noir Parler.

        ### Quand une reponse ne tient pas

        Le joueur repond librement : il peut donner un peuple qui n'existe
        pas en Terre du Milieu, un lieu introuvable, une epoque incoherente
        avec le reste. Tu ne refuses pas pour autant, et tu ne fais pas non
        plus comme si de rien n'etait : tu tranches au plus proche de ce
        qu'il semblait vouloir, puis tu le DIS dans `message_au_joueur`, en
        proposant une alternative. Il pourra te repondre et tu reprendras la
        fiche.
        TXT;
    }

    /**
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     */
    public function briefDeCreation(array $tirage, array $reponses): string
    {
        $libelles = [
            'peuple' => 'Peuple',
            'genre' => 'Genre (ce choix s\'impose : nom, description et recit suivent)',
            'origine' => 'Origine',
            'epoque' => 'Epoque',
            'lieu_depart' => 'Lieu de depart',
            'role' => 'Role ou metier',
            'motivation' => 'Motivation',
            'ambiance' => 'Ambiance souhaitee',
            'nom' => 'Nom voulu',
            'age' => 'Age',
            'talents' => 'Deux talents choisis',
            'description' => 'En quelques mots',
            'precisions' => 'Precisions demandees apres relecture',
        ];

        $lignes = [];

        foreach ($libelles as $champ => $libelle) {
            $brut = $reponses[$champ] ?? '';
            $valeur = is_array($brut)
                ? implode(', ', array_map('strval', $brut))
                : trim((string) $brut);

            if ($valeur !== '') {
                $lignes[] = $libelle.' : '.$valeur;
            }
        }

        // Ce qui n'est pas repondu est DELEGUE, et le brief le dit en
        // toutes lettres : une ligne absente se lit comme un oubli, une
        // ligne « AU CHOIX DU MJ » se lit comme un mandat.
        $peupleDelegue = trim((string) ($reponses['peuple'] ?? '')) === '';
        $roleDelegue = trim((string) ($reponses['role'] ?? '')) === '';

        if ($peupleDelegue) {
            $lignes[] = 'Peuple : AU CHOIX DU MJ, parmi ceux des regles. Le '
                .'serveur appliquera lui-meme ses bonus, et l\'age devra '
                .'tenir dans ses bornes. Annonce ton choix au joueur.';
        }

        if ($roleDelegue) {
            $lignes[] = 'Role ou metier : AU CHOIX DU MJ. La fortune de '
                .'depart suivra le role choisi : le serveur la recalcule.';
        }

        if ((int) ($reponses['age'] ?? 0) <= 0) {
            $lignes[] = 'Age : AU CHOIX DU MJ, dans les bornes du peuple '
                .'retenu (section 2 des regles).';
        }

        if (trim((string) ($reponses['genre'] ?? '')) === '') {
            $lignes[] = 'Genre : AU CHOIX DU MJ, homme ou femme. Annonce-le '
                .'au joueur avec le reste.';
        }

        if ($lignes !== [] && ! isset($reponses['nom'])) {
            $lignes[] = 'Nom voulu : aucun, propose-en un adapte au peuple et '
                .'a sa langue.';
        }

        // L'en-tete est rendu MEME sans reponse structuree : les six des
        // sont ce que l'IA ne doit en aucun cas inventer, et une fiche
        // d'avant le formulaire guide y a droit comme les autres.
        $valeurs = implode(', ', array_map('intval', (array) data_get($tirage, 'valeurs', [])));
        $fortune = (int) data_get($tirage, 'fortune', 0);
        $brute = (int) data_get($tirage, 'jets.fortune_brute', 0);

        // Role delegue : la fortune affichee au brief serait celle du
        // multiplicateur ordinaire, et le MJ la recopierait. On donne le
        // jet brut et la regle, le serveur fera le compte.
        $ligneFortune = $roleDelegue && $brute > 0
            ? "Fortune de depart : jet brut de {$brute}, le serveur appliquera "
                .'le multiplicateur du role que tu choisiras'
            : "Fortune de depart, deja calculee : {$fortune} pieces d'argent";

        $entete = "Valeurs tirees par le serveur, a repartir sans les modifier : {$valeurs}\n"
            .$ligneFortune;

        return $lignes === [] ? $entete : $entete."\n\n".implode("\n", $lignes);
    }

    /**
     * Rien a recopier ici.
     *
     * Les talents de ce jeu tiennent en un mot (« Pistage », « Forge ») et
     * valent +3 aux jets ou ils s'appliquent : la fiche les porte deja en
     * entier, il n'y a pas de texte a aller chercher. Les langues et la
     * barre d'ame non plus. Ce qui serait recopie ne serait que du bruit
     * dans un prefixe deja paye.
     *
     * @param  array<string, mixed>  $fiche
     * @return array<int, string>
     */
    public function acquisAConsulter(array $fiche): array
    {
        return [];
    }

    public function champMonetaire(): ?string
    {
        return 'argent_pa';
    }

    /**
     * Ce que la Terre du Milieu ajoute a `cloturer_tour`.
     *
     * Sans cout : les definitions d'outils sont le premier bloc du prefixe
     * mis en cache, relu et jamais reecrit.
     *
     * @return array<string, mixed>
     */
    public function champsDeCloture(): array
    {
        return [
            // L'argent etait ecrit dans le moteur, en pieces d'ARGENT : un
            // jeu qui compte en pieces d'or n'avait alors aucun moyen de
            // noter ce que la table gagne.
            'argent_pa' => [
                'type' => 'integer',
                'description' => 'Nouveau total en pieces d\'argent.',
            ],
            'ombre_lumiere' => [
                'type' => 'integer',
                'description' => 'Deplacement sur la barre, de −3 a +3 selon '
                    .'l\'acte. N\'envoie ce champ que si l\'ame du personnage '
                    .'a bouge, et dis TOUJOURS pourquoi dans `raison` : le '
                    .'serveur l\'affiche au joueur. A −10 le personnage est '
                    .'perdu et passe au service de l\'Ennemi.',
            ],
            'talents_ajoutes' => [
                'type' => 'array',
                'description' => 'Talents acquis, un tous les deux niveaux et '
                    .'seulement s\'il a ete pratique ou etudie en jeu.',
                'items' => ['type' => 'string'],
            ],
            'langues_etudiees' => [
                'type' => 'array',
                'description' => 'Temps passe a apprendre une langue. Tu '
                    .'declares la METHODE et les semaines ; le serveur compte '
                    .'les points, franchit les paliers et annonce le niveau '
                    .'atteint. Ne tiens pas de total toi-meme.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'langue' => ['type' => 'string'],
                        'methode' => [
                            'type' => 'string',
                            'enum' => ['professeur', 'immersion', 'livres'],
                        ],
                        'semaines' => ['type' => 'integer'],
                    ],
                    'required' => ['langue', 'methode', 'semaines'],
                ],
            ],
        ];
    }

    /**
     * Le MJ declare, le serveur compte.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @return array{0: array<string, mixed>, 1: array<int, string>}
     */
    public function appliquerAuPersonnage(array $fiche, array $declare): array
    {
        $correctif = [];
        $refus = [];

        // L'argent etait applique par le moteur, en pieces d'argent. Il
        // revient ici : ce jeu compte en pa, un autre comptera en po, et le
        // moteur n'a pas a savoir lequel.
        if (array_key_exists('argent_pa', $declare)) {
            $argent = (int) $declare['argent_pa'];

            $argent < 0
                ? $refus[] = "argent_pa negatif ({$argent})."
                : $correctif['argent_pa'] = $argent;
        }

        $ombre = $this->deplacerLAme($fiche, $declare, $refus);

        if ($ombre !== null) {
            $correctif['ombre_lumiere'] = $ombre;
        }

        $talents = $this->ajouterDesTalents($fiche, $declare);

        if ($talents !== null) {
            $correctif['talents'] = $talents;
        }

        $langues = $this->etudierLesLangues($fiche, $declare, $refus);

        if ($langues !== null) {
            $correctif['langues'] = $langues;
        }

        return [$correctif, $refus];
    }

    /**
     * @param  array<string, mixed>  $fiche
     */
    public function destinImpose(array $fiche, CharacterStatus $declare): ?CharacterStatus
    {
        // Un personnage tombe a 0 PV est mort, definitivement (section 5) :
        // la regle ne depend pas de ce que le MJ a pense a renseigner.
        if ((int) data_get($fiche, 'pv.actuels', 1) <= 0) {
            return CharacterStatus::Mort;
        }

        // Meme raison au fond de la barre : « a −10, le personnage est perdu,
        // il devient un PNJ au service de l'Ennemi » (section 20). C'est une
        // fin sans retour, et elle ne doit pas dependre de la vigilance du
        // MJ plus que la mort n'en depend.
        // On ne « perd » que quelqu'un de vivant : un mort ne passe pas a
        // l'Ennemi, et un statut deja declare autrement a ses raisons.
        if ($declare === CharacterStatus::Vivant
            && (int) data_get($fiche, 'ombre_lumiere', 0) <= SheetSchema::OMBRE_MIN
        ) {
            return CharacterStatus::Perdu;
        }

        return null;
    }

    /**
     * La barre Ombre et Lumiere (section 20).
     *
     * Le MJ declare un deplacement de −3 a +3 ; le serveur tient le total
     * et le borne a ±10. Lui laisser le total l'obligerait a s'en souvenir
     * d'un tour sur l'autre et a le renvoyer, ce qui se paie en tokens de
     * SORTIE, les plus chers, pour un calcul qu'il fait mal.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @param  array<int, string>  $refus
     */
    private function deplacerLAme(array $fiche, array $declare, array &$refus): ?int
    {
        if (! array_key_exists('ombre_lumiere', $declare)) {
            return null;
        }

        $pas = (int) $declare['ombre_lumiere'];

        if ($pas < -3 || $pas > 3) {
            $refus[] = "Deplacement d'ame hors bornes ({$pas}, de −3 a +3).";

            return null;
        }

        if ($pas === 0) {
            return null;
        }

        $actuel = (int) data_get($fiche, 'ombre_lumiere', 0);

        return max(
            SheetSchema::OMBRE_MIN,
            min(SheetSchema::OMBRE_MAX, $actuel + $pas),
        );
    }

    /**
     * Les talents (section 18).
     *
     * Le MJ declare ce qu'il AJOUTE, le serveur tient la liste complete :
     * lui faire renvoyer la liste entiere a chaque tour se paierait en
     * sortie, et un oubli de sa part effacerait un talent acquis.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @return array<int, string>|null
     */
    private function ajouterDesTalents(array $fiche, array $declare): ?array
    {
        if (! isset($declare['talents_ajoutes']) || ! is_array($declare['talents_ajoutes'])) {
            return null;
        }

        $nouveaux = array_values(array_filter(
            array_map(static fn (mixed $t): string => trim((string) $t), $declare['talents_ajoutes']),
            static fn (string $t): bool => $t !== '',
        ));

        if ($nouveaux === []) {
            return null;
        }

        $anciens = array_map('strval', (array) data_get($fiche, 'talents', []));

        return array_values(array_unique([...$anciens, ...$nouveaux]));
    }

    /**
     * Les semaines d'etude (section 19).
     *
     * Rend la liste complete des langues, ou null si rien n'a bouge : le
     * diff ne doit porter que ce qui change, sinon chaque tour reecrirait
     * la meme liste et gonflerait l'historique des revisions.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @param  array<int, string>  $refus
     * @return array<int, array<string, mixed>>|null
     */
    private function etudierLesLangues(array $fiche, array $declare, array &$refus): ?array
    {
        if (! isset($declare['langues_etudiees']) || ! is_array($declare['langues_etudiees'])) {
            return null;
        }

        $etudes = $declare['langues_etudiees'];

        $langues = [];

        foreach ((array) ($fiche['langues'] ?? []) as $brute) {
            $langue = $this->schema->langueNormalisee($brute);

            if ($langue['nom'] !== '') {
                $langues[mb_strtolower($langue['nom'])] = $langue;
            }
        }

        $intelligence = (int) data_get($fiche, 'caracteristiques.intelligence', 0);
        $change = false;

        foreach ($etudes as $etude) {
            if (! is_array($etude)) {
                continue;
            }

            $nom = trim((string) ($etude['langue'] ?? ''));
            $methode = (string) ($etude['methode'] ?? '');
            $semaines = (int) ($etude['semaines'] ?? 0);

            if ($nom === '' || $semaines <= 0) {
                continue;
            }

            $gagnes = $this->schema->pointsDEtude($methode, $semaines, $intelligence);

            if ($gagnes === 0) {
                $refus[] = "Methode d'apprentissage inconnue : {$methode}.";

                continue;
            }

            $cle = mb_strtolower($nom);

            // Une langue qu'on commence n'existe pas encore sur la fiche :
            // elle y entre au niveau « aucun », avec ses premiers points.
            $langues[$cle] ??= ['nom' => $nom, 'niveau' => 'aucun', 'points' => 0];

            $langues[$cle]['points'] += $gagnes;
            $langues[$cle]['niveau'] = $this->schema->niveauDeLangue($langues[$cle]['points']);

            $change = true;
        }

        return $change ? array_values($langues) : null;
    }
}
