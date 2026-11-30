<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use App\Enums\AiUsage;
use App\Enums\ImageStatus;
use App\Events\ImageReady;
use App\Models\AiCall;
use App\Models\AiModel;
use App\Models\Image;
use App\Services\Ai\Contracts\ImageProvider;
use App\Services\Ai\Pricing\CostCalculator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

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

        if (! $fournisseur->estActif($campagne)) {
            $image->update(['status' => ImageStatus::Echouee]);

            return;
        }

        $chemin = $fournisseur->generer($campagne, $image->prompt);

        if ($chemin === null) {
            $image->update(['status' => ImageStatus::Echouee]);

            return;
        }

        $modele = AiModel::defautPour(AiUsage::Image);

        $cout = $calculateur->cout(
            provider: $modele?->provider ?? 'openai',
            modele: $modele?->model_id ?? 'image',
            images: 1,
        );

        $image->update([
            'path' => $chemin,
            'status' => ImageStatus::Generee,
            'cost_usd' => $cout,
        ]);

        // Mesure au meme endroit que le reste : le cout des images ne doit
        // pas vivre dans un coin separe.
        AiCall::create([
            'campaign_id' => $campagne->id,
            'turn_id' => $image->turn_id,
            'provider' => $modele?->provider ?? 'openai',
            'model' => $modele?->model_id ?? 'image',
            'purpose' => AiPurpose::Image,
            'images' => 1,
            'cost_usd' => $cout,
            'status' => AiCallStatus::Ok,
        ]);

        ImageReady::dispatch($image);
    }
}
