<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comment eteindre la reflexion, modele par modele.
 *
 * Le booleen `reflexion_active_par_defaut` disait QU'IL FALLAIT l'eteindre.
 * Il ne disait pas COMMENT, et la facon change d'une generation a l'autre :
 * les modeles anciens acceptent `thinking.type = disabled`, les recents le
 * REFUSENT par une erreur 400 et demandent `adaptive`, le volume de
 * reflexion se reglant alors par `output_config.effort`.
 *
 * Cette caracteristique appartient au modele, donc au registre, pas a une
 * condition ecrite en dur dans le constructeur de requete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_models', function (Blueprint $table) {
            $table->enum('mode_reflexion', ['disabled', 'adaptive'])
                ->default('disabled')
                ->after('supporte_reflexion');
        });
    }

    public function down(): void
    {
        Schema::table('ai_models', function (Blueprint $table) {
            $table->dropColumn('mode_reflexion');
        });
    }
};
