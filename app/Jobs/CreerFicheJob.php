<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AiPurpose;
use App\Enums\SheetStatus;
use App\Events\CharacterUpdated;
use App\Models\Character;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\Fake\FakeNarrationProvider;
use App\Services\Ai\NarrationInterrompue;
use App\Services\Ai\NarrationResult;
use App\Services\Gm\CostGuard;
use App\Services\Gm\SheetPromptBuilder;
use App\Systemes\Registre;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fabrique une fiche de personnage : UN SEUL appel.
 *
 * Comme la resolution d'un tour, il passe par la file d'attente, jamais
 * dans le cycle d'une requete HTTP, et par CostGuard, qui peut le refuser.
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
        Registre $systemes,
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
            // ici, l'IA n'a rien a consulter pour creer un personnage.
            // Le modele decide par le garde est celui qui repond.
            $resultat = $narrateur->narrer(
                $contexte->avecModele($decision->modele),
                // Une fiche qui viole une exigence que le serveur ne sait
                // pas corriger, les deux talents de depart par exemple,
                // revient au MJ en resultat d'outil : il corrige dans la
                // meme boucle, au prix d'un aller-retour, pas d'un appel.
                validerCloture: fn (array $fiche): array => $systemes
                    ->pourLaPartie($campagne)
                    ->refusDeFiche(
                        $fiche,
                        (array) $personnage->creation_roll,
                        (array) $personnage->creation_answers,
                        (int) $campagne->ruleset_id,
                    ),
            );

            $garde->enregistrer($decision->trace, $resultat);

            if ($resultat->estTronquee() || $resultat->cloture === []) {
                $this->echouer($personnage, $this->raisonDeLEchec($resultat));

                return;
            }

            $this->appliquer($personnage, $resultat->cloture, $systemes);
        } catch (Throwable $e) {
            if ($decision !== null) {
                $garde->enregistrerErreur(
                    $decision->trace,
                    $e->getMessage(),
                    $e instanceof NarrationInterrompue ? $e : null,
                );
            }

            $this->echouer($personnage, 'La création a échoué. Vous pouvez relancer.');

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
     * Rien de ce qui vient de l'IA n'est ecrit tel quel : le jeu impose
     * les valeurs tirees, applique les bonus de peuple, recalcule les PV, la
     * Defense et la fortune. Une fiche genereuse est corrigee, pas refusee.
     *
     * @param  array<string, mixed>  $rendu
     */
    private function appliquer(
        Character $personnage,
        array $rendu,
        Registre $systemes,
    ): void {
        $systeme = $systemes->pourLaPartie($personnage->campaign);
        $brut = $this->nettoyer($rendu);

        // Le peuple choisi par le joueur fait foi : c'est lui qui decide des
        // bonus appliques ensuite. Laisser l'IA le reinterpreter revenait a
        // ce qu'un joueur demande un Nain et recoive les bonus d'un Homme.
        $peupleVoulu = trim((string) data_get($personnage->creation_answers, 'peuple', ''));

        if ($peupleVoulu !== '') {
            $brut['peuple'] = $peupleVoulu;
        }

        // Meme raison pour l'age et les talents : ce sont des reponses du
        // joueur a effet CHIFFRE. L'age modifie les caracteristiques apres
        // les bonus de peuple, un talent vaut +3 aux jets concernes. Les
        // laisser a l'IA, c'est accepter qu'elle rajeunisse un personnage
        // ou lui change ses talents entre deux relectures.
        $ageVoulu = (int) data_get($personnage->creation_answers, 'age', 0);

        if ($ageVoulu > 0) {
            $brut['age'] = $ageVoulu;
        }

        $talentsVoulus = (array) data_get($personnage->creation_answers, 'talents', []);

        if ($talentsVoulus !== []) {
            $brut['talents'] = $talentsVoulus;
        }

        [$fiche, $corrections] = $systeme->normaliser(
            fiche: $brut,
            tirage: (array) $personnage->creation_roll,
            reponses: (array) $personnage->creation_answers,
        );

        if ($corrections !== []) {
            Log::info('Fiche corrigee a la creation', [
                'personnage' => $personnage->id,
                'corrections' => $corrections,
            ]);
        }

        $nom = trim((string) ($rendu['nom'] ?? ''));

        $motDuMj = trim((string) ($rendu['message_au_joueur'] ?? ''))
            ?: trim((string) ($rendu['resume'] ?? ''));

        $personnage->forceFill([
            'creation_echanges' => [
                ...$personnage->echangesDeCreation(),
                ['de' => 'mj', 'texte' => $motDuMj !== ''
                    ? $motDuMj
                    : 'Votre fiche est prete.'],
            ],
            'name' => $nom !== '' ? $nom : $personnage->name,
            'sheet' => $fiche,
            'compact_line' => $systeme->ligneDEtat(
                $nom !== '' ? $nom : $personnage->name, $fiche,
            ),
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

        unset(
            $fiche['compact_line'],
            $fiche['appearance'],
            $fiche['nom'],
            // Il part dans le dialogue de creation, pas dans la fiche.
            $fiche['message_au_joueur'],
        );

        // Le resume reste dans la fiche : c'est le seul endroit ou le joueur
        // retrouve l'intention de son personnage.
        $fiche['resume'] = trim((string) ($rendu['resume'] ?? '')) ?: null;

        return $fiche;
    }

    /**
     * Pourquoi la fiche n'est pas arrivee, dit au joueur.
     *
     * « Le MJ n'a pas rendu de fiche » n'aide personne : on ne sait ni quoi
     * corriger, ni si relancer servira a quelque chose. Les deux causes
     * reelles sont identifiables, et l'une d'elles est invisible autrement.
     */
    private function raisonDeLEchec(NarrationResult $resultat): string
    {
        // Le piege : une cle ajoutee au .env sans redemarrer les conteneurs.
        // Le worker garde la configuration lue a son demarrage et continue
        // de servir des reponses toutes faites. Rien ne le signalait.
        if ($resultat->modele === FakeNarrationProvider::NOM) {
            return 'Aucune cle d\'API active dans le worker : c\'est le faux '
                .'fournisseur qui a repondu. Renseignez ANTHROPIC_API_KEY dans '
                .'le .env puis lancez `make cle`, et relancez la creation.';
        }

        // Le reglage `max_tokens` de la partie ne s'applique PAS ici : la
        // creation de fiche a son propre plafond. L'ancien message y envoyait
        // le joueur, qui pouvait le pousser au maximum sans aucun effet.
        if ($resultat->estTronquee()) {
            return 'La fiche a ete coupee avant la fin : elle depasse le '
                .'plafond de '.SheetPromptBuilder::MAX_TOKENS.' tokens propre '
                .'a la creation. Ce plafond est dans le code, pas dans les '
                .'reglages de la partie. Relancer peut suffire ; si l\'echec '
                .'se repete, c\'est la constante qu\'il faut relever.';
        }

        return 'Le MJ n\'a pas rendu de fiche complete. Vous pouvez relancer.';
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
