<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Une entree de regles cesse d'etre un CHAPITRE.
 *
 * Les regles de la Terre du Milieu tiennent en 23 sections : rendre un
 * chapitre entier quand le MJ demande la charge portee coutait peu. D&D en
 * compte 1 538, et rendre les dix mille tokens du chapitre des sorts pour
 * une question sur Boule de feu serait un gachis pur, paye a chaque
 * consultation et relu a chaque aller-retour.
 *
 * Une entree devient donc UNE chose : un sort, un monstre, un objet, un
 * etat. Elle s'adresse par `categorie` + `cle`, et la cle est stable d'une
 * version a l'autre : c'est ce qui permet au MJ d'en demander plusieurs en
 * un seul appel plutot que de chercher a l'aveugle.
 *
 * `donnees` porte le meme contenu sous sa forme CALCULABLE. Le Markdown est
 * ce que le MJ lit, le JSON ce que le serveur compte : les emplacements de
 * sorts d'un niveau, la CA d'une armure, les degats d'une arme. Les separer
 * en deux tables ferait deux identites pour une seule chose, et rien ne
 * garantirait qu'elles restent du meme import.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rule_sections', function (Blueprint $table) {
            // « Sort », « Monstre », « Objet magique »... Le libelle du pack,
            // pas un enum : une categorie nouvelle ne doit pas demander une
            // migration, elle arrive avec un import.
            $table->string('categorie', 48)->after('ruleset_id');

            // L'adresse stable d'une entree a l'interieur de sa categorie.
            $table->string('cle', 96)->after('categorie');

            // Le nom affiche, et son original. L'anglais sert au MJ, qui
            // connait ce jeu sous ses noms d'origine et les emploiera.
            $table->string('nom_fr', 200)->after('cle');
            $table->string('nom_en', 200)->nullable()->after('nom_fr');

            // La forme calculable, quand l'entree en a une.
            $table->json('donnees')->nullable()->after('content');

        });

        // L'existant est un chapitre des regles de la Terre du Milieu : il
        // garde son slug pour cle, et devient adressable sans rien perdre.
        //
        // AVANT l'index unique, et pas apres : MySQL remplit une colonne
        // NOT NULL ajoutee a une table peuplee avec la chaine vide, et
        // vingt-trois lignes adressees ('', '') ne sont pas uniques.
        DB::table('rule_sections')->update([
            'categorie' => 'Règle',
            'cle' => DB::raw('slug'),
            'nom_fr' => DB::raw('title'),
        ]);

        Schema::table('rule_sections', function (Blueprint $table) {
            $table->unique(['ruleset_id', 'categorie', 'cle'], 'rule_sections_adresse');
            $table->index(['ruleset_id', 'categorie']);
        });
    }

    public function down(): void
    {
        Schema::table('rule_sections', function (Blueprint $table) {
            $table->dropUnique('rule_sections_adresse');
            $table->dropIndex(['ruleset_id', 'categorie']);
            $table->dropColumn(['categorie', 'cle', 'nom_fr', 'nom_en', 'donnees']);
        });
    }
};
