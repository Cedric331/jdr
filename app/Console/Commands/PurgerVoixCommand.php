<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Fait le menage dans l'audio du maitre du jeu.
 *
 * Piper rend du WAV, qui n'est pas compresse : une narration de 1 640
 * caracteres pese environ 4 Mo, une seance de deux heures en produit une
 * trentaine, et le chemin porte le timbre, donc deux joueurs sur deux voix
 * paient deux fois le disque. Sans menage, un VPS de 40 Go se remplit en un
 * an, en silence, et la panne arrive un soir de partie.
 *
 * Supprimer est sans risque : le fichier est nomme d'apres l'empreinte du
 * texte, donc une reecoute le resynthetise a l'identique. On ne perd que du
 * temps de calcul, jamais du contenu.
 */
class PurgerVoixCommand extends Command
{
    protected $signature = 'jdr:purger-voix
                            {--jours= : Age au-dela duquel un fichier part, en jours}
                            {--a-blanc : Montre ce qui partirait sans rien supprimer}';

    protected $description = 'Supprime les fichiers audio du MJ plus vieux que la retention';

    public function handle(): int
    {
        $jours = (int) ($this->option('jours') ?? config('jdr.voix.retention_jours', 30));

        // Zero vaut « jamais purger », comme partout ailleurs dans la
        // configuration du jeu. Une purge a zero jour effacerait l'audio du
        // tour en cours pendant que la table l'ecoute.
        if ($jours <= 0) {
            $this->comment('Retention desactivee (0) : rien a faire.');

            return self::SUCCESS;
        }

        $aBlanc = (bool) $this->option('a-blanc');
        $disque = Storage::disk((string) config('jdr.voix.disque', 'local'));
        $limite = now()->subDays($jours)->getTimestamp();

        $supprimes = 0;
        $octets = 0;

        foreach ($disque->allFiles('voix') as $fichier) {
            if ($disque->lastModified($fichier) >= $limite) {
                continue;
            }

            $octets += $disque->size($fichier);
            $supprimes++;

            if (! $aBlanc) {
                $disque->delete($fichier);
            }
        }

        $mo = round($octets / 1_048_576, 1);
        $verbe = $aBlanc ? 'partiraient' : 'supprimes';

        $this->info("{$supprimes} fichiers {$verbe} ({$mo} Mo), au-dela de {$jours} jours.");

        return self::SUCCESS;
    }
}
