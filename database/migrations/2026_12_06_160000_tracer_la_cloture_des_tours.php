<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Un tour sans `cloturer_tour` n'applique rien : il est paye pour rien.
 *
 * La generation 5.5 refuse le verrou `tool_choice`, sa discipline de
 * cloture repose sur la consigne et sur un filet de relance. Les deux
 * colonnes disent si la cloture est arrivee et si le filet a du tirer :
 * nulles sur les appels qui ne cloturent rien (resumes, images) et sur
 * les appels anterieurs a la mesure, ou un faux se lirait comme un tour
 * muet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_calls', function (Blueprint $table): void {
            $table->boolean('cloture_rendue')->nullable()->after('allers_retours');
            $table->boolean('cloture_relancee')->nullable()->after('cloture_rendue');
        });
    }

    public function down(): void
    {
        Schema::table('ai_calls', function (Blueprint $table): void {
            $table->dropColumn(['cloture_rendue', 'cloture_relancee']);
        });
    }
};
