<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le dialogue de creation entre le joueur et le MJ.
 *
 * Le joueur est libre de repondre ce qu'il veut aux questions : rien ne
 * l'empeche d'inventer un peuple qui n'existe pas en Terre du Milieu.
 * C'est au MJ de le lui dire, et au joueur de corriger. Ce va-et-vient ne
 * tenait nulle part : la fiche arrivait sans un mot d'explication.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->json('creation_echanges')->nullable()->after('creation_answers');
        });
    }

    public function down(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->dropColumn('creation_echanges');
        });
    }
};
