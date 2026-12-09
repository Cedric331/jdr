<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * L'economie des abonnes (decisions du 9 decembre 2026, docs/offres.md).
 *
 * La bourse a DEUX poches, et ce n'est pas un detail : les jetons de
 * l'abonnement se renouvellent a la date anniversaire et ne se reportent
 * pas (une enveloppe qui s'accumule devient une dette), ceux des recharges
 * ont ete payes en plus et restent. Le solde vit sur `users` pour se lire
 * d'une requete ; chaque mouvement est consigne au grand livre, parce
 * qu'un solde qu'on ne peut pas expliquer est un litige qu'on ne peut pas
 * trancher.
 *
 * `jetons_dotation` garde la derniere dotation mensuelle : c'est elle qui
 * donne son sens a l'avertissement « il vous reste moins de 20 % ».
 *
 * Le prix d'un geste vit au registre des modeles (`cout_jetons`), comme
 * les tarifs vivent dans `ai_prices` : un changement de prix est un geste
 * d'administration, pas un deploiement. Seul Haiku est propose aux
 * abonnes, mais les prix des autres modeles sont poses des maintenant.
 *
 * L'interrupteur `economie_active` est ETEINT par defaut : deployer ce
 * code ne change rien pour personne tant que la boutique n'ouvre pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedInteger('jetons_mois')->default(0)->after('notifications');
            $table->unsignedInteger('jetons_recharge')->default(0)->after('jetons_mois');
            $table->unsignedInteger('jetons_dotation')->default(0)->after('jetons_recharge');
            $table->timestamp('jetons_alerte_envoyee_at')->nullable()->after('jetons_dotation');
        });

        Schema::create('jeton_mouvements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Signe : positif au credit, negatif au debit.
            $table->integer('delta');
            $table->string('poche', 10); // mois | recharge
            $table->string('motif', 32); // essai, abonnement, recharge, debit, ajustement
            // La reference externe (session de paiement Stripe) : unique,
            // c'est elle qui rend le credit idempotent quand Stripe rejoue
            // un webhook. Nullable, les debits n'en ont pas.
            $table->string('reference', 80)->nullable()->unique();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ai_call_id')->nullable()->constrained('ai_calls')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });

        Schema::table('ai_models', function (Blueprint $table): void {
            $table->unsignedSmallInteger('cout_jetons')->default(1)->after('actif');
        });

        // Les prix du chiffrage du 7 decembre, arrondis vers le haut.
        DB::table('ai_models')->where('model_id', 'like', '%opus%')->update(['cout_jetons' => 25]);
        DB::table('ai_models')->where('model_id', 'like', '%sonnet%')->update(['cout_jetons' => 10]);
        DB::table('ai_models')->where('model_id', 'like', '%haiku%')->update(['cout_jetons' => 1]);

        DB::table('app_settings')->insertOrIgnore([
            'cle' => 'economie_active',
            'actif' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('app_settings')->where('cle', 'economie_active')->delete();

        Schema::table('ai_models', function (Blueprint $table): void {
            $table->dropColumn('cout_jetons');
        });

        Schema::dropIfExists('jeton_mouvements');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'jetons_mois', 'jetons_recharge', 'jetons_dotation', 'jetons_alerte_envoyee_at',
            ]);
        });
    }
};
