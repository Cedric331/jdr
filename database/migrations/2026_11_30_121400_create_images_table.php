<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module images (OpenAI) — pose des la v1, ETEINT par defaut.
 *
 * La table existe pour que le module puisse etre allume en phase 4 sans
 * migration ni refonte. Tant que les deux interrupteurs (global et par
 * partie) ne sont pas actifs, rien ne l'ecrit, et surtout le champ
 * `demande_image` n'apparait PAS dans le schema de `cloturer_tour` : le
 * module n'ajoute alors pas un seul token au prompt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('turn_id')->nullable()
                ->constrained()->nullOnDelete();
            $table->foreignId('character_id')->nullable()
                ->constrained()->nullOnDelete();

            // Prompt redige par l'IA dans sa reponse habituelle, puis complete
            // cote serveur avec le style visuel de la partie et l'apparence
            // des personnages presents.
            $table->text('prompt');

            $table->string('provider')->default('openai');
            $table->string('path')->nullable();

            $table->enum('status', ['en_attente', 'generee', 'echouee'])
                ->default('en_attente');

            $table->decimal('cost_usd', 12, 6)->default(0);

            // Demandee par le MJ aux moments forts, ou par un joueur via le
            // bouton « Illustrer cette scene ». Meme quota dans les deux cas.
            $table->enum('requested_by', ['mj', 'joueur'])->default('mj');
            $table->foreignId('requested_by_user_id')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['campaign_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('images');
    }
};
