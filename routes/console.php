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
