<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use App\Enums\ImageStatus;
use App\Events\ImageReady;
use App\Models\AiCall;
use App\Models\Image;
use App\Services\Ai\Contracts\ImageProvider;
use App\Services\Ai\Pricing\CostCalculator;
use App\Services\Gm\RepartitionDesCouts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Genere une illustration en arriere-plan.
 *
 * La narration n'attend JAMAIS l'image : le tour est deja clos quand ce job
 * demarre. Une image ratee laisse le jeu intact.
 */
class GenererImageJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public int $imageId,
    ) {}

    public function handle(ImageProvider $fournisseur, CostCalculator $calculateur): void
    {
        $image = Image::with('campaign')->find($this->imageId);

        if ($image === null || $image->status !== ImageStatus::EnAttente) {
            return;
        }

        $campagne = $image->campaign;

        // Un echec se DIT. Marquee ratee en silence, l'illustration
        // laissait la table attendre une image qui ne viendrait jamais :
        // le joueur venait de lire « elle arrivera sans interrompre la
        // partie », et rien n'etait venu la dementir.
        if (! $fournisseur->estActif($campagne)) {
            $this->echouer($image);

            return;
        }

        $resultat = $fournisseur->generer($campagne, $image->prompt);

        if ($resultat === null) {
            $this->echouer($image);

            return;
        }

        // Le modele est celui qui a REPONDU, pas celui que le registre
        // designait : ils ont diverge en production, et le tarif cherche
        // sous un identifiant qui n'avait pas servi ne pouvait rien
        // trouver. Douze images ont ainsi ete comptees a zero.
        $cout = $calculateur->cout(
            provider: $image->provider,
            modele: $resultat->modele,
            inputTokens: $resultat->inputTokens,
            outputTokens: $resultat->outputTokens,
            // Les modeles qui ne renvoient aucun compteur facturent a
            // l'image : la grille garde un prix a l'unite pour eux.
            images: $resultat->compteEnTokens() ? 0 : 1,
        );

        if ($cout <= 0.0) {
            // Un cout nul n'est pas une image gratuite, c'est un tarif
            // manquant, et il rend MUET le garde-fou du budget images, qui
            // additionne ce meme chiffre. Il doit se voir dans les
            // journaux, pas seulement dans un total qui ne monte jamais.
            Log::warning('Illustration chiffree a zero : tarif absent de ai_prices', [
                'provider' => $image->provider,
                'modele' => $resultat->modele,
                'tokens_sortie' => $resultat->outputTokens,
            ]);
        }

        $image->update([
            'path' => $resultat->chemin,
            'status' => ImageStatus::Generee,
            'cost_usd' => $cout,
        ]);

        // Mesure au meme endroit que le reste : le cout des images ne doit
        // pas vivre dans un coin separe.
        $appel = AiCall::create([
            'campaign_id' => $campagne->id,
            'turn_id' => $image->turn_id,
            'provider' => $image->provider,
            'model' => $resultat->modele,
            'purpose' => AiPurpose::Image,
            'input_tokens' => $resultat->inputTokens,
            'output_tokens' => $resultat->outputTokens,
            'images' => 1,
            'cost_usd' => $cout,
            'status' => AiCallStatus::Ok,
        ]);

        // Une image se partage comme un tour : au moment ou son cout reel
        // est connu, et par le meme registre.
        app(RepartitionDesCouts::class)->repartir($appel);

        ImageReady::dispatch($image);
    }

    /**
     * Marque l'illustration ratee, et le fait savoir a la table.
     *
     * La raison technique reste dans les journaux, ou le fournisseur l'a
     * deja ecrite : a la table, elle n'apprendrait rien. Ce qu'elle a
     * besoin de savoir tient en un mot, qu'il n'y a plus rien a attendre.
     */
    private function echouer(Image $image): void
    {
        $image->update(['status' => ImageStatus::Echouee]);

        ImageReady::dispatch($image->fresh());
    }
}
