<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ce que le MJ ecrit vraiment, et ce qui en arrive a la table.
 *
 * Mesure sur la production : 4 043 tokens de SORTIE par tour en moyenne,
 * quand la narration lue par les joueurs en fait 554. Sept huitiemes de la
 * depense de sortie, et des 44 secondes d'attente, partent donc ailleurs
 * que dans le recit. Ou exactement, `ai_calls` ne savait pas le dire : il
 * ne comptait qu'un total.
 *
 * Trois compteurs, en SIGNES et non en tokens, parce que les signes sont
 * exacts et gratuits : on les lit sur les blocs de la reponse, la ou un
 * nombre de tokens par bloc n'est pas renvoye.
 *
 * Nullables a dessein : les appels deja enregistres n'ont pas ete mesures,
 * et un zero les ferait passer pour des tours sans recit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_calls', function (Blueprint $table): void {
            $table->unsignedInteger('recit_signes')->nullable()->after('output_tokens');
            $table->unsignedInteger('reflexion_signes')->nullable()->after('recit_signes');
            $table->unsignedInteger('outils_signes')->nullable()->after('reflexion_signes');
        });
    }

    public function down(): void
    {
        Schema::table('ai_calls', function (Blueprint $table): void {
            $table->dropColumn(['recit_signes', 'reflexion_signes', 'outils_signes']);
        });
    }
};
