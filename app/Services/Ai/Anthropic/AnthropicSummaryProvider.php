<?php

declare(strict_types=1);

namespace App\Services\Ai\Anthropic;

use Anthropic\Client;
use App\Models\AiModel;
use App\Services\Ai\Contracts\SummaryProvider;
use App\Services\Ai\NarrationResult;

/**
 * Resumes reels.
 *
 * Aucun point de cache : la matiere change a chaque fois, et le minimum
 * cacheable de Haiku est de toute facon hors d'atteinte pour un resume. On
 * ne paie donc pas une ecriture de cache qui ne serait jamais relue.
 *
 * L'API Batch n'est PAS branchee ici, et c'est le resultat qui le dit :
 * `enLot` sort toujours a faux. Un appel qui s'annoncerait en lot sans
 * l'etre ferait enregistrer la remise de 50 % sur une facture plein tarif,
 * et c'est exactement le genre d'ecart que le projet s'interdit : un
 * garde-fou qui raconte autre chose que la facture ne garde rien.
 *
 * Pour brancher le lot un jour : `$this->client->messages->batches->create()`
 * depose la demande, et un appel planifie releve le resultat plus tard. Ce
 * sont deux moments distincts, donc un etat a conserver entre les deux, et
 * c'est pour cela que ce n'est pas fait au detour d'une methode synchrone.
 */
class AnthropicSummaryProvider implements SummaryProvider
{
    public function __construct(
        private readonly Client $client,
    ) {}

    /**
     * Le corps de la requete, sans reseau.
     *
     * Sorti de `resumer()` pour la meme raison que `PayloadBuilder` l'est de
     * la narration : c'est la seule facon de verifier par un test, sans cle
     * d'API, que le piege de la reflexion est bien desamorce. Il ne l'etait
     * pas ici, et un appel reel l'a paye d'un 400.
     *
     * @return array<string, mixed>
     */
    public function corps(
        string $consigne,
        string $matiere,
        AiModel $modele,
        int $maxTokens = 800,
    ): array {
        $corps = [
            'model' => $modele->model_id,
            'maxTokens' => $maxTokens,
            'system' => $consigne,
            'messages' => [['role' => 'user', 'content' => $matiere]],
        ];

        // Meme discipline que pour la narration, et de la meme facon : la
        // reflexion s'eteint explicitement, mais le MOT pour l'eteindre
        // depend de la generation du modele et vit dans le registre. Ecrire
        // `disabled` en dur donnait un 400 des qu'un modele recent etait
        // choisi pour les resumes, geste que l'administration presente
        // pourtant comme sans risque.
        if ($modele->supporte_reflexion || $modele->reflexion_active_par_defaut) {
            $corps['thinking'] = ['type' => $modele->mode_reflexion ?: 'disabled'];
        }

        // Un modele en reflexion adaptative sans consigne d'effort refléchit
        // au defaut du serveur, high, et un resume n'a rien a faire de cette
        // profondeur : ses tokens de reflexion se paient au prix de sortie.
        // Meme resolution que la narration : l'effort du registre d'abord,
        // le reglage global sinon.
        $effort = $modele->effort ?: config('jdr.prompt.effort');

        if ($modele->supporte_effort && is_string($effort) && $effort !== '') {
            $corps['outputConfig'] = ['effort' => $effort];
        }

        return $corps;
    }

    public function resumer(
        string $consigne,
        string $matiere,
        AiModel $modele,
        int $maxTokens = 800,
        bool $enLot = false,
    ): NarrationResult {
        $debut = microtime(true);

        $reponse = $this->client->messages->create(
            ...$this->corps($consigne, $matiere, $modele, $maxTokens),
        );

        $texte = '';
        foreach ($reponse->content ?? [] as $bloc) {
            if (($bloc->type ?? null) === 'text') {
                $texte .= $bloc->text;
            }
        }

        $usage = $reponse->usage ?? null;

        return new NarrationResult(
            narration: trim($texte),
            inputTokens: (int) ($usage->inputTokens ?? 0),
            cacheWriteTokens: (int) ($usage->cacheCreationInputTokens ?? 0),
            cacheReadTokens: (int) ($usage->cacheReadInputTokens ?? 0),
            outputTokens: (int) ($usage->outputTokens ?? 0),
            latenceMs: (int) round((microtime(true) - $debut) * 1000),
            modele: $reponse->model ?? $modele->model_id,
            stopReason: $reponse->stopReason ?? null,
            // Demande en lot ou non, cet appel est parti en synchrone : il
            // sera donc compte plein tarif.
            enLot: false,
        );
    }
}
