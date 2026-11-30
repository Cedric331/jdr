<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registre des modeles utilisables.
 *
 * Les modeles ne sont plus choisis en dur dans le code : ils vivent ici,
 * avec leurs caracteristiques techniques, et se pilotent depuis Filament.
 * C'est ce qui permet de changer de modele sans deploiement, et a CostGuard
 * de basculer vers un modele moins cher quand le budget approche.
 *
 * Les TARIFS restent dans `ai_prices` : un modele est une entite, un prix
 * est une ligne datee. Les deux se rejoignent par (provider, model_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_models', function (Blueprint $table) {
            $table->id();

            $table->string('provider');
            $table->string('model_id')->unique();
            $table->string('label');

            // A quoi ce modele peut servir : narration, resume, image.
            // Un meme modele peut cumuler plusieurs usages.
            $table->json('usages');

            // Usages pour lesquels ce modele est le choix par defaut.
            // Distinct de `ordre`, qui ne fait que trier l'affichage : le
            // modele de narration et celui des resumes n'ont aucune raison
            // d'etre le premier de la meme liste.
            $table->json('defaut_pour')->nullable();

            $table->boolean('actif')->default(true);
            $table->unsignedInteger('ordre')->default(0);

            $table->unsignedInteger('context_window')->nullable();
            $table->unsignedInteger('max_output_default')->default(900);

            // Prefixe minimum pour qu'un point de cache serve a quelque
            // chose. En dessous, l'API l'ignore SANS PREVENIR : on paierait
            // l'ecriture sans jamais pouvoir relire.
            $table->unsignedInteger('min_cacheable_tokens')->default(1024);
            $table->boolean('supporte_cache')->default(true);

            // Piege a cout : sur certains modeles recents, la reflexion
            // adaptative est ACTIVE par defaut si le parametre est omis. Il
            // faut alors l'eteindre explicitement, sinon chaque tour paie des
            // tokens de reflexion au prix de sortie. On l'inscrit en base
            // plutot qu'en commentaire, pour que le fournisseur le lise.
            $table->boolean('reflexion_active_par_defaut')->default(false);
            $table->boolean('supporte_reflexion')->default(true);

            // `temperature` et consorts sont refuses par certains modeles.
            $table->boolean('supporte_temperature')->default(false);

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['actif', 'ordre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_models');
    }
};
