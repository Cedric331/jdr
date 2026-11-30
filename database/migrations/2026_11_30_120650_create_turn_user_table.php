<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Qui a valide son tour, et qui est encore attendu.
 *
 * Le tour se resout quand tous les joueurs ACTIFS ont valide ou passe. Il se
 * resout aussi quand le minuteur expire apres la premiere validation, ou
 * quand l'hote force la resolution.
 *
 * Une ligne est creee pour chaque joueur actif a l'ouverture du tour : c'est
 * ce qui permet d'afficher « on attend encore Elwen » sans calcul.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('turn_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turn_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->enum('status', ['en_attente', 'valide', 'passe'])
                ->default('en_attente');

            $table->timestamp('ready_at')->nullable();
            $table->timestamps();

            $table->unique(['turn_id', 'user_id']);
            $table->index(['turn_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('turn_user');
    }
};
