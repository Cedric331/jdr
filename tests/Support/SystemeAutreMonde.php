<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Systemes\TerreDuMilieu\SystemeTerreDuMilieu;

/**
 * Un second jeu, pour les tests qui verifient une SEPARATION.
 *
 * Il reprend tout le comportement de la Terre du Milieu et n'en change que
 * l'identite. Ce n'est pas de la paresse : ce qu'on teste avec lui, c'est
 * que le moteur distingue deux jeux, pas qu'il sache en jouer un second.
 * Lui donner des regles differentes ferait echouer ces tests pour des
 * raisons sans rapport avec ce qu'ils verifient.
 */
class SystemeAutreMonde extends SystemeTerreDuMilieu
{
    public function cle(): string
    {
        return 'autre-monde';
    }

    public function nom(): string
    {
        return 'Autre Monde';
    }
}
