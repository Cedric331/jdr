<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le systeme de jeu est porte par la VERSION DE REGLES, pas par la partie.
 *
 * Une partie epingle sa version pour que son passe ne change pas sous elle,
 * et le jeu auquel on joue fait partie de ce passe. Le poser sur la partie
 * laisserait un import mal range faire arbitrer une table de la Terre du
 * Milieu par le moteur de D&D, sans que personne ait de quoi s'en apercevoir.
 *
 * Le slug ne suffisait pas : il identifie une LIGNEE de versions
 * (« terre-du-milieu », « dnd5e-srd »), et rien n'interdit demain deux
 * lignees servies par le meme moteur, une campagne maison batie sur D&D par
 * exemple. Le moteur se designe donc a part.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rulesets', function (Blueprint $table) {
            $table->string('systeme', 64)->after('slug');
            $table->index('systeme');
        });

        // L'existant est de la Terre du Milieu : c'est le seul jeu ecrit a
        // ce jour. Un defaut de colonne ferait entrer les prochains imports
        // en silence sous ce systeme ; on remplit, puis on laisse la colonne
        // exiger une valeur.
        DB::table('rulesets')->update(['systeme' => 'terre-du-milieu']);
    }

    public function down(): void
    {
        Schema::table('rulesets', function (Blueprint $table) {
            $table->dropIndex(['systeme']);
            $table->dropColumn('systeme');
        });
    }
};
