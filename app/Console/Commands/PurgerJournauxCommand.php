<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AiCall;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tient la promesse « conserves brievement » de la page de confidentialite.
 *
 * Deux restes techniques survivaient sans echeance :
 *
 * - `ai_calls.error_payload` est un JSON libre, ecrit au moment d'un echec
 *   pour le diagnostiquer : il peut citer des extraits de requete, donc du
 *   texte de jeu. Un mois couvre tout diagnostic reel ; au-dela, on garde la
 *   ligne comptable (tokens, cout, statut) et on vide le detail.
 * - la table `sessions` (pilote `database`, celui du developpement) porte
 *   l'adresse IP et le navigateur de chaque session. Laravel ne la purge
 *   qu'a la loterie du ramasse-miettes ; ici c'est deterministe. En
 *   production les sessions vivent dans Redis et expirent d'elles-memes.
 */
class PurgerJournauxCommand extends Command
{
    protected $signature = 'jdr:purger-journaux
                            {--jours= : Age au-dela duquel le detail d une erreur part, en jours}';

    protected $description = 'Vide les details d erreur anciens d ai_calls et les sessions expirees';

    public function handle(): int
    {
        $jours = (int) ($this->option('jours') ?? 30);

        // Zero vaut « jamais purger », comme partout dans la configuration
        // du jeu.
        if ($jours <= 0) {
            $this->comment('Retention desactivee (0) : rien a faire.');

            return self::SUCCESS;
        }

        $vides = AiCall::query()
            ->whereNotNull('error_payload')
            ->where('created_at', '<', now()->subDays($jours))
            ->update(['error_payload' => null]);

        $this->info("{$vides} details d'erreur vides au-dela de {$jours} jours.");

        if (Schema::hasTable('sessions')) {
            $duree = (int) config('session.lifetime', 120);

            $expirees = DB::table('sessions')
                ->where('last_activity', '<', now()->subMinutes($duree)->getTimestamp())
                ->delete();

            $this->info("{$expirees} sessions expirees supprimees.");
        }

        return self::SUCCESS;
    }
}
