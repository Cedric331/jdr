<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Enums\CharacterStatus;
use App\Enums\JournalType;
use App\Enums\SheetStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\MapLink;
use App\Models\MapPlace;

/**
 * La carte du monde, tenue par le serveur.
 *
 * Le MJ declare en quelques tokens ce que la fiction etablit : « telle
 * route relie tel lieu a tel autre, tel personnage est ici ». Le serveur
 * fait tout le reste : il cree les lieux, leur choisit une place sur la
 * toile, et ne les bouge plus jamais. Une image generee aurait coute
 * comme une illustration et contredit la precedente a chaque fois ; une
 * carte au trait, coherente par construction, ne coute rien.
 *
 * La mise en place est DETERMINISTE : l'angle d'un lieu neuf vient de
 * l'empreinte de son nom, et seules les collisions le font tourner. Deux
 * environnements qui rejouent la meme histoire dessinent la meme carte.
 */
class CarteDuMonde
{
    /** La toile : plus large que haute, comme une carte d'atlas. */
    private const LARGEUR = 100.0;

    private const HAUTEUR = 75.0;

    /** La longueur d'une etape : assez pour respirer, pas pour s'exiler. */
    private const PORTEE = 19.0;

    /** En dessous, deux lieux se chevauchent a l'ecran, noms compris. */
    private const DISTANCE_MIN = 11.0;

    /**
     * Les faits gardes par lieu : les plus recents restent, les anciens
     * tombent. Une ville ou tout arrive finirait sinon par porter une
     * chronique entiere dans une infobulle.
     */
    private const FAITS_MAX = 8;

    /** Un fait est une ligne d'infobulle, pas un paragraphe. */
    private const FAIT_LONGUEUR_MAX = 200;

    /**
     * Trouve un lieu par son nom, ou le cree en lui choisissant sa place.
     *
     * `$presDe` est le lieu d'ou l'on vient : un lieu decouvert au bout
     * d'une route se pose pres de l'autre bout, c'est ce qui fait que la
     * carte raconte un voyage et pas un semis.
     */
    public function lieuOuCree(Campaign $campagne, string $nom, ?MapPlace $presDe = null): ?MapPlace
    {
        $nom = trim($nom);

        if ($nom === '' || mb_strlen($nom) > 120) {
            return null;
        }

        $cle = MapPlace::normaliser($nom);

        if ($cle === '') {
            return null;
        }

        $existant = MapPlace::query()
            ->where('campaign_id', $campagne->id)
            ->where('cle', $cle)
            ->first();

        if ($existant !== null) {
            return $existant;
        }

        [$x, $y] = $this->placer($campagne, $cle, $presDe);

        return MapPlace::create([
            'campaign_id' => $campagne->id,
            'name' => $nom,
            'cle' => $cle,
            'x' => round($x, 2),
            'y' => round($y, 2),
        ]);
    }

    /**
     * Un lieu deja sur la carte, par son nom, ou rien.
     */
    private function lieuExistant(Campaign $campagne, string $nom): ?MapPlace
    {
        $cle = MapPlace::normaliser($nom);

        if ($cle === '') {
            return null;
        }

        return MapPlace::query()
            ->where('campaign_id', $campagne->id)
            ->where('cle', $cle)
            ->first();
    }

    /**
     * Relie deux lieux, sans sens et sans doublon.
     */
    public function relier(Campaign $campagne, string $de, string $vers): void
    {
        $depart = $this->lieuOuCree($campagne, $de);
        // L'arrivee se pose PRES du depart : c'est la route qui place.
        $arrivee = $this->lieuOuCree($campagne, $vers, $depart);

        if ($depart === null || $arrivee === null || $depart->id === $arrivee->id) {
            return;
        }

        MapLink::query()->firstOrCreate([
            'campaign_id' => $campagne->id,
            'place_a_id' => min($depart->id, $arrivee->id),
            'place_b_id' => max($depart->id, $arrivee->id),
        ]);
    }

    /**
     * Pose un personnage sur un lieu.
     *
     * Le nom du personnage vient du MJ : s'il n'existe pas, on ne pose
     * rien, et on n'invente surtout pas un personnage pour lui.
     */
    public function positionner(Campaign $campagne, string $personnage, string $lieu): void
    {
        $fiche = $campagne->characters()
            ->where('status', CharacterStatus::Vivant)
            ->where('name', trim($personnage))
            ->first();

        if ($fiche === null) {
            return;
        }

        $place = $this->lieuOuCree($campagne, $lieu);

        if ($place === null) {
            return;
        }

        // Un deplacement TRACE la route derriere lui : c'est ce qui rend
        // la carte vivante avec un modele a cloture allegee (Haiku, le
        // modele principal), qui ne declare que des positions et ne voit
        // jamais le champ `liens`. Et la route parcourue se dessine en
        // trait plein, quand une route seulement racontee reste en
        // pointilles.
        $depart = $fiche->map_place_id;

        if ($depart !== null && $depart !== $place->id) {
            $this->marquerLeTrajet($campagne, (int) $depart, $place->id);
        }

        $this->marquerLaVisite($place);

        $fiche->forceFill(['map_place_id' => $place->id])->save();
    }

    /**
     * La route d'un deplacement reel : creee s'il le faut, et marquee
     * parcourue une fois pour toutes.
     */
    private function marquerLeTrajet(Campaign $campagne, int $de, int $vers): void
    {
        $lien = MapLink::query()->firstOrCreate([
            'campaign_id' => $campagne->id,
            'place_a_id' => min($de, $vers),
            'place_b_id' => max($de, $vers),
        ]);

        if ($lien->traveled_at === null) {
            $lien->forceFill(['traveled_at' => now()])->save();
        }
    }

    /**
     * Un lieu ou un personnage est place a ete FOULE : il se dessine en
     * plein, quand un lieu connu par oui-dire reste plus pale. La date ne
     * se pose qu'une fois, la premiere visite est la seule qui change le
     * trait.
     */
    private function marquerLaVisite(MapPlace $place): void
    {
        if ($place->visited_at === null) {
            $place->forceFill(['visited_at' => now()])->save();
        }
    }

    /**
     * Attache un fait a un lieu (« le forgeron y est mort »).
     *
     * C'est la memoire visible de la carte : un petit point sur le lieu,
     * et le fait au survol. Le MJ ne declare que le notable, et seulement
     * ce que les joueurs SAVENT, comme pour tout le champ `carte`.
     */
    public function annoter(Campaign $campagne, string $lieu, string $texte): void
    {
        $texte = mb_substr(trim($texte), 0, self::FAIT_LONGUEUR_MAX);

        if ($texte === '') {
            return;
        }

        // Le serveur date le fait, jamais le MJ : la date de jeu est deja
        // en base, la demander couterait des tokens de sortie pour un
        // chiffre qu'il tient mal. L'infobulle devient une petite
        // chronique : « Jour 14 : le forgeron y est mort. »
        $jour = (int) data_get($campagne->tempsDeJeu(), 'jours_ecoules', 0);

        if ($jour > 0) {
            $texte = "Jour {$jour} : {$texte}";
        }

        // Un fait ne CREE pas de lieu : savoir qu'un forgeron est mort a
        // Bree ne dit pas ou est Bree. Tant que le lieu n'est pas decouvert
        // (foule, ou route indiquee), le fait appartient au journal, pas a
        // la carte.
        $place = $this->lieuExistant($campagne, $lieu);

        if ($place === null) {
            return;
        }

        $faits = [...($place->notes ?? []), $texte];

        $place->forceFill([
            'notes' => array_slice($faits, -self::FAITS_MAX),
        ])->save();
    }

    /**
     * Pose toute la compagnie sur un lieu, a l'ouverture de la scene.
     *
     * Mesure en production le 8 decembre 2026 : zero position sur toutes
     * les parties, le MJ ne remplit pas `carte.positions` de lui-meme. La
     * position INITIALE est donc posee par le serveur, comme le premier
     * lieu l'est deja par le journal : il ne reste au MJ qu'a declarer les
     * deplacements. Seuls les personnages SANS position sont poses : un
     * fanion deja place raconte un voyage, on ne le teleporte pas.
     */
    public function poserLaCompagnie(Campaign $campagne, string $lieu): void
    {
        $place = $this->lieuOuCree($campagne, $lieu);

        if ($place === null) {
            return;
        }

        $this->marquerLaVisite($place);

        $campagne->characters()
            ->where('status', CharacterStatus::Vivant)
            ->whereNull('map_place_id')
            ->get()
            ->each(fn (Character $p) => $p->forceFill(['map_place_id' => $place->id])->save());
    }

    /**
     * Tout ce que la modale dessine, en un seul JSON.
     *
     * Tout vient de la base, rien ne coute un token : la description d'un
     * lieu est le debut de son entree de journal, les quetes sont les fils
     * ouverts qui nomment un lieu par leur fait `lieu`, et les routes
     * parcourues se distinguent des routes racontees.
     *
     * @return array{lieux: list<array<string, mixed>>, liens: list<array{de: int, vers: int, parcourue: bool}>, positions: list<array{personnage: string, lieu: int}>, quetes: list<array{lieu: int, titre: string}>, evoques: list<string>}
     */
    public function pour(Campaign $campagne): array
    {
        $lieux = MapPlace::query()
            ->where('campaign_id', $campagne->id)
            ->orderBy('id')
            ->get();

        $parCle = $lieux->keyBy('cle');

        // Le journal raconte deja chaque lieu : l'infobulle cite le debut
        // de son entree, rapprochee par le nom normalise. Une entree
        // introuvable ne cite RIEN, jamais celle d'a cote : c'est la regle
        // des infobulles de la fiche.
        $descriptions = [];

        // Les lieux dont on a seulement ENTENDU PARLER : au journal, mais
        // jamais decouverts, donc sans position. La carte les liste en
        // marge au lieu de leur inventer une place : entendre nommer une
        // ville ne dit pas ou elle est (realisme du 8 decembre 2026).
        $evoques = [];

        foreach ($campagne->journalEntries()->where('type', JournalType::Lieu)->orderBy('id')->get(['title', 'content']) as $entree) {
            $cle = MapPlace::normaliser($entree->title);

            if ($cle === '') {
                continue;
            }

            if (! isset($descriptions[$cle])) {
                $descriptions[$cle] = $this->extrait($entree->content);
            }

            if (! $parCle->has($cle)) {
                $evoques[$cle] = $entree->title;
            }
        }

        // Les quetes OUVERTES qui nomment un lieu par leur fait `lieu` :
        // le rapprochement est exact, pas une fouille du texte, et le
        // critere « soldee » est celui du rappel des fils ouverts.
        $quetes = [];

        foreach ($campagne->journalEntries()->where('type', JournalType::Quete)->get() as $quete) {
            $lieuNomme = trim((string) data_get($quete->meta, 'lieu'));

            if ($lieuNomme === '' || $quete->estSoldee()) {
                continue;
            }

            $place = $parCle->get(MapPlace::normaliser($lieuNomme));

            if ($place !== null) {
                $quetes[] = ['lieu' => $place->id, 'titre' => $quete->title];
            }
        }

        return [
            'lieux' => $lieux
                ->map(fn (MapPlace $lieu) => [
                    'id' => $lieu->id,
                    'nom' => $lieu->name,
                    'x' => $lieu->x,
                    'y' => $lieu->y,
                    'faits' => $lieu->notes ?? [],
                    'description' => $descriptions[$lieu->cle] ?? null,
                    // Foule, ou seulement entendu : le trait change.
                    'visite' => $lieu->visited_at !== null,
                ])
                ->all(),
            'liens' => MapLink::query()
                ->where('campaign_id', $campagne->id)
                ->orderBy('id')
                ->get()
                ->map(fn (MapLink $lien) => [
                    'de' => $lien->place_a_id,
                    'vers' => $lien->place_b_id,
                    'parcourue' => $lien->traveled_at !== null,
                ])
                ->all(),
            // La position de CHAQUE personnage vivant : la compagnie peut
            // etre dispersee, et la carte est la pour le dire.
            'positions' => $campagne->characters()
                ->where('status', CharacterStatus::Vivant)
                ->where('sheet_status', SheetStatus::Prete)
                ->whereNotNull('map_place_id')
                ->orderBy('name')
                ->get()
                ->map(fn (Character $p) => [
                    'personnage' => $p->name,
                    'lieu' => (int) $p->map_place_id,
                ])
                ->all(),
            'quetes' => $quetes,
            'evoques' => array_values($evoques),
        ];
    }

    /**
     * Le premier paragraphe d'une entree de journal, EN ENTIER.
     *
     * Il etait coupe a 240 signes avec des points de suspension, et la
     * suite ne se lisait nulle part sur la carte (constate le 9 decembre
     * 2026) : c'est l'ecran qui ecourte desormais au survol, et le clic
     * sur le lieu epingle le texte complet.
     */
    private function extrait(string $contenu): ?string
    {
        $premier = trim((string) strtok(trim($contenu), "\n"));

        return $premier === '' ? null : $premier;
    }

    public function existePour(Campaign $campagne): bool
    {
        return MapPlace::query()->where('campaign_id', $campagne->id)->exists();
    }

    /**
     * Choisit la place d'un lieu neuf.
     *
     * Premier lieu au centre. Les suivants a une etape de leur voisin (ou
     * du centre de gravite de la carte), a un angle tire de l'empreinte du
     * NOM : deterministe, donc rejouable. En cas de collision, l'angle
     * tourne par tours d'horloge jusqu'a trouver l'air libre, et au pire
     * la distance s'allonge.
     *
     * @return array{float, float}
     */
    private function placer(Campaign $campagne, string $cle, ?MapPlace $presDe): array
    {
        $lieux = MapPlace::query()
            ->where('campaign_id', $campagne->id)
            ->get(['x', 'y']);

        if ($lieux->isEmpty()) {
            return [self::LARGEUR / 2, self::HAUTEUR / 2];
        }

        $origineX = $presDe->x ?? (float) $lieux->avg('x');
        $origineY = $presDe->y ?? (float) $lieux->avg('y');

        $angleDeBase = (crc32($cle) % 360) * M_PI / 180;

        foreach ([self::PORTEE, self::PORTEE * 1.5, self::PORTEE * 2.2] as $distance) {
            for ($tour = 0; $tour < 12; $tour++) {
                // 150 degres par pas : l'angle balaie tout l'horizon au
                // lieu de s'enrouler autour du point de depart.
                $angle = $angleDeBase + $tour * 2.618;

                $x = $this->borner($origineX + cos($angle) * $distance, 6.0, self::LARGEUR - 6.0);
                $y = $this->borner($origineY + sin($angle) * $distance * 0.75, 7.0, self::HAUTEUR - 5.0);

                $libre = $lieux->every(
                    fn ($lieu) => (($lieu->x - $x) ** 2 + (($lieu->y - $y) * 1.33) ** 2)
                        >= self::DISTANCE_MIN ** 2,
                );

                if ($libre) {
                    return [$x, $y];
                }
            }
        }

        // La toile est pleine autour de l'origine : on pose au plus pres,
        // tant pis pour le coude a coude, une carte chargee reste une carte.
        return [
            $this->borner($origineX + cos($angleDeBase) * self::PORTEE, 6.0, self::LARGEUR - 6.0),
            $this->borner($origineY + sin($angleDeBase) * self::PORTEE * 0.75, 7.0, self::HAUTEUR - 5.0),
        ];
    }

    private function borner(float $valeur, float $min, float $max): float
    {
        return max($min, min($max, $valeur));
    }
}
