<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AiUsage;
use App\Models\AiModel;
use Illuminate\Database\Seeder;

/**
 * Registre de depart des modeles.
 *
 * Ce n'est qu'une amorce : tout se modifie ensuite dans Filament, sans
 * deploiement. Activer un modele, en desactiver un autre, ou changer le
 * defaut d'un usage sont des gestes d'administration.
 *
 * Les caracteristiques techniques comptent autant que le nom : c'est en les
 * lisant que le fournisseur sait qu'il doit eteindre la reflexion, et que
 * ContextBuilder sait si un point de cache servira a quelque chose.
 */
class AiModelSeeder extends Seeder
{
    public function run(): void
    {
        $modeles = [
            [
                'provider' => 'anthropic',
                'model_id' => 'claude-sonnet-5',
                'label' => 'Claude Sonnet 5',
                'usages' => [AiUsage::Narration->value, AiUsage::Resume->value],
                // Plus le defaut : Opus 5.5 raconte nettement mieux, pour
                // environ deux fois le prix. Sonnet reste disponible, et
                // sert de repli quand le budget approche.
                'defaut_pour' => null,
                'ordre' => 2,
                'actif' => true,
                'context_window' => 1_000_000,
                'max_output_default' => 2000,
                'min_cacheable_tokens' => 1024,
                'supporte_cache' => true,
                // Le piege du projet : la reflexion adaptative est ACTIVE si
                // le parametre est omis. Il faut l'eteindre explicitement,
                // sinon chaque tour paie des tokens de reflexion au prix de
                // sortie, environ cinq fois celui d'entree.
                'reflexion_active_par_defaut' => true,
                'supporte_reflexion' => true,
                // Ce modele accepte `disabled`, qui ne coute strictement
                // rien. On ne passe en `adaptive` que la ou c'est impose.
                'mode_reflexion' => 'disabled',
                'supporte_temperature' => false,
                'notes' => 'Repli moins cher. Reflexion eteinte, donc gratuite. '
                    .'temperature, top_p et top_k sont refuses.',
            ],
            [
                'provider' => 'anthropic',
                'model_id' => 'claude-haiku-4-5',
                'label' => 'Claude Haiku 4.5',
                'usages' => [AiUsage::Resume->value, AiUsage::Narration->value],
                'defaut_pour' => [AiUsage::Resume->value],
                'ordre' => 2,
                'actif' => true,
                'context_window' => 200_000,
                'max_output_default' => 1500,
                // Quatre fois plus eleve que Sonnet : les jobs de compactage
                // ne beneficieront pas du cache, et c'est sans consequence,
                // ils sont ponctuels.
                'min_cacheable_tokens' => 4096,
                'supporte_cache' => true,
                'reflexion_active_par_defaut' => false,
                'supporte_reflexion' => false,
                'supporte_temperature' => true,
                'notes' => 'Resumes et compactage. Sert aussi de repli quand le '
                    .'budget approche de sa limite : environ trois fois moins cher '
                    .'que Sonnet.',
            ],
            [
                'provider' => 'anthropic',
                'model_id' => 'claude-opus-5-5',
                'label' => 'Claude Opus 5.5',
                'usages' => [AiUsage::Narration->value],
                'defaut_pour' => [AiUsage::Narration->value],
                'ordre' => 1,
                'actif' => true,
                'context_window' => 1_000_000,
                'max_output_default' => 3000,
                'min_cacheable_tokens' => 1024,
                'supporte_cache' => true,
                // Meme piege que les autres modeles recents : la reflexion
                // s'active si le parametre est omis, et ses tokens sont
                // factures au prix de SORTIE, ici vingt dollars le million.
                'reflexion_active_par_defaut' => true,
                'supporte_reflexion' => true,
                // Ce modele REFUSE `disabled` : il faut `adaptive`, et le
                // volume de reflexion se regle par `effort`, ici `low`.
                'mode_reflexion' => 'adaptive',
                'supporte_temperature' => false,
                'notes' => 'Narration par defaut. Deux fois le prix de Sonnet 5 en '
                    .'sortie, mais la lecture du cache y est quatre fois moins '
                    .'chere, ce qui amortit une partie de l\'ecart sur un tour '
                    .'ou le prefixe est relu.',
            ],
            [
                'provider' => 'anthropic',
                'model_id' => 'claude-opus-5',
                'label' => 'Claude Opus 5',
                'usages' => [AiUsage::Narration->value],
                'defaut_pour' => null,
                'ordre' => 4,
                // Inactif par defaut : nettement plus cher. A allumer en
                // connaissance de cause, depuis Filament.
                'actif' => false,
                'context_window' => 1_000_000,
                'max_output_default' => 2000,
                'min_cacheable_tokens' => 512,
                'supporte_cache' => true,
                'reflexion_active_par_defaut' => true,
                'supporte_reflexion' => true,
                'mode_reflexion' => 'adaptive',
                'supporte_temperature' => false,
                'notes' => 'Qualite de recit superieure, cout nettement plus eleve. '
                    .'Eteint par defaut.',
            ],
            [
                'provider' => 'openai',
                'model_id' => (string) config('jdr.images.modele', 'gpt-image-2'),
                'label' => 'Images OpenAI',
                'usages' => [AiUsage::Image->value],
                'defaut_pour' => [AiUsage::Image->value],
                'ordre' => 10,
                // Le registre porte l'identifiant REEL, et il prime sur le
                // `.env` : un gabarit nomme `image` faisait chercher le
                // tarif sous un modele qui n'avait jamais servi, et les
                // images se chiffraient a zero.
                'actif' => true,
                'min_cacheable_tokens' => 0,
                'supporte_cache' => false,
                'supporte_reflexion' => false,
                'supporte_temperature' => false,
                'notes' => 'Facture au token, comme la narration : les compteurs '
                    .'reviennent avec l\'image. Taille et qualite viennent du .env.',
            ],
        ];

        foreach ($modeles as $modele) {
            AiModel::updateOrCreate(
                ['model_id' => $modele['model_id']],
                $modele,
            );
        }
    }
}
