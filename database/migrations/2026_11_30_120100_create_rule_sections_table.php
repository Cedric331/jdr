<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Regles detaillees, une ligne par section du document source.
 *
 * Elles ne sont JAMAIS injectees dans le prompt : l'IA va les chercher au
 * besoin avec l'outil `consulter_regle`, qui interroge l'index FULLTEXT.
 * C'est ce qui permet de tenir le bloc systeme sous les 3 000 tokens.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rule_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ruleset_id')->constrained()->cascadeOnDelete();

            $table->string('slug');
            $table->string('title');
            $table->longText('content');

            // Estime hors ligne, sans appel a l'API.
            $table->unsignedInteger('token_count')->default(0);

            $table->unsignedInteger('order')->default(0);
            $table->string('content_hash', 64)->nullable();

            $table->timestamps();

            $table->unique(['ruleset_id', 'slug']);
            $table->index(['ruleset_id', 'order']);
        });

        // InnoDB supporte FULLTEXT depuis MySQL 5.6 ; c'est le moteur de
        // recherche de l'outil `consulter_regle`.
        Schema::table('rule_sections', function (Blueprint $table) {
            $table->fullText(['title', 'content'], 'rule_sections_fulltext');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rule_sections');
    }
};
