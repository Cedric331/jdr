<?php

declare(strict_types=1);

namespace App\Services\Gm\Tools;

use App\Models\Campaign;
use App\Models\RuleSection;
use App\Models\Turn;

/**
 * Section de regles detaillee, par recherche FULLTEXT.
 *
 * Les 8 000 tokens de regles detaillees ne sont JAMAIS injectes : seules les
 * 1 900 tokens condenses le sont. Cet outil est ce qui rend ce choix
 * tenable.
 *
 * La recherche porte sur la VERSION epinglee par la partie : une evolution
 * des regles ne change pas ce que l'IA lit en cours de partie.
 */
class ConsulterRegle implements OutilDeLecture
{
    private const MAX_SECTIONS = 2;

    /**
     * Garde-fou : une recherche FULLTEXT peut tomber sur deux chapitres de
     * regles de trois mille tokens chacun, la ou une entree adressee en
     * coute six cents. C'est precisement pourquoi cet outil n'est plus que
     * le secours.
     */
    private const MAX_TOKENS = 8000;

    public function nom(): string
    {
        return 'consulter_regle';
    }

    public function definition(Campaign $campagne): array
    {
        return [
            'name' => $this->nom(),
            'description' => 'Texte integral d\'une section de regles : tables d\'armes '
                .'et d\'armures, prix, distances entre lieux, details de combat, '
                .'de sante, de charge ou de reputation. A utiliser des qu\'un '
                .'chiffre precis manque, plutot que de l\'estimer.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'sujet' => [
                        'type' => 'string',
                        'description' => 'Mots-cles du sujet recherche, par exemple '
                            .'« solidite armure », « distance Edoras Minas Tirith », '
                            .'« charge encombrement ».',
                    ],
                ],
                'required' => ['sujet'],
            ],
        ];
    }

    public function executer(array $entree, Campaign $campagne, ?Turn $tour = null): array
    {
        $sujet = trim((string) ($entree['sujet'] ?? ''));

        $sections = RuleSection::query()
            ->where('ruleset_id', $campagne->ruleset_id)
            ->recherche($sujet)
            ->limit(self::MAX_SECTIONS)
            ->get(['slug', 'title', 'content', 'token_count']);

        if ($sections->isEmpty()) {
            // Rendre la liste des titres a l'echec etait une bonne idee a
            // vingt-trois sections. A mille cinq cents, c'est une avalanche
            // payee plein tarif pour une recherche qui a deja echoue : on
            // rend la CARTE des categories, et de quoi la parcourir.
            return [
                'trouve' => false,
                'message' => "Aucune section ne correspond a « {$sujet} ».",
                'categories' => RuleSection::query()
                    ->where('ruleset_id', $campagne->ruleset_id)
                    ->selectRaw('categorie, count(*) as entrees')
                    ->groupBy('categorie')
                    ->orderByDesc('entrees')
                    ->pluck('entrees', 'categorie'),
                'conseil' => 'Emploie `lister` pour parcourir une categorie, '
                    .'puis `consulter_entree` avec les adresses trouvees.',
            ];
        }

        $tokens = 0;

        $retenues = $sections->filter(function (RuleSection $s) use (&$tokens): bool {
            $tokens += $s->token_count;

            return $tokens <= self::MAX_TOKENS || $tokens === $s->token_count;
        });

        return [
            'trouve' => true,
            'sections' => $retenues->map(fn (RuleSection $s) => [
                'titre' => $s->title,
                'contenu' => $s->content,
            ])->values(),
        ];
    }
}
