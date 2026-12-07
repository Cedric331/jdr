<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chacun choisit les courriels qu'il recoit (7 decembre 2026).
 *
 * Douze courriels sortent du jeu, et aucun ne se coupait. Deux etages,
 * comme les images et la voix : le COMPTE donne la regle generale, la
 * TABLE l'affine. Les deux sont NULL par defaut, et null veut dire
 * « tout », pour que rejoindre une partie n'exige aucun reglage.
 *
 * Rien ici ne touche aux courriels qui protegent le compte ni a celui
 * qui annonce une suppression de donnees : ceux-la ne se coupent pas,
 * et c'est le service qui le decide, pas la base.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->json('notifications')->nullable()->after('reglages_lecture');
        });

        Schema::table('campaign_user', function (Blueprint $table): void {
            $table->json('notifications')->nullable()->after('active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('notifications');
        });

        Schema::table('campaign_user', function (Blueprint $table): void {
            $table->dropColumn('notifications');
        });
    }
};
