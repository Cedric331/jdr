<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jets de des.
 *
 * Les des sont TOUJOURS lances par le serveur, jamais par l'IA (regles,
 * section 1 : « tous les jets sont faits avec un script et affiches »). Cette
 * table est la trace qui prouve qu'un resultat n'a pas ete invente.
 *
 * La difficulte est annoncee AVANT le jet : elle est donc enregistree meme
 * quand le jet echoue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dice_rolls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('turn_id')->nullable()
                ->constrained()->nullOnDelete();
            $table->foreignId('character_id')->nullable()
                ->constrained()->nullOnDelete();

            $table->string('expression');

            // Detail de chaque de, pour pouvoir reafficher le jet tel quel.
            $table->json('results');

            $table->integer('modifier')->default(0);
            $table->integer('total');
            $table->unsignedSmallInteger('difficulty')->nullable();

            // Un 20 naturel et un 1 naturel ne sont pas de simples extremes :
            // ils declenchent des effets propres (regles, section 3).
            $table->boolean('critical_success')->default(false);
            $table->boolean('critical_failure')->default(false);

            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['campaign_id', 'created_at']);
            $table->index('turn_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dice_rolls');
    }
};
