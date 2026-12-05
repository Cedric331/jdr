<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le prompt est un artefact PAR CLASSE DE MODELE, pas un texte universel.
 *
 * Banc d'essai du 5 decembre 2026, six tours identiques par modele contre
 * la vraie API : les fautes des modeles sous Opus ne sont pas des fautes de
 * style, ce sont des fautes de DISCIPLINE. Sonnet a lance des degats sans
 * les appliquer a la fiche et ecrit des tours entiers sans accents ; Haiku
 * a laisse fuir du meta dans la narration publique (« je vais consulter les
 * fiches »), fait agir une joueuse a sa place, et oublie `cloturer_tour`
 * sur un tour entier. Opus, lui, souffre quand on le sur-scripte : les
 * consignes de principe lui suffisent.
 *
 * Deux leviers, portes par le registre comme tout dialecte de modele :
 *
 * - `prompt_prescriptif` : le bloc systeme ajoute des regles de discipline
 *   imperatives, verifiees une par une a chaque tour ;
 * - `cloture_allegee` : le schema de `cloturer_tour` perd ses sections les
 *   plus complexes (menaces, compagnons, jets reveles, plan tactique), que
 *   les petits modeles remplissent mal et qui les detournent de l'essentiel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_models', function (Blueprint $table): void {
            $table->boolean('prompt_prescriptif')->default(false)->after('supporte_effort');
            $table->boolean('cloture_allegee')->default(false)->after('prompt_prescriptif');
        });

        DB::table('ai_models')
            ->whereIn('model_id', ['claude-sonnet-5', 'claude-haiku-4-5'])
            ->update(['prompt_prescriptif' => true]);

        DB::table('ai_models')
            ->where('model_id', 'claude-haiku-4-5')
            ->update(['cloture_allegee' => true]);
    }

    public function down(): void
    {
        Schema::table('ai_models', function (Blueprint $table): void {
            $table->dropColumn(['prompt_prescriptif', 'cloture_allegee']);
        });
    }
};
