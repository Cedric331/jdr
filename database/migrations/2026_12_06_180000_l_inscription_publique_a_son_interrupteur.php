<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * L'inscription publique s'ouvre, et elle a son interrupteur.
 *
 * Jusqu'ici on n'entrait que par un lien d'invitation. L'inscription
 * ouverte est une decision de produit (6 decembre 2026), mais ouvrir et
 * refermer la porte reste un geste d'administration, pas un deploiement :
 * meme principe que les images et la voix payante.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('app_settings')->insert([
            // Ouverte d'emblee : c'est pour cela qu'elle existe. Refermer
            // se fait depuis Filament, et la route disparait aussitot.
            'cle' => 'inscription_publique',
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('app_settings')->where('cle', 'inscription_publique')->delete();
    }
};
