<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L'epilogue se suit comme l'ouverture : entre le clic sur « Terminer » et
 * la fin du job, l'hote n'avait AUCUN indicateur pendant parfois une
 * minute, et ne savait pas si son geste avait pris. Memes colonnes que
 * `opening_requested_at` / `opening_error`, meme mecanique. Le verrou
 * `conclusion_claimed_at`, lui, reste ce qu'il est : un verrou de worker,
 * pas un etat d'affichage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->timestamp('conclusion_requested_at')->nullable()->after('conclusion_claimed_at');
            $table->text('conclusion_error')->nullable()->after('conclusion_requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropColumn(['conclusion_requested_at', 'conclusion_error']);
        });
    }
};
