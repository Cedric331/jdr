<?php

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

use App\Models\AiModel;
use App\Services\Ai\NarrationResult;

/**
 * Resumes et compactage.
 *
 * Tache simple, confiee a un modele bon marche : c'est le deuxieme levier
 * de cout du projet apres le cache. Un resume rate coute peu ; une
 * narration ratee coute une seance.
 *
 * Separe de NarrationProvider parce que l'appel n'a rien a voir : pas
 * d'outils, pas de cache a menager, pas de diffusion en direct.
 */
interface SummaryProvider
{
    /**
     * @param  string  $consigne  Ce qu'il faut produire
     * @param  string  $matiere  Le texte a resumer
     */
    public function resumer(
        string $consigne,
        string $matiere,
        AiModel $modele,
        int $maxTokens = 800,
        bool $enLot = false,
    ): NarrationResult;
}
