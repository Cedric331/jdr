<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grille tarifaire.
 *
 * LES TARIFS NE SONT JAMAIS CODES EN DUR. Ils vivent ici, modifiables dans
 * Filament, et `CostCalculator` les lit pour convertir les compteurs de
 * tokens renvoyes par l'API en cout reel.
 *
 * Les prix sont exprimes par MILLION de tokens, comme les grilles publiques.
 * `effective_from` permet de garder l'historique : un appel passe reste
 * chiffre au tarif en vigueur ce jour-la, meme apres un changement de prix.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_prices', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->string('model');

            $table->decimal('input_usd_per_mtok', 10, 4)->default(0);
            $table->decimal('output_usd_per_mtok', 10, 4)->default(0);

            // L'ecriture en cache coute plus cher que l'entree normale
            // (x1,25 pour 5 minutes, x2 pour 1 heure), la lecture environ
            // dix fois moins. C'est tout l'interet du prompt en couches.
            $table->decimal('cache_write_5m_usd_per_mtok', 10, 4)->default(0);
            $table->decimal('cache_write_1h_usd_per_mtok', 10, 4)->default(0);
            $table->decimal('cache_read_usd_per_mtok', 10, 4)->default(0);

            // Module images, inutilise tant qu'il est eteint.
            $table->decimal('image_usd_per_unit', 10, 4)->nullable();

            // L'API Batch applique une remise ; appliquee par CostCalculator
            // quand l'appel est parti en lot.
            $table->decimal('batch_multiplier', 4, 2)->default(0.50);

            $table->date('effective_from');
            $table->string('note')->nullable();

            $table->timestamps();

            $table->unique(['provider', 'model', 'effective_from']);
            $table->index(['provider', 'model']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_prices');
    }
};
