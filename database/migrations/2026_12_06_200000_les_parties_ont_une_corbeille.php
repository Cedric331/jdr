<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supprimer une partie etait immediat et definitif, pour toute la table,
 * et les joueurs le decouvraient devant une porte close.
 *
 * La suppression devient douce : la partie entre a la corbeille, chacun
 * est prevenu et peut exporter ses donnees, l'hote peut se raviser, et
 * une tache planifiee efface pour de bon au bout de sept jours, comme
 * l'audio du MJ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->timestamp('pending_deletion_at')->nullable()->after('last_played_at');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropColumn('pending_deletion_at');
        });
    }
};
