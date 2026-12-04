<?php

declare(strict_types=1);

namespace App\Services\Gm\Tools;

use App\Models\Campaign;
use App\Models\RuleSection;
use App\Models\Turn;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Une ou PLUSIEURS entrees de regles, par leur adresse exacte.
 *
 * C'est le chemin normal vers les regles d'un jeu qui en compte mille cinq
 * cents, et `consulter_regle` n'est plus que le secours.
 *
 * Deux raisons, et toutes deux sont des raisons de COUT.
 *
 * L'adresse d'abord. Le booleen FULLTEXT de MySQL, en francais, sans
 * lemmatisation, suffisait a vingt-trois sections ; a mille cinq cents il
 * rend « Boule de feu » pour qui cherche « boules de feu » une fois sur
 * deux. Une recherche ratee coute exactement le meme prefixe en cache
 * qu'une reussie, et oblige a recommencer : elle se paie donc double.
 *
 * Le PLURIEL ensuite, et c'est le vrai gain. Un tour reel demande une boule
 * de feu ET l'etat « a terre » ; en deux outils separes, c'est deux
 * allers-retours, donc deux relectures du prefixe. Un seul appel qui en
 * rend quatre coute une relecture.
 */
class ConsulterEntree implements OutilDeLecture
{
    /**
     * Au-dela, le MJ ne cherche plus : il ratisse. Quatre entrees couvrent
     * le cas reel (un sort, un monstre, un etat, un objet) ; vingt
     * rendraient dix mille tokens pour un tour qui en demandait huit cents.
     */
    private const MAX_ENTREES = 6;

    /**
     * Garde-fou, pas budget : une entree depasse rarement mille tokens,
     * mais six monstres legendaires d'affilee feraient dix mille.
     */
    private const MAX_TOKENS = 6000;

    public function nom(): string
    {
        return 'consulter_entree';
    }

    public function definition(Campaign $campagne): array
    {
        return [
            'name' => $this->nom(),
            'description' => 'Texte integral d\'une ou plusieurs entrees de regles : '
                .'un sort, un monstre, un objet magique, un etat, une arme, une '
                .'aptitude de classe. Demande TOUT ce dont tu as besoin EN UN '
                .'SEUL appel : chaque appel separe coute une relecture complete '
                .'du contexte. Les adresses s\'ecrivent « Sort/fireball », '
                .'« Monstre/goblin », « État/prone » ; la cle seule suffit quand '
                .'elle ne prete pas a confusion. Les cles sont les noms ANGLAIS '
                .'du document d\'origine, en minuscules et tirets.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'cles' => [
                        'type' => 'array',
                        'description' => 'Les adresses demandees, au maximum '
                            .self::MAX_ENTREES.'. Exemple : '
                            .'["Sort/fireball", "État/prone"].',
                        'items' => ['type' => 'string'],
                    ],
                ],
                'required' => ['cles'],
            ],
        ];
    }

    public function executer(array $entree, Campaign $campagne, ?Turn $tour = null): array
    {
        $demandees = array_values(array_filter(
            array_map(
                static fn (mixed $c): string => trim((string) $c),
                (array) ($entree['cles'] ?? []),
            ),
            static fn (string $c): bool => $c !== '',
        ));

        if ($demandees === []) {
            return ['trouve' => false, 'message' => 'Aucune adresse demandee.'];
        }

        $demandees = array_slice(array_unique($demandees), 0, self::MAX_ENTREES);

        $entrees = RuleSection::query()
            ->adressees($campagne->ruleset_id, $demandees)
            ->orderBy('order')
            ->get();

        if ($entrees->isEmpty()) {
            return $this->introuvables($demandees, $campagne);
        }

        $rendues = [];
        $tokens = 0;
        $tronquees = [];

        foreach ($entrees as $section) {
            if ($tokens + $section->token_count > self::MAX_TOKENS && $rendues !== []) {
                $tronquees[] = $section->adresse();

                continue;
            }

            $tokens += $section->token_count;
            $rendues[] = [
                'adresse' => $section->adresse(),
                'nom' => $section->nom_fr,
                'contenu' => $section->content,
            ];
        }

        $reponse = ['trouve' => true, 'entrees' => $rendues];

        // Ce qui n'a pas ete rendu doit se SAVOIR. Une entree avalee en
        // silence ferait arbitrer le MJ sur une regle qu'il croit avoir lue.
        $manquantes = $this->manquantes($demandees, $entrees);

        if ($manquantes !== []) {
            $reponse['introuvables'] = $manquantes;

            // Meme raison qu'au refus complet : une adresse sur trois qui
            // ne designe rien se paie aussi, et ne se voyait nulle part.
            Log::warning('Adresse de regle introuvable', [
                'partie' => $campagne->id,
                'ruleset' => $campagne->ruleset_id,
                'adresses' => $manquantes,
                'partielle' => true,
            ]);
        }

        if ($tronquees !== []) {
            $reponse['non_rendues'] = $tronquees;
            $reponse['message'] = 'Trop de texte pour un seul appel : '
                .'redemande ces adresses separement si tu en as besoin.';
        }

        return $reponse;
    }

    /**
     * @param  array<int, string>  $demandees
     * @return array<string, mixed>
     */
    private function introuvables(array $demandees, Campaign $campagne): array
    {
        // JOURNALISE, parce que la question « le MJ cherche-t-il a
        // l'aveugle ? » etait indecidable : rien ne gardait trace d'une
        // adresse qui ne designe rien, et la production ne conserve ni
        // INFO ni DEBUG. Une recherche infructueuse coute pourtant un
        // aller-retour entier, qui relit tout le prefixe en cache.
        Log::warning('Adresse de regle introuvable', [
            'partie' => $campagne->id,
            'ruleset' => $campagne->ruleset_id,
            'adresses' => $demandees,
        ]);

        return [
            'trouve' => false,
            'message' => 'Aucune entree a ces adresses : '.implode(', ', $demandees).'.',
            // La carte, pas le territoire : les categories coutent quelques
            // tokens et evitent au MJ de chercher a l'aveugle une seconde
            // fois, ce qui couterait un aller-retour de plus.
            'categories' => RuleSection::query()
                ->where('ruleset_id', $campagne->ruleset_id)
                ->distinct()
                ->orderBy('categorie')
                ->pluck('categorie'),
            'conseil' => 'Emploie `lister` pour trouver la bonne cle, ou '
                .'`consulter_regle` pour chercher par mots-cles.',
        ];
    }

    /**
     * @param  array<int, string>  $demandees
     * @param  Collection<int, RuleSection>  $trouvees
     * @return array<int, string>
     */
    private function manquantes(array $demandees, $trouvees): array
    {
        $cles = $trouvees->pluck('cle')->all();
        $adresses = $trouvees->map(fn (RuleSection $s) => $s->adresse())->all();

        return array_values(array_filter(
            $demandees,
            static fn (string $d): bool => ! in_array($d, $adresses, true)
                && ! in_array($d, $cles, true),
        ));
    }
}
