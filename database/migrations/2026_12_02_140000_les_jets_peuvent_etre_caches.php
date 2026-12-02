<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le jet cache de la section 16.
 *
 * Pour tout ce que le personnage ne peut pas savoir, etre suivi, remarquer
 * un piege, deviner un mensonge, le MJ lance en SECRET. Sans cela, demander
 * un jet revenait a annoncer qu'il se passait quelque chose, et un echec
 * prouvait qu'il n'y avait rien : l'information fuyait par les regles
 * elles-memes.
 *
 * Deux colonnes, et la seconde est la plus importante. Un jet cache qui ne
 * se revele jamais rendrait les des invérifiables, ce que la section 1
 * interdit formellement. `revealed_at` est donc la promesse que la table
 * verra tout, plus tard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dice_rolls', function (Blueprint $table): void {
            // `secret` et non `hidden` : `$hidden` est une propriete
            // d'Eloquent, celle des attributs masques a la serialisation.
            // Une colonne de ce nom n'est jamais lue, `$jet->hidden` rendant
            // le tableau du modele au lieu de la valeur en base. Silencieux,
            // et faux partout.
            $table->boolean('secret')->default(false)->after('reason');
            $table->timestamp('revealed_at')->nullable()->after('secret');

            // Le fil demande « les jets visibles de cette partie » a chaque
            // rendu de la salle : c'est la requete la plus frequente sur
            // cette table.
            $table->index(['campaign_id', 'secret', 'revealed_at']);
        });
    }

    public function down(): void
    {
        Schema::table('dice_rolls', function (Blueprint $table): void {
            $table->dropIndex(['campaign_id', 'secret', 'revealed_at']);
            $table->dropColumn(['secret', 'revealed_at']);
        });
    }
};
