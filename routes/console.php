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

// La relance douce des tables asynchrones : un tour ouvert depuis trop
// longtemps rappelle par courriel les joueurs qu'on attend, une fois par
// tour et par joueur. Chaque heure suffit, le seuil est en heures.
Schedule::command('jdr:relancer-absents')
    ->hourly()
    ->withoutOverlapping();

// La corbeille des parties : sept jours pour se raviser ou exporter ses
// donnees, mais UNE HEURE seulement quand l'hote est seul a sa table
// (personne d'autre n'est concerne). D'ou la cadence horaire : une purge
// nocturne ferait attendre un jour ce qui en promettait une.
Schedule::command('jdr:purger-parties')
    ->hourly()
    ->withoutOverlapping();

// Les restes techniques ont une echeance, comme la page de confidentialite
// le promet : les details d'erreur d'ai_calls (du JSON libre qui peut citer
// du texte de jeu) partent apres un mois, les sessions expirees (adresse IP,
// navigateur) ne trainent pas derriere la loterie du ramasse-miettes.
Schedule::command('jdr:purger-journaux')
    ->dailyAt('05:00')
    ->withoutOverlapping();

// La facture reelle d'Anthropic contre notre estimation, chaque matin :
// un tarif mal recopie dans `ai_prices` fausserait toute la rentabilite en
// silence, et c'est exactement arrive avec Sonnet 5. Sans
// ANTHROPIC_ADMIN_KEY, la commande le dit et sort sans bruit.
Schedule::command('jdr:rapprocher-depense')
    ->dailyAt('07:00')
    ->withoutOverlapping();

// La sauvegarde de la base N'EST PAS ici, et ce n'est pas un oubli : le
// client MySQL d'Alpine est celui de MariaDB, qui ne sait pas s'authentifier
// aupres de MySQL 8. Le dump part donc du conteneur mysql lui-meme, appele
// par `docker/sauvegarder.sh` depuis le cron de la machine.
