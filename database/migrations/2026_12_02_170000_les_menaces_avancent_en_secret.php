<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les jauges secretes des menaces (regles, sections 16 et 22).
 *
 * « Chaque grande menace a une jauge secrete de 4 a 6 etapes, qui avance
 * avec le temps et les echecs du joueur. Quand elle est pleine, la menace
 * frappe, que le joueur s'y soit prepare ou non. »
 *
 * C'est ce qui fait qu'un monde continue de tourner quand les joueurs
 * regardent ailleurs. Sans compteur, le MJ decide a chaque fois s'il est
 * temps, et une menace annoncee au premier tour n'arrive jamais.
 *
 * Sur la partie et non dans une table a part : comme `combat` et `temps`,
 * c'est un etat que le serveur tient POUR LE MJ, qu'il lui rend a chaque
 * tour, et qui ne quitte jamais le serveur en direction des joueurs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->json('threats')->nullable()->after('temps');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropColumn('threats');
        });
    }
};
