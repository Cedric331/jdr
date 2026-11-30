<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les reponses aux sept questions de creation (regles, section 2.1).
 *
 * `creation_brief` ne gardait qu'un texte libre : le joueur devait deviner
 * seul qu'il fallait preciser son peuple, son epoque, sa motivation. Les
 * regles, elles, posent SEPT questions precises. Les garder structurees
 * permet de reafficher le formulaire rempli lors d'une retouche, et
 * d'imposer au serveur le peuple choisi plutot que celui que l'IA a cru
 * comprendre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->json('creation_answers')->nullable()->after('creation_brief');
        });
    }

    public function down(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->dropColumn('creation_answers');
        });
    }
};
