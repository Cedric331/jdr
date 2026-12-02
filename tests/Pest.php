<?php

use App\Models\AppSetting;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Les tests unitaires n'ont pas de base de donnees, mais ils ont besoin du
// conteneur : la configuration de cout (plafonds, minimums de cache) y est
// lue.
pest()->extend(TestCase::class)
    ->in('Unit');

// InnoDB ne met son index FULLTEXT a jour qu'au commit. Ces tests tronquent
// les tables au lieu d'ouvrir une transaction, sans quoi `consulter_regle`
// et `rechercher_journal` ne pourraient tout simplement pas etre testes.
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Integration');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Bascule un interrupteur global (table app_settings).
 *
 * Par le MODELE et non par une requete : c'est l'enregistrement qui invalide
 * le cache de l'interrupteur, exactement comme la bascule de Filament.
 */
function interrupteurGlobal(string $cle, bool $actif): void
{
    $reglage = AppSetting::query()->firstOrCreate(['cle' => $cle]);
    $reglage->update(['actif' => $actif]);
}
