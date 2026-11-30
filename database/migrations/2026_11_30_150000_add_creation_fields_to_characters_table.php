<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tout ce qui concerne la FABRICATION d'une fiche.
 *
 * `creation_roll` est la piece importante : les six d20 et la fortune sont
 * tires une seule fois par le serveur, puis conserves. Une retouche de la
 * fiche rejoue l'appel IA avec LES MEMES valeurs — les regles (section 2)
 * interdisent toute relance, y compris deguisee en « je n'aime pas mon
 * personnage ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->enum('sheet_status', ['en_attente', 'prete', 'echec'])
                ->default('prete')
                ->after('status');

            // Les quelques lignes ecrites par le joueur. Conservees pour
            // pouvoir relancer la generation sans les lui redemander.
            $table->text('creation_brief')->nullable()->after('sheet_status');

            $table->json('creation_roll')->nullable()->after('creation_brief');

            // Nombre de retouches deja demandees : chacune coute un appel.
            $table->unsignedTinyInteger('creation_attempts')->default(0)
                ->after('creation_roll');

            $table->index(['campaign_id', 'sheet_status']);
        });
    }

    public function down(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->dropIndex(['campaign_id', 'sheet_status']);
            $table->dropColumn([
                'sheet_status', 'creation_brief', 'creation_roll', 'creation_attempts',
            ]);
        });
    }
};
