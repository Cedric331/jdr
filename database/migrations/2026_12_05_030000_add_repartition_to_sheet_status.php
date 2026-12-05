<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Le tirage de D&D devient un capital a repartir (5 decembre 2026) : la
 * fiche connait un etat de plus, des tires mais points pas encore places,
 * entre le formulaire et l'envoi au MJ.
 *
 * `ALTER ... MODIFY` plutot que Schema::table : changer les valeurs d'une
 * colonne enum n'est pas porte par le constructeur de schema de Laravel.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'ALTER TABLE characters MODIFY sheet_status '
            ."ENUM('repartition', 'en_attente', 'prete', 'echec') "
            ."NOT NULL DEFAULT 'en_attente'"
        );
    }

    public function down(): void
    {
        // Les fiches encore en repartition n'ont rien paye : les ramener en
        // attente redeclencherait une generation, les ramener en echec rend
        // la main au joueur sans rien casser.
        DB::statement(
            "UPDATE characters SET sheet_status = 'echec' WHERE sheet_status = 'repartition'"
        );

        DB::statement(
            'ALTER TABLE characters MODIFY sheet_status '
            ."ENUM('en_attente', 'prete', 'echec') "
            ."NOT NULL DEFAULT 'en_attente'"
        );
    }
};
