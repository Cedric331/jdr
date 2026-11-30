<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AiPurpose;
use App\Enums\SheetStatus;
use App\Events\CharacterUpdated;
use App\Models\Character;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Gm\CostGuard;
use App\Services\Gm\SheetPromptBuilder;
use App\Services\Rules\SheetSchema;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fabrique une fiche de personnage : UN SEUL appel.
 *
 * Comme la resolution d'un tour, il passe par la file d'attente — jamais
 * dans le cycle d'une requete HTTP — et par CostGuard, qui peut le refuser.
 * Une fiche refusee laisse le personnage en echec : le joueur relance quand
 * l'hote a ajuste le budget, et rien n'a ete facture.
 */
class CreerFicheJob implements ShouldQueue
{
    use Queueable;

    /**
     * Pas de nouvelle tentative automatique : chaque essai est un appel
     * facture, et c'est au joueur de decider s'il veut reessayer.
     */
    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(
        public int $characterId,
    ) {}

    public function handle(
        SheetPromptBuilder $prompts,
        CostGuard $garde,
        NarrationProvider $narrateur,
        SheetSchema $schema,
    ): void {
        $personnage = Character::with('campaign.ruleset')->find($this->characterId);

        if ($personnage === null || $personnage->sheet_status !== SheetStatus::EnAttente) {
            return;
        }

        $campagne = $personnage->campaign;
        $decision = null;

        try {
            $contexte = $prompts->construire($personnage);
            $decision = $garde->verifier($campagne, $contexte, AiPurpose::CreationFiche);

            if (! $decision->autorise) {
                $this->echouer($personnage, (string) $decision->raison);

                return;
            }

            // Pas de diffusion au fil de l'ecriture : une fiche n'est lisible
            // qu'une fois complete, et aucun outil de lecture n'est ouvert
            // ici — l'IA n'a rien a consulter pour creer un personnage.
            $resultat = $narrateur->narrer($contexte);

            $garde->enregistrer($decision->trace, $resultat);

            if ($resultat->estTronquee() || $resultat->cloture === []) {
                $this->echouer(
                    $personnage,
                    'Le MJ n\'a pas rendu de fiche complete. Vous pouvez relancer.',
                );

                return;
            }

            $this->appliquer($personnage, $resultat->cloture, $schema);
        } catch (Throwable $e) {
            if ($decision !== null) {
                $garde->enregistrerErreur($decision->trace, $e->getMessage());
            }

            $this->echouer($personnage, 'La creation a echoue. Vous pouvez relancer.');

            Log::error('Creation de fiche en echec', [
                'personnage' => $personnage->id,
                'erreur' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Range ce que l'IA a rendu, puis le remet d'accord avec les regles.
     *
     * Rien de ce qui vient de l'IA n'est ecrit tel quel : SheetSchema impose
     * les valeurs tirees, applique les bonus de peuple, recalcule les PV, la
     * Defense et la fortune. Une fiche genereuse est corrigee, pas refusee.
     *
     * @param  array<string, mixed>  $rendu
     */
    private function appliquer(Character $personnage, array $rendu, SheetSchema $schema): void
    {
        [$fiche, $corrections] = $schema->normaliser(
            fiche: $this->nettoyer($rendu),
            valeursTirees: $personnage->valeursTirees(),
            fortune: (int) data_get($personnage->creation_roll, 'fortune', 0),
        );

        if ($corrections !== []) {
            Log::info('Fiche corrigee a la creation', [
                'personnage' => $personnage->id,
                'corrections' => $corrections,
            ]);
        }

        $nom = trim((string) ($rendu['nom'] ?? ''));

        $personnage->forceFill([
            'name' => $nom !== '' ? $nom : $personnage->name,
            'sheet' => $fiche,
            'compact_line' => $this->ligneCompacte($rendu, $nom, $fiche),
            'appearance' => trim((string) ($rendu['appearance'] ?? '')) ?: null,
            'sheet_status' => SheetStatus::Prete,
            'creation_attempts' => $personnage->creation_attempts + 1,
        ])->save();

        CharacterUpdated::dispatch($personnage);
    }

    /**
     * Ne garde que les champs de fiche : `resume`, `compact_line` et
     * `appearance` sont destines au joueur ou aux images, pas a la fiche.
     *
     * @param  array<string, mixed>  $rendu
     * @return array<string, mixed>
     */
    private function nettoyer(array $rendu): array
    {
        $fiche = $rendu;

        unset($fiche['compact_line'], $fiche['appearance'], $fiche['nom']);

        // Le resume reste dans la fiche : c'est le seul endroit ou le joueur
        // retrouve l'intention de son personnage.
        $fiche['resume'] = trim((string) ($rendu['resume'] ?? '')) ?: null;

        return $fiche;
    }

    /**
     * La ligne injectee a CHAQUE tour, en plein tarif et non cachable.
     *
     * L'IA en propose une ; on la recalcule quand meme a partir des valeurs
     * corrigees, sinon elle annoncerait des PV que le serveur a changes.
     *
     * @param  array<string, mixed>  $rendu
     * @param  array<string, mixed>  $fiche
     */
    private function ligneCompacte(array $rendu, string $nom, array $fiche): string
    {
        $pv = data_get($fiche, 'pv.actuels');
        $pvMax = data_get($fiche, 'pv.max');

        return sprintf(
            '%s — PV %d/%d · Déf %d · %d pa',
            $nom !== '' ? $nom : 'Personnage',
            (int) $pv,
            (int) $pvMax,
            (int) ($fiche['defense'] ?? 0),
            (int) ($fiche['argent_pa'] ?? 0),
        );
    }

    private function echouer(Character $personnage, string $raison): void
    {
        $personnage->forceFill([
            'sheet_status' => SheetStatus::Echec,
            'sheet' => [
                ...$personnage->sheet,
                'erreur_creation' => $raison,
            ],
        ])->save();

        CharacterUpdated::dispatch($personnage);
    }
}
