<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Les interrupteurs globaux du module images et de la voix OpenAI.
 *
 * Jusqu'ici ils vivaient dans le .env : les changer en production demandait
 * d'editer un fichier et de recacher la configuration. Ce sont pourtant des
 * gestes d'administration, pas des deploiements, exactement comme le
 * registre des modeles. Le .env ne fournit plus que la valeur d'amorcage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('cle', 64)->unique();
            $table->boolean('actif')->default(false);
            $table->timestamps();
        });

        DB::table('app_settings')->insert([
            [
                // Amorce avec la valeur du .env : une production qui tournait
                // module eteint reste eteinte.
                'cle' => 'images_enabled',
                'actif' => (bool) config('jdr.images.enabled'),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                // La voix payante est PROPOSEE par defaut : c'est la cle et
                // le moteur qui decident si elle peut vraiment servir.
                'cle' => 'voix_openai_enabled',
                'actif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
    }
};
