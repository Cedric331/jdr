<?php

declare(strict_types=1);

namespace App\Services\Rules;

use App\Models\RuleSection;
use App\Models\Ruleset;
use App\Services\Ai\TokenEstimator;
use App\Systemes\Registre;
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
        private readonly Registre $systemes,
    ) {}

    /**
     * Cree une nouvelle version d'un systeme de regles.
     *
     * @param  string  $cheminRegles  Markdown des regles detaillees
     * @param  string  $cheminCorePrompt  Markdown des regles condensees
     */
    public function importer(
        string $cheminRegles,
        ?string $cheminCorePrompt = null,
        string $slug = 'terre-du-milieu',
        string $label = 'Terre du Milieu',
        bool $publier = true,
        ?string $systeme = null,
    ): Ruleset {
        return $this->importerDepuisContenu(
            regles: $this->lire($cheminRegles),
            corePrompt: $cheminCorePrompt === null ? null : $this->lire($cheminCorePrompt),
            slug: $slug,
            label: $label,
            publier: $publier,
            source: $cheminRegles,
            systeme: $systeme,
        );
    }

    /**
     * Meme chose, a partir du CONTENU des fichiers.
     *
     * C'est par la que passe l'import depuis l'administration : un fichier
     * televerse n'a pas de chemin stable dans le depot, et le faire
     * transiter par un fichier temporaire pour le relire aussitot n'aurait
     * aucun interet.
     *
     * `corePrompt` est facultatif. Laisse vide, la nouvelle version HERITE
     * du prompt condense de la precedente : on fait souvent evoluer les
     * regles detaillees sans toucher au resume, et le reclamer a chaque fois
     * obligerait a le conserver quelque part a la main.
     */
    public function importerDepuisContenu(
        string $regles,
        ?string $corePrompt = null,
        string $slug = 'terre-du-milieu',
        string $label = 'Terre du Milieu',
        bool $publier = true,
        ?string $source = null,
        ?string $systeme = null,
    ): Ruleset {
        $sections = $this->decouper($regles);

        if ($sections === []) {
            throw new RuntimeException(
                'Aucune section trouvee : le document doit etre decoupe par des '
                .'titres de niveau 2 (## ).'
            );
        }

        $precedente = Ruleset::query()
            ->where('slug', $slug)
            ->orderByDesc('version')
            ->first();

        $corePrompt = trim((string) ($corePrompt ?? $precedente?->core_prompt ?? ''));

        if ($corePrompt === '') {
            throw new RuntimeException(
                'Aucun prompt condense : fournissez-en un, ou importez sous un '
                .'slug qui en possede deja une version.'
            );
        }

        $cheminRegles = $source ?? 'televerse';

        // Le moteur se HERITE de la version precedente quand on ne le dit
        // pas. Une lignee ne change pas de jeu entre deux imports : si cela
        // devait arriver un jour, il faudrait le demander explicitement.
        $systeme = $systeme ?? $precedente?->systeme ?? 'terre-du-milieu';

        // Un systeme inconnu est refuse ICI, et pas a l'ouverture de la
        // premiere seance : une version importee sous un moteur qui n'existe
        // pas est injouable, et le decouvrir au moment ou la table s'assied
        // coute une soiree.
        if (! $this->systemes->connait($systeme)) {
            throw new RuntimeException("Systeme de jeu inconnu : « {$systeme} ».");
        }

        return DB::transaction(function () use (
            $sections, $corePrompt, $cheminRegles, $slug, $label, $publier, $precedente, $systeme
        ): Ruleset {
            $ruleset = Ruleset::create([
                'slug' => $slug,
                'systeme' => $systeme,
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
                    // Un document decoupe par titres donne des CHAPITRES :
                    // c'est leur categorie, et leur slug fait l'adresse. Un
                    // pack de jeu, lui, donne des sorts et des monstres, et
                    // passe par `PackImporter`.
                    'categorie' => 'Règle',
                    'cle' => $section['slug'],
                    'nom_fr' => $section['title'],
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
