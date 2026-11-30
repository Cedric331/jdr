<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historique des fiches.
 *
 * Chaque modification envoyee par `cloturer_tour` et acceptee par le serveur
 * laisse une trace ici. C'est ce qui permet de revenir en arriere depuis
 * Filament quand l'IA s'est trompee, et de prouver qu'un PV n'a pas ete
 * invente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('character_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->foreignId('turn_id')->nullable()
                ->constrained()->nullOnDelete();

            // Le differentiel applique, pas la fiche entiere.
            $table->json('diff');

            $table->string('reason')->nullable();

            // `mj` quand la modification vient de cloturer_tour, `admin`
            // quand elle vient d'une correction manuelle dans Filament.
            $table->enum('source', ['mj', 'admin', 'systeme'])->default('mj');

            $table->timestamps();

            $table->index(['character_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('character_revisions');
    }
};
