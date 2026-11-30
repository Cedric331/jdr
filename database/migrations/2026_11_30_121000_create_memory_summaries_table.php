<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Memoire resumee : le troisieme bloc du prompt.
 *
 * Deux niveaux seulement :
 *  - `scene`    : resume de la scene en cours ;
 *  - `campagne` : « l'histoire jusqu'ici », environ 600 tokens maximum.
 *
 * Les faits durables (PNJ, lieux, objets, quetes) ne sont PAS repetes ici :
 * ils vivent dans `journal_entries` et se consultent par outil.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memory_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scene_id')->nullable()
                ->constrained()->cascadeOnDelete();

            $table->enum('level', ['scene', 'campagne']);
            $table->longText('content');

            // Bornes de ce qui a ete absorbe, pour savoir ou reprendre au
            // prochain compactage.
            $table->foreignId('from_message_id')->nullable()
                ->constrained('messages')->nullOnDelete();
            $table->foreignId('to_message_id')->nullable()
                ->constrained('messages')->nullOnDelete();

            $table->unsignedInteger('token_count')->default(0);

            // Un resume corrige a la main dans Filament ne doit pas etre
            // ecrase par le prochain compactage automatique.
            $table->boolean('locked')->default(false);

            $table->timestamps();

            $table->index(['campaign_id', 'level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memory_summaries');
    }
};
