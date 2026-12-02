<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Le cinquieme sort : perdu dans l'Ombre (regles, section 20).
 *
 * A −10 sur la barre, le personnage passe au service de l'Ennemi et devient
 * un PNJ. Ce n'est ni une mort, ni une disparition, ni un exil : c'est
 * precisement le genre de fait que la Chronique existe pour transmettre aux
 * parties suivantes, qui pourront le croiser de l'autre cote.
 *
 * `enum` en base plutot qu'une chaine libre : la colonne refuserait d'elle
 * meme une valeur inconnue, ce qui est exactement ce qu'on veut d'un sort.
 */
return new class extends Migration
{
    public function up(): void
    {
        // La fiche d'abord : c'est elle qui porte le sort du vivant de la
        // partie, la Chronique n'en recoit que la trace a la fin.
        DB::statement(
            'ALTER TABLE characters MODIFY status '
            ."ENUM('vivant', 'mort', 'disparu', 'exile', 'perdu') "
            ."NOT NULL DEFAULT 'vivant'"
        );

        DB::statement(
            'ALTER TABLE chronicle_entries MODIFY fate '
            ."ENUM('mort', 'disparu', 'vivant', 'exil', 'perdu') NOT NULL"
        );
    }

    public function down(): void
    {
        // Un personnage perdu redevient « disparu » plutot que « vivant » :
        // rendre la parole a quelqu'un qui etait passe a l'Ennemi serait
        // une resurrection, et il n'y en a pas dans ces regles.
        DB::statement("UPDATE characters SET status = 'disparu' WHERE status = 'perdu'");
        DB::statement("UPDATE chronicle_entries SET fate = 'disparu' WHERE fate = 'perdu'");

        DB::statement(
            'ALTER TABLE characters MODIFY status '
            ."ENUM('vivant', 'mort', 'disparu', 'exile') NOT NULL DEFAULT 'vivant'"
        );

        DB::statement(
            'ALTER TABLE chronicle_entries MODIFY fate '
            ."ENUM('mort', 'disparu', 'vivant', 'exil') NOT NULL"
        );
    }
};
