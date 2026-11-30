<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tours de table.
 *
 * Un tour = un seul appel a l'API. `lock_token` materialise le verrou pris
 * par ResoudreTourJob : il garantit qu'un tour n'est jamais resolu deux fois,
 * donc qu'on ne paie jamais deux fois le meme tour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('turns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scene_id')->constrained()->cascadeOnDelete();

            $table->unsignedInteger('number');
            $table->enum('status', ['ouvert', 'en_resolution', 'resolu', 'echoue'])
                ->default('ouvert');

            $table->timestamp('opened_at')->nullable();

            // Date de la premiere validation : le minuteur part de la, pas de
            // l'ouverture du tour.
            $table->timestamp('first_ready_at')->nullable();
            $table->timestamp('resolved_at')->nullable();

            $table->string('lock_token', 64)->nullable();
            $table->unsignedTinyInteger('resolution_attempts')->default(0);

            $table->timestamps();

            $table->unique(['campaign_id', 'number']);
            $table->index(['campaign_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('turns');
    }
};
