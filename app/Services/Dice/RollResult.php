<?php

declare(strict_types=1);

namespace App\Services\Dice;

/**
 * Resultat d'un jet, tel qu'il sera affiche aux joueurs.
 *
 * Les regles imposent d'afficher le de, le score ajoute, le total et la
 * difficulte (section 1). Tout est donc conserve, pas seulement le total.
 */
final readonly class RollResult
{
    /**
     * @param  array<int, array{des: int, resultats: array<int, int>, retires?: array<int, int>}>  $lancers
     */
    public function __construct(
        public string $expression,
        public array $lancers,
        public int $modificateur,
        public int $total,
        public ?int $difficulte = null,
        public bool $reussiteCritique = false,
        public bool $echecCritique = false,
        public ?string $raison = null,
    ) {}

    /**
     * Le jet atteint-il la difficulte annoncee ?
     *
     * Null quand aucune difficulte n'etait en jeu : un jet de degats, de
     * soins ou de quantite ne se reussit pas, il se compte.
     */
    public function estReussi(): ?bool
    {
        if ($this->difficulte === null) {
            return null;
        }

        return $this->total >= $this->difficulte;
    }

    /**
     * Tous les des, a plat, pour l'affichage.
     *
     * @return array<int, int>
     */
    public function des(): array
    {
        return array_merge(...array_column($this->lancers, 'resultats'));
    }

    /**
     * @return array<string, mixed>
     */
    public function pourLaBase(): array
    {
        return [
            'expression' => $this->expression,
            'results' => $this->lancers,
            'modifier' => $this->modificateur,
            'total' => $this->total,
            'difficulty' => $this->difficulte,
            'critical_success' => $this->reussiteCritique,
            'critical_failure' => $this->echecCritique,
            'reason' => $this->raison,
        ];
    }

    /**
     * Les des ECARTES par une selection, a plat.
     *
     * Ils sont montres avec les autres : un « 14 » sorti de 4d6 dont on
     * retire le moindre ne se verifie pas sans voir les quatre des, et les
     * regles imposent d'afficher le de.
     *
     * @return array<int, int>
     */
    public function desEcartes(): array
    {
        $ecartes = array_filter(array_column($this->lancers, 'retires'));

        return $ecartes === [] ? [] : array_merge(...$ecartes);
    }

    public function enTexte(): string
    {
        $des = implode(' + ', $this->des());

        $texte = "{$this->expression} : [{$des}]";

        if (($ecartes = $this->desEcartes()) !== []) {
            $texte .= ' (écartés : '.implode(', ', $ecartes).')';
        }

        if ($this->modificateur !== 0) {
            $texte .= sprintf(' %+d', $this->modificateur);
        }

        $texte .= " = {$this->total}";

        if ($this->difficulte !== null) {
            $texte .= " contre {$this->difficulte}, "
                .($this->estReussi() ? 'réussite' : 'échec');
        }

        if ($this->reussiteCritique) {
            $texte .= ' (critique !)';
        }

        if ($this->echecCritique) {
            $texte .= ' (échec critique !)';
        }

        return $texte;
    }
}
