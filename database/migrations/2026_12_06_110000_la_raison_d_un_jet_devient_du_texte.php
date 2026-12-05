<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La raison d'un jet est un TEXTE, pas une etiquette.
 *
 * Le projet demande au MJ d'ecrire la table des issues dans la raison
 * (« 1-10 rien ; 11-20 traces perdues ; 21-30 un detail ; 31+ un danger »),
 * et le fil l'affiche en entier : c'est elle qui donne son sens au
 * resultat. Or la colonne etait un varchar(255) : au premier MJ qui
 * obeissait vraiment a la consigne, l'insertion echouait, et le tour paye
 * passait en echec (constate sur Sonnet, banc du 5 decembre 2026).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dice_rolls', function (Blueprint $table): void {
            $table->text('reason')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('dice_rolls', function (Blueprint $table): void {
            $table->string('reason')->nullable()->change();
        });
    }
};
