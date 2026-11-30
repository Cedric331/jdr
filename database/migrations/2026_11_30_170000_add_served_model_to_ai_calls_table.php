<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le modele qui a REPONDU, a cote de celui qu'on a demande.
 *
 * Les deux different plus souvent qu'on ne croit : l'API sert parfois un
 * identifiant date, et le faux fournisseur se nomme lui-meme. Confondre les
 * deux rendait impossible de voir qu'une seance entiere avait ete jouee
 * sans cle, par des reponses toutes faites.
 *
 * La facturation, elle, suit le modele DEMANDE : c'est lui qui a une ligne
 * dans `ai_prices`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_calls', function (Blueprint $table) {
            $table->string('served_model')->nullable()->after('model');
        });
    }

    public function down(): void
    {
        Schema::table('ai_calls', function (Blueprint $table) {
            $table->dropColumn('served_model');
        });
    }
};
