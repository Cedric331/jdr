<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Qui doit quoi, appel par appel.
 *
 * Le projet se destine a devenir commercial : l'hote paie, ou la table
 * partage. Dans les deux cas la decision de QUI PAIE ne peut pas vivre
 * dans la cle API, et la rotation des cles a ete chiffree et ecartee
 * (voir docs/paiement.md) : le cache d'Anthropic est par cle, et 78 % de
 * l'entree d'un tour en vient. UNE cle appelle, un REGISTRE repartit.
 *
 * Chaque ligne d'`ai_calls` facturee produit donc ses parts ici, au moment
 * ou le cout reel est connu. C'est une ecriture comptable : elle ne se
 * corrige pas, elle se compense. Et elle survit a la partie comme
 * `ai_calls` lui-meme : une dette ne disparait pas avec la table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cost_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ai_call_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Six decimales, comme ai_calls.cost_usd : un compactage Haiku
            // partage en quatre ferait zero avec moins.
            $table->decimal('amount_usd', 10, 6);

            // 'hote' ou 'partage' : le mode AU MOMENT de l'appel. Le reglage
            // de la partie peut changer en cours de route, la part deja
            // ecrite ne doit pas devenir illisible pour autant.
            $table->string('mode', 16);

            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('campaign_id');
        });
    }

    public function down(): void
    {
        Schema::drop('cost_allocations');
    }
};
