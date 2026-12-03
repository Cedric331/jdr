<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Ruleset;
use App\Services\Rules\RulesImporter;
use Illuminate\Console\Command;
use RuntimeException;

use function Laravel\Prompts\table;

/**
 * Cree une nouvelle version d'un systeme de regles a partir du Markdown.
 *
 * N'appelle JAMAIS l'API : tout est fait hors ligne. Les parties en cours
 * restent sur leur version tant que leur hote n'accepte pas la montee.
 */
class ImporterReglesCommand extends Command
{
    protected $signature = 'regles:importer
        {regles=docs/regles.md : Markdown des regles detaillees}
        {--core-prompt= : Markdown des regles condensees (defaut : database/data/core-prompt-<slug>.md)}
        {--slug=terre-du-milieu : Identifiant de la lignee de regles}
        {--systeme= : Moteur de jeu (defaut : celui de la version precedente)}
        {--label=Terre du Milieu : Nom affiche}
        {--brouillon : Creer la version sans la publier}';

    protected $description = "Importe les regles et cree une nouvelle version (aucun appel a l'API)";

    public function handle(RulesImporter $importeur): int
    {
        $slug = (string) $this->option('slug');
        $systeme = (string) $this->option('systeme') ?: null;

        $cheminCorePrompt = (string) ($this->option('core-prompt')
            ?: "database/data/core-prompt-{$slug}.md");

        $precedente = Ruleset::query()
            ->where('slug', $slug)
            ->orderByDesc('version')
            ->first();

        try {
            $ruleset = $importeur->importer(
                cheminRegles: (string) $this->argument('regles'),
                cheminCorePrompt: $cheminCorePrompt,
                slug: $slug,
                systeme: $systeme,
                label: (string) $this->option('label'),
                publier: ! $this->option('brouillon'),
            );
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->afficherSections($ruleset);
        $this->afficherBilan($ruleset, $precedente);

        return self::SUCCESS;
    }

    private function afficherSections(Ruleset $ruleset): void
    {
        $lignes = $ruleset->sections
            ->map(fn ($section) => [
                (string) ($section->order + 1),
                $section->slug,
                $section->title,
                number_format($section->token_count, 0, ',', ' '),
            ])
            ->all();

        table(['#', 'Slug', 'Titre', 'Tokens'], $lignes);
    }

    private function afficherBilan(Ruleset $ruleset, ?Ruleset $precedente): void
    {
        $totalSections = (int) $ruleset->sections->sum('token_count');

        $this->newLine();
        $this->components->info(sprintf(
            '%s importe en version %d.',
            $ruleset->label,
            $ruleset->version,
        ));

        $this->components->twoColumnDetail(
            'Sections detaillees',
            sprintf('%d sections, %s tokens', $ruleset->sections->count(), number_format($totalSections, 0, ',', ' ')),
        );

        // Ce chiffre est le seul qui compte a chaque tour : les sections
        // detaillees ne sont lues qu'a la demande, par outil.
        $this->components->twoColumnDetail(
            'Regles condensees (injectees a chaque tour)',
            sprintf('%s tokens', number_format($ruleset->core_prompt_tokens, 0, ',', ' ')),
        );

        if ($ruleset->core_prompt_tokens > 2000) {
            $this->components->warn(
                'Les regles condensees depassent 2 000 tokens. Elles sont payees '
                .'a chaque tour, en lecture de cache : allegez-les et laissez le '
                .'detail aux sections consultables par outil.'
            );
        }

        if ($precedente === null) {
            return;
        }

        $this->newLine();
        $this->comment("Comparaison avec la version {$precedente->version} :");

        $avant = $precedente->sections->keyBy('slug');
        $apres = $ruleset->sections->keyBy('slug');

        $ajoutees = $apres->keys()->diff($avant->keys());
        $retirees = $avant->keys()->diff($apres->keys());
        $modifiees = $apres
            ->filter(fn ($section, $slug) => $avant->has($slug)
                && $avant[$slug]->content_hash !== $section->content_hash)
            ->keys();

        foreach ([
            'Ajoutees' => $ajoutees,
            'Retirees' => $retirees,
            'Modifiees' => $modifiees,
        ] as $libelle => $liste) {
            $this->components->twoColumnDetail(
                $libelle,
                $liste->isEmpty() ? ' ' : $liste->implode(', '),
            );
        }

        $this->newLine();
        $this->components->info(
            'Les parties en cours restent sur leur version. Leur hote decidera '
            .'de monter, entre deux seances.'
        );
    }
}
