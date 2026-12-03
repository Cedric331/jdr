<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\RuleSection;
use App\Models\Ruleset;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RuleSection>
 */
class RuleSectionFactory extends Factory
{
    protected $model = RuleSection::class;

    public function definition(): array
    {
        $titre = '4. Combat';
        $contenu = 'L initiative se joue a 1d20 + Dexterite, au debut de chaque echange.';

        // Le numero est retire du slug : une renumerotation des regles ne
        // doit pas casser les references.
        $cle = Str::slug(preg_replace('/^\d+\.\s*/', '', $titre) ?? $titre);

        return [
            'ruleset_id' => Ruleset::factory(),
            // Un document decoupe par titres donne des chapitres ; un pack
            // de jeu donne des sorts et des monstres, et passe par
            // `PackImporter`.
            'categorie' => 'Règle',
            'cle' => $cle,
            'nom_fr' => $titre,
            'slug' => $cle,
            'title' => $titre,
            'content' => $contenu,
            'token_count' => (int) ceil(mb_strlen($contenu) / 3.6),
            'order' => 1,
        ];
    }
}
