<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chapitres de la partie.
 *
 * La fin d'une scene declenche la reconsolidation des resumes : c'est le
 * moment ou le bloc memoire du prompt est reecrit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();

            $table->unsignedInteger('number');
            $table->string('title')->nullable();
            $table->enum('status', ['a_venir', 'en_cours', 'terminee'])
                ->default('en_cours');

            // Resume de la scene en cours : deuxieme moitie du bloc memoire.
            $table->longText('summary')->nullable();

            $table->timestamps();

            $table->unique(['campaign_id', 'number']);
            $table->index(['campaign_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scenes');
    }
};
