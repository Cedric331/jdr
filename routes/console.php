<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Taches planifiees
|--------------------------------------------------------------------------
*/

// Un tour dont le minuteur a expire doit partir en resolution meme si plus
// personne n'a la page ouverte.
Schedule::command('jdr:resoudre-tours-expires')
    ->everyMinute()
    ->withoutOverlapping();

// Le WAV n'est pas compresse : sans menage, le disque se remplit en silence
// et la panne arrive un soir de partie. De nuit, quand personne ne joue.
Schedule::command('jdr:purger-voix')
    ->dailyAt('04:30')
    ->withoutOverlapping();

// La sauvegarde de la base N'EST PAS ici, et ce n'est pas un oubli : le
// client MySQL d'Alpine est celui de MariaDB, qui ne sait pas s'authentifier
// aupres de MySQL 8. Le dump part donc du conteneur mysql lui-meme, appele
// par `docker/sauvegarder.sh` depuis le cron de la machine.
