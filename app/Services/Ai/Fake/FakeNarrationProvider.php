<?php

declare(strict_types=1);

namespace App\Services\Ai\Fake;

use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\NarrationResult;
use App\Services\Ai\PromptContext;

/**
 * Fournisseur de test. N'appelle rien, ne coute rien.
 *
 * C'est lui qui est lie en environnement de test et tant qu'aucune cle
 * d'API n'est renseignee : la phase 2 se developpe et se verifie entierement
 * sans depenser un centime.
 *
 * Il conserve les contextes recus, ce qui permet aux tests de verifier ce
 * qui AURAIT ete envoye.
 */
class FakeNarrationProvider implements NarrationProvider
{
    /** Ce nom apparait dans `ai_calls.model`. Il doit se remarquer. */
    public const NOM = 'faux-fournisseur';

    /** @var array<int, NarrationResult> */
    private array $reponses = [];

    /** @var array<int, PromptContext> */
    public array $contextesRecus = [];

    /** @var array<int, array{nom: string, entree: array<string, mixed>}> */
    public array $outilsAppeles = [];

    /** @var array<int, array{nom: string, entree: array<string, mixed>}> */
    private array $outilsAProvoquer = [];

    /**
     * Programme la prochaine reponse.
     *
     * @param  array<string, mixed>  $cloture
     */
    public function repondra(
        string $narration = 'Le vent se leve sur les Hauts des Galgals.',
        array $cloture = [],
        int $inputTokens = 1200,
        int $cacheReadTokens = 7800,
        int $cacheWriteTokens = 0,
        int $outputTokens = 600,
        ?string $stopReason = 'end_turn',
        // Par defaut le faux fournisseur se nomme. Un test qui verifie la
        // facturation peut lui demander de repondre SOUS LE NOM d'un vrai
        // modele : c'est la seule facon de parcourir le calcul de cout sans
        // appeler l'API.
        ?string $modele = null,
    ): self {
        $this->reponses[] = new NarrationResult(
            narration: $narration,
            cloture: $cloture,
            inputTokens: $inputTokens,
            cacheWriteTokens: $cacheWriteTokens,
            cacheReadTokens: $cacheReadTokens,
            outputTokens: $outputTokens,
            latenceMs: 1234,
            // Se nommer dans `ai_calls` : un tour joue par le faux
            // fournisseur ne doit JAMAIS ressembler a un tour reel. Sans
            // cela, une cle ajoutee apres le demarrage du worker donnerait
            // des reponses toutes faites sous le nom du vrai modele.
            modele: $modele ?? self::NOM,
            stopReason: $stopReason,
        );

        return $this;
    }

    /**
     * Fait demander un outil de lecture au prochain appel.
     *
     * @param  array<string, mixed>  $entree
     */
    public function demanderaLOutil(string $nom, array $entree): self
    {
        $this->outilsAProvoquer[] = ['nom' => $nom, 'entree' => $entree];

        return $this;
    }

    /**
     * Les refus de cloture constates, pour que les tests verifient que la
     * garde a bien ete consultee. Le faux fournisseur ne rejoue pas la
     * boucle de correction : c'est l'application finale qui filtre, et
     * c'est elle que les tests de bout en bout observent.
     *
     * @var array<int, string>
     */
    public array $refusDeCloture = [];

    public function narrer(
        PromptContext $contexte,
        ?callable $surMorceau = null,
        ?callable $executerOutil = null,
        ?callable $validerCloture = null,
    ): NarrationResult {
        $this->contextesRecus[] = $contexte;

        foreach ($this->outilsAProvoquer as $demande) {
            $this->outilsAppeles[] = $demande;

            if ($executerOutil !== null) {
                $executerOutil($demande['nom'], $demande['entree']);
            }
        }
        $this->outilsAProvoquer = [];

        $reponse = array_shift($this->reponses) ?? new NarrationResult(
            narration: 'Rien ne se passe.',
            cloture: [],
            inputTokens: 100,
            cacheReadTokens: 900,
            outputTokens: 50,
            modele: self::NOM,
            stopReason: 'end_turn',
        );

        if ($validerCloture !== null && $reponse->cloture !== []) {
            $this->refusDeCloture = [...$this->refusDeCloture, ...$validerCloture($reponse->cloture)];
        }

        // On diffuse par morceaux, comme le ferait l'API : les tests du fil
        // verifient ainsi un vrai flux, pas un bloc unique.
        if ($surMorceau !== null && $reponse->narration !== '') {
            foreach (str_split($reponse->narration, 40) as $morceau) {
                $surMorceau($morceau);
            }
        }

        return $reponse;
    }

    public function dernierContexte(): ?PromptContext
    {
        return end($this->contextesRecus) ?: null;
    }
}
