<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Douze images produites en production, 0,00 $ au total.
 *
 * Deux causes, et il fallait les deux pour que le chiffre reste a zero :
 *
 *  - le registre designait un modele nomme `image`, un gabarit pose quand
 *    le module etait eteint, pendant que le `.env` faisait appeler
 *    `gpt-image-2`. Le tarif etait donc cherche sous un identifiant qui
 *    n'avait jamais servi ;
 *  - et la ligne de tarif de ce gabarit portait un prix NUL, volontaire
 *    tant qu'il n'avait pas ete verifie chez OpenAI.
 *
 * Ce n'etait pas qu'un total faux au tableau de bord : `ImageService::
 * budgetAtteint()` additionne ce meme `cost_usd`. A zero, le garde-fou du
 * budget images ne pouvait jamais se declencher, et seuls les quotas en
 * nombre retenaient la depense.
 *
 * Les modeles d'image recents facturent au TOKEN et renvoient leurs
 * compteurs : la taille et la qualite ne sont plus un tarif a part, elles
 * sont un nombre de tokens de sortie. Une ligne ordinaire de la grille
 * suffit donc, et la qualite choisie dans le `.env` est chiffree juste sans
 * qu'aucune table de prix par format ait a vivre dans le code.
 *
 * Les douze images deja produites ne sont PAS rechiffrees : leurs compteurs
 * n'ont pas ete conserves, et un cout reconstitue serait un cout invente.
 */
return new class extends Migration
{
    public function up(): void
    {
        $modele = (string) config('jdr.images.modele', 'gpt-image-2');

        // Le gabarit devient le modele reel : sans cela, le registre et le
        // `.env` continueraient de designer deux modeles differents.
        DB::table('ai_models')
            ->where('provider', 'openai')
            ->where('model_id', 'image')
            ->update([
                'model_id' => $modele,
                'label' => 'Images OpenAI ('.$modele.')',
                'actif' => true,
                'notes' => 'Facture au token, comme la narration : les compteurs '
                    .'reviennent avec l\'image. Taille et qualite viennent du .env.',
                'updated_at' => now(),
            ]);

        // Tarifs publics OpenAI au 4 decembre 2026, par million de tokens.
        // Ils vivent ici comme tous les autres, et restent modifiables dans
        // Filament : aucun tarif n'est lu depuis le code.
        $ligne = DB::table('ai_prices')
            ->where('provider', 'openai')
            ->where('model', $modele)
            ->whereDate('effective_from', '2026-12-01');

        // Une ligne deja saisie a la main dans Filament ne se fait pas
        // ecraser : un tarif releve sur une vraie facture vaut mieux que
        // celui qu'on recopie ici.
        if (! $ligne->exists()) {
            DB::table('ai_prices')->insert([
                'provider' => 'openai',
                'model' => $modele,
                'effective_from' => '2026-12-01',
                'input_usd_per_mtok' => 8.0000,
                'output_usd_per_mtok' => 30.0000,
                'cache_write_5m_usd_per_mtok' => 0,
                'cache_write_1h_usd_per_mtok' => 0,
                'cache_read_usd_per_mtok' => 2.0000,
                'image_usd_per_unit' => null,
                'batch_multiplier' => 0.50,
                'note' => 'Images facturees au token. A confronter a la facture reelle.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $modele = (string) config('jdr.images.modele', 'gpt-image-2');

        DB::table('ai_prices')
            ->where('provider', 'openai')
            ->where('model', $modele)
            ->where('effective_from', '2026-12-01')
            ->delete();

        DB::table('ai_models')
            ->where('provider', 'openai')
            ->where('model_id', $modele)
            ->update(['model_id' => 'image', 'actif' => false, 'updated_at' => now()]);
    }
};
