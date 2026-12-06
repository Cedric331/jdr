<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les reglages de lecture suivent le COMPTE, plus seulement le navigateur.
 *
 * Theme, taille du recit, largeurs et polices etaient gardes dans le
 * navigateur : un joueur sur deux appareils les refaisait deux fois. Le
 * navigateur reste la source immediate (aucun aller-retour pour lire), le
 * compte en garde une copie : a la connexion sur un autre appareil, elle
 * reprend la main.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('reglages_lecture')->nullable()->after('is_admin');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('reglages_lecture');
        });
    }
};
