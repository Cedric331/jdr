<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * La Loyaute d'un compagnon, d'une troupe ou d'une monture.
 *
 * Les regles la calquent sur les attitudes de la section 9, et la section 21
 * demande qu'elle « baisse d'un cran » : c'est donc une ECHELLE, pas une
 * etiquette. L'ordre est ici, dans le code, parce qu'un cran perdu ne doit
 * pas dependre de l'humeur du MJ ni de la facon dont il a ecrit le mot.
 *
 * A `Hostile`, « la troupe deserte ou se retourne contre lui » : c'est le
 * dernier cran avant la rupture, et le serveur le signale.
 */
enum Loyaute: string
{
    case EnnemiJure = 'ennemi_jure';
    case Hostile = 'hostile';
    case Mefiant = 'mefiant';
    case Neutre = 'neutre';
    case Amical = 'amical';
    case AllieFidele = 'allie_fidele';

    /** Du plus bas au plus haut, dans l'ordre du document. */
    public function rang(): int
    {
        return match ($this) {
            self::EnnemiJure => 0,
            self::Hostile => 1,
            self::Mefiant => 2,
            self::Neutre => 3,
            self::Amical => 4,
            self::AllieFidele => 5,
        };
    }

    public function libelle(): string
    {
        return match ($this) {
            self::EnnemiJure => 'Ennemi juré',
            self::Hostile => 'Hostile',
            self::Mefiant => 'Méfiant',
            self::Neutre => 'Neutre',
            self::Amical => 'Amical',
            self::AllieFidele => 'Allié fidèle',
        };
    }

    /**
     * Le cran du dessous, ou le plus bas si on y est deja.
     *
     * « En cas d'echec, la Loyaute baisse d'un cran » : le serveur l'applique
     * pour que « d'un cran » veuille dire la meme chose a chaque fois.
     */
    public function enDessous(): self
    {
        return self::parRang($this->rang() - 1);
    }

    public function auDessus(): self
    {
        return self::parRang($this->rang() + 1);
    }

    /** Deserte ou se retourne : la troupe ne sert plus (section 21). */
    public function aRompu(): bool
    {
        return $this->rang() <= self::Hostile->rang();
    }

    private static function parRang(int $rang): self
    {
        $rang = max(0, min(5, $rang));

        foreach (self::cases() as $cas) {
            if ($cas->rang() === $rang) {
                return $cas;
            }
        }

        return self::Neutre;
    }
}
