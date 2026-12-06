<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Enums\CharacterStatus;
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

        if ($place !== null) {
            $fiche->forceFill(['map_place_id' => $place->id])->save();
        }
    }

    /**
     * Tout ce que la modale dessine, en un seul JSON.
     *
     * @return array{lieux: list<array<string, mixed>>, liens: list<array{de: int, vers: int}>, positions: list<array{personnage: string, lieu: int}>}
     */
    public function pour(Campaign $campagne): array
    {
        return [
            'lieux' => MapPlace::query()
                ->where('campaign_id', $campagne->id)
                ->orderBy('id')
                ->get()
                ->map(fn (MapPlace $lieu) => [
                    'id' => $lieu->id,
                    'nom' => $lieu->name,
                    'x' => $lieu->x,
                    'y' => $lieu->y,
                ])
                ->all(),
            'liens' => MapLink::query()
                ->where('campaign_id', $campagne->id)
                ->orderBy('id')
                ->get()
                ->map(fn (MapLink $lien) => [
                    'de' => $lien->place_a_id,
                    'vers' => $lien->place_b_id,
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
        ];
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
