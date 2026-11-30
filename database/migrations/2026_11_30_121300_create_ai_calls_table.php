<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mesure de chaque appel a une API d'IA. Sans exception.
 *
 * C'est la table qui rend le cout visible et verifiable. Elle est ecrite
 * deux fois :
 *  - AVANT l'appel, par CostGuard, avec l'estimation et le statut `refuse`
 *    si le plafond est atteint ;
 *  - APRES l'appel, avec les compteurs reels renvoyes par l'API.
 *
 * Garder l'estimation a cote du reel permet de verifier que CostGuard ne
 * sous-estime pas, donc qu'un plafond ne peut pas etre franchi par surprise.
 *
 * `cache_read_tokens / input_tokens` est l'indicateur principal du projet :
 * on vise plus de 60 % de lecture depuis le cache.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_calls', function (Blueprint $table) {
            $table->id();

            $table->foreignId('campaign_id')->nullable()
                ->constrained()->nullOnDelete();
            $table->foreignId('turn_id')->nullable()
                ->constrained()->nullOnDelete();

            // Quelle version de regles tournait : une montee de version fait
            // sauter le cache une fois, et on veut pouvoir le constater.
            $table->foreignId('ruleset_id')->nullable()
                ->constrained()->nullOnDelete();

            $table->string('provider');
            $table->string('model');

            // narration, creation_fiche, ouverture_scene, compactage,
            // resume_scene, recap_seance, image.
            $table->string('purpose');

            // Empreinte de la structure du prompt : change des qu'un bloc
            // stable change, donc des que le cache saute.
            $table->string('prompt_version', 64)->nullable();

            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('images')->default(0);

            $table->decimal('estimated_cost_usd', 12, 6)->default(0);
            $table->decimal('cost_usd', 12, 6)->default(0);

            $table->unsignedInteger('latency_ms')->nullable();

            // `5m`, `1h`, ou vide si aucun point de cache n'a ete pose.
            $table->string('cache_ttl', 8)->nullable();
            $table->boolean('batched')->default(false);

            $table->enum('status', ['estime', 'ok', 'refuse', 'erreur'])
                ->default('estime');
            $table->json('error_payload')->nullable();

            $table->timestamps();

            $table->index(['campaign_id', 'created_at']);
            $table->index(['model', 'purpose']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_calls');
    }
};
