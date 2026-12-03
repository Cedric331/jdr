<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La Chronique du monde se cloisonne par jeu.
 *
 * Elle est la seule chose qui franchit la frontiere d'une partie : ce que
 * les anciens personnages ont fait reste vrai pour les suivants. Mais « les
 * suivants » ne veut rien dire d'un jeu a l'autre. Sans cette colonne, la
 * chute d'un Dunadan serait recopiee dans le `world_prompt` d'une campagne
 * de Faerun, et le MJ la tiendrait pour ETABLIE : c'est exactement ce que
 * la Chronique promet, et ce qui la rend dangereuse hors de son monde.
 *
 * Le systeme est fige a l'ECRITURE, comme le reste de l'entree. Le relire
 * par la partie au moment de la lecture ferait changer le passe d'une
 * campagne terminee si sa version de regles bougeait apres coup.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chronicle_entries', function (Blueprint $table) {
            $table->string('systeme', 64)->after('campaign_id');
            $table->index('systeme');
        });

        // Tout l'existant vient de la Terre du Milieu, le seul jeu ecrit a
        // ce jour. On le lit sur la version de regles de la partie plutot
        // que de l'ecrire en dur : c'est la meme verite, prise a sa source.
        DB::table('chronicle_entries')->update([
            'systeme' => DB::raw(
                '(SELECT r.systeme FROM campaigns c '
                .'JOIN rulesets r ON r.id = c.ruleset_id '
                .'WHERE c.id = chronicle_entries.campaign_id)'
            ),
        ]);

        // Une entree orpheline garderait une chaine vide et n'apparaitrait
        // alors dans aucune partie : mieux vaut la rendre au jeu d'origine.
        DB::table('chronicle_entries')
            ->whereNull('systeme')
            ->orWhere('systeme', '')
            ->update(['systeme' => 'terre-du-milieu']);
    }

    public function down(): void
    {
        Schema::table('chronicle_entries', function (Blueprint $table) {
            $table->dropIndex(['systeme']);
            $table->dropColumn('systeme');
        });
    }
};
