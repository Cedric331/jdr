<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La carte distingue ce qu'on a FOULE de ce qu'on a seulement entendu.
 *
 * Deux dates, et chacune sert un trait :
 *
 * - `visited_at` sur un lieu : posee la premiere fois qu'un personnage y
 *   est place. Un lieu jamais foule, connu par oui-dire, se dessine plus
 *   pale : la carte raconte d'elle-meme ce qui reste a explorer.
 * - `traveled_at` sur une route : posee quand un deplacement la parcourt.
 *   C'est aussi ce qui rend la carte vivante avec un modele a cloture
 *   allegee (Haiku, le modele principal) : il ne declare que des
 *   POSITIONS, et les routes se deduisent des deplacements au lieu
 *   d'attendre un champ `liens` qu'il ne voit pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('map_places', function (Blueprint $table): void {
            $table->timestamp('visited_at')->nullable()->after('notes');
        });

        Schema::table('map_links', function (Blueprint $table): void {
            $table->timestamp('traveled_at')->nullable()->after('place_b_id');
        });
    }

    public function down(): void
    {
        Schema::table('map_places', function (Blueprint $table): void {
            $table->dropColumn('visited_at');
        });

        Schema::table('map_links', function (Blueprint $table): void {
            $table->dropColumn('traveled_at');
        });
    }
};
