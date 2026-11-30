<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Systemes de regles, versionnes.
 *
 * Un import ne modifie JAMAIS une ligne existante : il cree une nouvelle
 * version. Une partie epingle sa version via `campaigns.ruleset_id`, et n'est
 * donc jamais perturbee par une evolution des regles au milieu d'une seance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rulesets', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->unsignedInteger('version')->default(1);
            $table->string('label');

            // Regles condensees injectees dans le bloc systeme du prompt, a
            // chaque tour. Redigees a la main, jamais generees par l'API.
            // Cible : environ 1 500 tokens.
            $table->longText('core_prompt');
            $table->unsignedInteger('core_prompt_tokens')->default(0);

            // Provenance de l'import, pour detecter qu'un fichier a change
            // sans avoir ete reimporte.
            $table->string('source_path')->nullable();
            $table->string('source_hash', 64)->nullable();

            $table->foreignId('parent_id')->nullable()
                ->constrained('rulesets')->nullOnDelete();

            // Tant qu'une version n'est pas publiee, elle n'est proposee a
            // aucune partie.
            $table->timestamp('published_at')->nullable();

            $table->timestamps();

            $table->unique(['slug', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rulesets');
    }
};
