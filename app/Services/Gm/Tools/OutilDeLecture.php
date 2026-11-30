<?php

declare(strict_types=1);

namespace App\Services\Gm\Tools;

use App\Models\Campaign;
use App\Models\Turn;

/**
 * Un outil de LECTURE, execute cote serveur, sans cout IA.
 *
 * L'IA n'a pas tout sous les yeux : elle va chercher ce dont elle a besoin.
 * Chaque appel d'outil impose un aller-retour avec l'API, mais le prompt est
 * relu depuis le cache, donc l'aller-retour est bon marche. Le prompt
 * systeme demande de regrouper ces appels et de ne consulter que
 * l'indispensable.
 */
interface OutilDeLecture
{
    public function nom(): string;

    /**
     * Definition JSON envoyee a l'API.
     *
     * Elle occupe le premier bloc du prompt, donc le cache : sa taille est
     * payee une fois, pas a chaque tour. Mais elle reste comptee.
     *
     * @return array<string, mixed>
     */
    public function definition(): array;

    /**
     * @param  array<string, mixed>  $entree
     * @return array<string, mixed>
     */
    public function executer(array $entree, Campaign $campagne, ?Turn $tour = null): array;
}
