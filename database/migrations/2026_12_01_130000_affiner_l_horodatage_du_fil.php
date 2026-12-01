<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le fil se range a la MILLISECONDE.
 *
 * Messages, jets de des et illustrations sont trois flux distincts cote
 * serveur, mais une seule histoire cote joueur : ils sont recolles par leur
 * horodatage. A la seconde pres, c'est insuffisant. Un tour se resout en un
 * seul appel : le MJ demande un jet, puis ecrit la narration qui le
 * commente, le tout dans la meme seconde. Les deux portaient donc la meme
 * heure, et l'ordre tombait sur un depart d'egalite arbitraire : le jet
 * passait AVANT l'action qui l'avait provoque.
 *
 * Trois chiffres de plus suffisent a remettre l'histoire dans son ordre.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['messages', 'dice_rolls', 'images'];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->timestamp('created_at', 3)->nullable()->change();
                $t->timestamp('updated_at', 3)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->timestamp('created_at')->nullable()->change();
                $t->timestamp('updated_at')->nullable()->change();
            });
        }
    }
};
