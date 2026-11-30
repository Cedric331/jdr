<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Ruleset;
use App\Services\Rules\RulesImporter;
use Illuminate\Database\Seeder;

/**
 * Importe les regles du jeu et les regles condensees.
 *
 * Aucun appel a l'API : le decoupage et le comptage de tokens sont faits
 * hors ligne, et le `core_prompt` est redige a la main dans
 * `database/data/core-prompt-<slug>.md`.
 */
class RulesetSeeder extends Seeder
{
    public function __construct(
        private readonly RulesImporter $importeur,
    ) {}

    public function run(): void
    {
        $slug = (string) config('jdr.ruleset_par_defaut', 'terre-du-milieu');

        // Le seeder ne cree que la premiere version. Les suivantes passent
        // par `php artisan regles:importer`, pour que la montee de version
        // reste un geste explicite.
        if (Ruleset::query()->where('slug', $slug)->exists()) {
            $this->command?->info(
                "Les regles « {$slug} » existent deja. Utilisez `php artisan regles:importer` pour en creer une nouvelle version."
            );

            return;
        }

        $ruleset = $this->importeur->importer(
            cheminRegles: 'docs/regles.md',
            cheminCorePrompt: "database/data/core-prompt-{$slug}.md",
            slug: $slug,
            label: 'Terre du Milieu',
        );

        $this->command?->info(sprintf(
            'Regles « %s » v%d : %d sections, %s tokens condenses.',
            $ruleset->label,
            $ruleset->version,
            $ruleset->sections()->count(),
            number_format($ruleset->core_prompt_tokens, 0, ',', ' '),
        ));
    }
}
