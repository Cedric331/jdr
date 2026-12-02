<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deux garde-fous d'unicite autour des appels factures.
 *
 * `opening_claimed_at` et `conclusion_claimed_at` : les jobs d'ouverture et
 * de conclusion se verifiaient (« statut brouillon », « pas deja terminee »)
 * mais rien n'etait atomique entre deux workers : deux clics rapprochees ou
 * deux dispatchs concurrents payaient deux fois le meme appel. Le job qui
 * reclame la date gagne, l'autre s'arrete.
 *
 * L'unicite sur `chronicle_entries.character_id` ferme la meme course du
 * cote de la Chronique : un personnage n'y laisse qu'UNE trace.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->timestamp('opening_claimed_at')->nullable()->after('opening_error');
            $table->timestamp('conclusion_claimed_at')->nullable()->after('opening_claimed_at');
        });

        Schema::table('chronicle_entries', function (Blueprint $table) {
            $table->unique('character_id');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn(['opening_claimed_at', 'conclusion_claimed_at']);
        });

        Schema::table('chronicle_entries', function (Blueprint $table) {
            $table->dropUnique(['character_id']);
        });
    }
};
