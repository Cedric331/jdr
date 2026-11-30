<?php

declare(strict_types=1);

namespace App\Services\Rules;

use App\Models\RuleSection;
use App\Models\Ruleset;
use App\Services\Ai\TokenEstimator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Import des regles du jeu depuis un Markdown decoupe par titres.
 *
 * Deux principes :
 *
 * 1. UN IMPORT NE MODIFIE JAMAIS UNE VERSION EXISTANTE. Il en cree une
 *    nouvelle. Les parties en cours restent accrochees a la leur et ne sont
 *    pas perturbees au milieu d'une seance.
 *
 * 2. AUCUN APPEL A L'API. Le decoupage, les slugs et le comptage de tokens
 *    sont faits ici, hors ligne. Le `core_prompt` condense est redige a la
 *    main et lu depuis un fichier versionne dans le depot.
 */
class RulesImporter
{
    public function __construct(
        private readonly TokenEstimator $estimateur,
    ) {}

    /**
     * Cree une nouvelle version d'un systeme de regles.
     *
     * @param  string  $cheminRegles  Markdown des regles detaillees
     * @param  string  $cheminCorePrompt  Markdown des regles condensees
     */
    public function importer(
        string $cheminRegles,
        string $cheminCorePrompt,
        string $slug = 'terre-du-milieu',
        string $label = 'Terre du Milieu',
        bool $publier = true,
    ): Ruleset {
        $regles = $this->lire($cheminRegles);
        $corePrompt = trim($this->lire($cheminCorePrompt));

        $sections = $this->decouper($regles);

        if ($sections === []) {
            throw new RuntimeException(
                "Aucune section trouvee dans {$cheminRegles} : le document doit etre decoupe par des titres de niveau 2 (## )."
            );
        }

        return DB::transaction(function () use (
            $sections, $corePrompt, $cheminRegles, $slug, $label, $publier
        ): Ruleset {
            $precedente = Ruleset::query()
                ->where('slug', $slug)
                ->orderByDesc('version')
                ->first();

            $ruleset = Ruleset::create([
                'slug' => $slug,
                'version' => ($precedente?->version ?? 0) + 1,
                'label' => $label,
                'core_prompt' => $corePrompt,
                'core_prompt_tokens' => $this->estimateur->estimer($corePrompt),
                'source_path' => $cheminRegles,
                'source_hash' => hash('sha256', implode("\n", array_column($sections, 'content'))),
                'parent_id' => $precedente?->id,
                'published_at' => $publier ? now() : null,
            ]);

            foreach ($sections as $ordre => $section) {
                RuleSection::create([
                    'ruleset_id' => $ruleset->id,
                    'slug' => $section['slug'],
                    'title' => $section['title'],
                    'content' => $section['content'],
                    'token_count' => $this->estimateur->estimer($section['content']),
                    'order' => $ordre,
                    'content_hash' => hash('sha256', $section['content']),
                ]);
            }

            return $ruleset->refresh();
        });
    }

    /**
     * Decoupe le document par titres de niveau 2.
     *
     * Le titre de niveau 1 et le chapeau qui le suit sont ignores : ils ne
     * portent pas de regle, seulement le nom du document et sa date.
     *
     * @return array<int, array{slug: string, title: string, content: string}>
     */
    public function decouper(string $markdown): array
    {
        $lignes = preg_split('/\R/', $markdown) ?: [];

        $sections = [];
        $courante = null;
        $slugsVus = [];

        foreach ($lignes as $ligne) {
            if (preg_match('/^##\s+(.+?)\s*$/', $ligne, $correspondance) === 1) {
                if ($courante !== null) {
                    $sections[] = $this->finaliser($courante);
                }

                $titre = trim($correspondance[1]);

                $courante = [
                    'title' => $titre,
                    'slug' => $this->slugUnique($titre, $slugsVus),
                    'lignes' => [],
                ];

                continue;
            }

            if ($courante !== null) {
                $courante['lignes'][] = $ligne;
            }
        }

        if ($courante !== null) {
            $sections[] = $this->finaliser($courante);
        }

        // Une section sans contenu n'apporte rien et polluerait la recherche.
        return array_values(array_filter(
            $sections,
            fn (array $section) => $section['content'] !== '',
        ));
    }

    /**
     * @param  array{title: string, slug: string, lignes: array<int, string>}  $section
     * @return array{slug: string, title: string, content: string}
     */
    private function finaliser(array $section): array
    {
        return [
            'slug' => $section['slug'],
            'title' => $section['title'],
            'content' => trim(implode("\n", $section['lignes'])),
        ];
    }

    /**
     * Les titres des regles commencent par un numero (« 3. Systeme de jeu »).
     * On le retire du slug : il rend la recherche par sujet plus naturelle,
     * et une renumerotation ne casse pas les references.
     *
     * @param  array<int, string>  $slugsVus
     */
    private function slugUnique(string $titre, array &$slugsVus): string
    {
        $sansNumero = preg_replace('/^\d+\s*[.)-]\s*/u', '', $titre) ?? $titre;

        $base = Str::slug($sansNumero) ?: Str::slug($titre);
        $slug = $base;
        $suffixe = 2;

        while (in_array($slug, $slugsVus, true)) {
            $slug = "{$base}-{$suffixe}";
            $suffixe++;
        }

        $slugsVus[] = $slug;

        return $slug;
    }

    private function lire(string $chemin): string
    {
        $absolu = str_starts_with($chemin, '/') ? $chemin : base_path($chemin);

        if (! is_readable($absolu)) {
            throw new RuntimeException("Fichier introuvable ou illisible : {$absolu}");
        }

        return (string) file_get_contents($absolu);
    }
}
