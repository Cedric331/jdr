<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Campaign;
use Illuminate\Console\Command;

/**
 * La corbeille des parties se vide ici, et seulement ici.
 *
 * Mettre a la corbeille ne supprime rien : la partie attend sept jours,
 * les joueurs sont prevenus par courriel et peuvent exporter leurs
 * donnees, l'hote peut se raviser. Passee l'echeance, cette commande
 * efface pour de bon ; la cascade de la base fait le reste, en epargnant
 * `ai_calls` et la Chronique, qui appartiennent a d'autres.
 */
class PurgerPartiesCommand extends Command
{
    protected $signature = 'jdr:purger-parties';

    protected $description = 'Supprime definitivement les parties dont le sejour a la corbeille est echu';

    public function handle(): int
    {
        $echues = Campaign::query()
            ->whereNotNull('pending_deletion_at')
            ->where('pending_deletion_at', '<=', now()->subDays(Campaign::JOURS_DE_CORBEILLE))
            ->get();

        foreach ($echues as $partie) {
            $titre = $partie->title;

            // delete() sur le modele, pas un delete de masse : les
            // evenements Eloquent doivent tourner, comme pour toute
            // suppression.
            $partie->delete();

            $this->info("« {$titre} » purgée.");
        }

        if ($echues->isEmpty()) {
            $this->info('Rien à purger.');
        }

        return self::SUCCESS;
    }
}
