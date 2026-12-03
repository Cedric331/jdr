<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Ruleset;
use App\Services\Rules\PackImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Importe un pack de regles complet, en une version.
 *
 * Le pack est un dossier : un `index.json` qui dit ce qu'il contient, des
 * fiches Markdown que le MJ lit, et `08_donnees_json/fr-FR/` que le serveur
 * calcule. Tout entre ensemble ou rien n'entre.
 */
class ImporterPackCommand extends Command
{
    protected $signature = 'regles:importer-pack
        {dossier : Racine du pack, celle qui porte index.json}
        {--slug=dnd5e-srd : Identifiant de la lignee de regles}
        {--label=Donjons & Dragons 5e : Nom affiche}
        {--systeme=dnd5e : Moteur de jeu}
        {--core-prompt= : Markdown des regles condensees (defaut : celui du pack)}
        {--brouillon : Importer sans publier}';

    protected $description = 'Importe un pack de regles (index.json + fiches + donnees) en une version';

    public function handle(PackImporter $importeur): int
    {
        $dossier = (string) $this->argument('dossier');

        $corePrompt = (string) $this->option('core-prompt');
        $corePrompt = $corePrompt !== '' && is_file($corePrompt)
            ? (string) file_get_contents($corePrompt)
            : null;

        try {
            $ruleset = $importeur->importer(
                dossier: $dossier,
                slug: (string) $this->option('slug'),
                label: (string) $this->option('label'),
                systeme: (string) $this->option('systeme'),
                publier: ! $this->option('brouillon'),
                corePrompt: $corePrompt,
            );
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->afficherBilan($ruleset);

        return self::SUCCESS;
    }

    private function afficherBilan(Ruleset $ruleset): void
    {
        // Le constructeur de requetes et non Eloquent : ces lignes sont des
        // agregats, pas des entrees de regles, et les faire passer pour des
        // modeles donnerait des proprietes qui n'existent pas.
        $entrees = fn () => DB::table('rule_sections')->where('ruleset_id', $ruleset->id);

        $this->components->info(
            "{$ruleset->nomComplet()} — {$entrees()->count()} entrees importees"
            .($ruleset->published_at === null ? ' (brouillon)' : '')
        );

        $lignes = $entrees()
            ->selectRaw(
                'categorie, count(*) as entrees, sum(token_count) as tokens, '
                .'round(avg(token_count)) as moyenne'
            )
            ->groupBy('categorie')
            ->orderByDesc('entrees')
            ->get();

        $this->table(
            ['Categorie', 'Entrees', 'Tokens', 'Moyenne'],
            $lignes->map(static fn (object $l): array => [
                (string) $l->categorie,
                (int) $l->entrees,
                number_format((int) $l->tokens, 0, ',', ' '),
                (int) $l->moyenne,
            ])->all(),
        );

        $this->components->twoColumnDetail(
            'Prompt condense',
            number_format($ruleset->core_prompt_tokens, 0, ',', ' ').' tokens',
        );

        // Ce chiffre est le vrai sujet du lot : une consultation ne doit
        // plus rendre un chapitre, mais une entree.
        $this->components->twoColumnDetail(
            'Entree moyenne',
            round((float) $entrees()->avg('token_count')).' tokens',
        );
    }
}
