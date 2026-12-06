<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le tour de table est l'architecture parfaite du jeu LENT : chacun joue
 * quand il peut, le MJ resout quand tout le monde a parle. Il ne manquait
 * qu'un courriel sobre, « la table vous attend ».
 *
 * L'horodatage sur la participation garantit UNE relance par joueur et
 * par tour : sans lui, la commande planifiee harcelerait chaque heure.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('turn_user', function (Blueprint $table): void {
            $table->timestamp('relance_envoyee_at')->nullable()->after('ready_at');
        });
    }

    public function down(): void
    {
        Schema::table('turn_user', function (Blueprint $table): void {
            $table->dropColumn('relance_envoyee_at');
        });
    }
};
