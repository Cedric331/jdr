<?php

declare(strict_types=1);

namespace App\Systemes;

use App\Models\Campaign;
use App\Models\Ruleset;
use App\Systemes\Contrat\SystemeDeJeu;
use Illuminate\Contracts\Container\Container;
use RuntimeException;

/**
 * Quel jeu se joue a cette table.
 *
 * Le systeme est porte par la VERSION DE REGLES (`rulesets.systeme`), et
 * pas par la partie. Ce n'est pas un detail : une partie epingle sa version
 * pour que son passe ne change pas sous elle, et le jeu auquel on joue fait
 * partie de ce passe. Le lire ailleurs laisserait une partie epinglee sur
 * les regles de la Terre du Milieu se faire arbitrer par le moteur de D&D.
 *
 * Un systeme inconnu leve, il ne retombe PAS sur un defaut. Arbitrer une
 * table avec les regles d'un autre jeu est pire que de s'arreter : le MJ
 * appliquerait des bornes, des jauges et des paliers qui ne sont pas ceux
 * du jeu, sans que personne a la table ait de quoi s'en apercevoir.
 */
class Registre
{
    /** @var array<string, class-string<SystemeDeJeu>> */
    private array $connus = [];

    /** @var array<string, SystemeDeJeu> */
    private array $resolus = [];

    public function __construct(private readonly Container $conteneur) {}

    /**
     * @param  class-string<SystemeDeJeu>  $classe
     */
    public function enregistrer(string $cle, string $classe): void
    {
        $this->connus[$cle] = $classe;
    }

    public function connait(string $cle): bool
    {
        return isset($this->connus[$cle]);
    }

    /**
     * Le systeme designe par sa cle.
     *
     * Resolu une seule fois : une implementation porte des tables de regles
     * constantes, et la reconstruire a chaque ligne d'etat serait du travail
     * refait pour rien a chaque tour, pour chaque personnage.
     */
    public function pour(string $cle): SystemeDeJeu
    {
        if (isset($this->resolus[$cle])) {
            return $this->resolus[$cle];
        }

        if (! isset($this->connus[$cle])) {
            throw new RuntimeException(
                "Systeme de jeu inconnu : « {$cle} ». Connus : "
                .(implode(', ', array_keys($this->connus)) ?: 'aucun').'.'
            );
        }

        return $this->resolus[$cle] = $this->conteneur->make($this->connus[$cle]);
    }

    public function pourLesRegles(Ruleset $regles): SystemeDeJeu
    {
        return $this->pour($regles->systeme);
    }

    /**
     * Le systeme d'une partie, lu sur la version de regles qu'elle epingle.
     */
    public function pourLaPartie(Campaign $partie): SystemeDeJeu
    {
        $regles = $partie->ruleset;

        if ($regles === null) {
            throw new RuntimeException(
                "La partie « {$partie->title} » n'est accrochee a aucune version de regles."
            );
        }

        return $this->pourLesRegles($regles);
    }

    /**
     * Tous les systemes installes, pour le choix a la creation d'une partie.
     *
     * @return array<string, SystemeDeJeu>
     */
    public function tous(): array
    {
        $tous = [];

        foreach (array_keys($this->connus) as $cle) {
            $tous[$cle] = $this->pour($cle);
        }

        return $tous;
    }
}
