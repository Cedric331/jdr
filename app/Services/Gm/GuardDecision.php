<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Models\AiCall;
use App\Models\AiModel;

/**
 * Verdict de CostGuard avant un appel.
 */
final readonly class GuardDecision
{
    public function __construct(
        public bool $autorise,
        public AiModel $modele,
        public AiCall $trace,
        public float $coutEstime,
        public ?string $raison = null,
        public bool $modeleRetrograde = false,
        public bool $alerte = false,
    ) {}
}
