<?php

declare(strict_types=1);

namespace App\Services\Gm\Tools;

use App\Models\Campaign;
use App\Models\RuleSection;
use App\Models\Turn;

/**
 * La CARTE des regles : des noms et des adresses, jamais du contenu.
 *
 * Sans elle, le MJ cherche a l'aveugle, et une recherche ratee coute
 * exactement le meme prefixe en cache qu'une reussie : elle se paie donc
 * double, une fois pour rien et une fois pour recommencer.
 *
 * Cet outil ne rend QUE des noms et des cles. C'est ce qui le rend bon
 * marche et c'est tout son interet : trois cents sorts font quelques
 * milliers de tokens en noms, et plus de cent quatre-vingt mille en texte.
 * Ce qu'on vient chercher ici, c'est de quoi appeler `consulter_entree`
 * avec les bonnes adresses, du premier coup et toutes ensemble.
 */
class ListerLesEntrees implements OutilDeLecture
{
    /**
     * Un filtre qui ramene trois cents noms n'est pas un filtre. La borne
     * force a preciser plutot qu'a ratisser, et le compte total est rendu
     * pour que le MJ sache qu'il n'a pas tout vu.
     */
    private const MAX_RESULTATS = 60;

    public function nom(): string
    {
        return 'lister';
    }

    public function definition(Campaign $campagne): array
    {
        return [
            'name' => $this->nom(),
            'description' => 'Les NOMS et les ADRESSES des entrees d\'une categorie, '
                .'sans leur texte. Sert a retrouver la bonne adresse avant '
                .'d\'appeler `consulter_entree`. Filtre par mot si la categorie '
                .'est large : « Sort » en compte des centaines. N\'appelle pas '
                .'cet outil quand tu connais deja l\'adresse.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'categorie' => [
                        'type' => 'string',
                        'description' => 'La categorie a parcourir. Omets-la pour '
                            .'obtenir la liste des categories et leur taille.',
                    ],
                    'filtre' => [
                        'type' => 'string',
                        'description' => 'Un fragment de nom, francais ou anglais. '
                            .'Exemple : « dragon », « feu », « potion ».',
                    ],
                ],
                'required' => [],
            ],
        ];
    }

    public function executer(array $entree, Campaign $campagne, ?Turn $tour = null): array
    {
        $categorie = trim((string) ($entree['categorie'] ?? ''));
        $filtre = trim((string) ($entree['filtre'] ?? ''));

        if ($categorie === '') {
            return $this->categories($campagne);
        }

        $requete = RuleSection::query()
            ->where('ruleset_id', $campagne->ruleset_id)
            ->where('categorie', $categorie);

        if ($filtre !== '') {
            // `like` et non FULLTEXT : on cherche un fragment de NOM, pas un
            // sujet dans un texte. « drag » doit rendre les dragons.
            $motif = '%'.str_replace(['%', '_'], ['\%', '\_'], $filtre).'%';

            $requete->where(fn ($q) => $q
                ->where('nom_fr', 'like', $motif)
                ->orWhere('nom_en', 'like', $motif)
                ->orWhere('cle', 'like', $motif));
        }

        $total = (clone $requete)->count();

        if ($total === 0) {
            return [
                'trouve' => false,
                'message' => $filtre === ''
                    ? "Aucune entree dans la categorie « {$categorie} »."
                    : "Aucune entree de « {$categorie} » ne correspond a « {$filtre} ».",
                'categories_disponibles' => $this->categories($campagne)['categories'],
            ];
        }

        $entrees = $requete
            ->orderBy('nom_fr')
            ->limit(self::MAX_RESULTATS)
            ->get(['categorie', 'cle', 'nom_fr', 'nom_en']);

        $reponse = [
            'trouve' => true,
            'total' => $total,
            'entrees' => $entrees->map(fn (RuleSection $s) => [
                'adresse' => $s->adresse(),
                'nom' => $s->nom_fr,
                'nom_en' => $s->nom_en,
            ]),
        ];

        // Une liste tronquee en silence ferait croire au MJ qu'il a tout vu,
        // et il trancherait sur ce qu'il n'a pas lu.
        if ($total > self::MAX_RESULTATS) {
            $reponse['message'] = $total.' entrees au total, '.self::MAX_RESULTATS
                .' rendues. Precise le filtre pour voir les autres.';
        }

        return $reponse;
    }

    /**
     * @return array<string, mixed>
     */
    private function categories(Campaign $campagne): array
    {
        return [
            'trouve' => true,
            'categories' => RuleSection::query()
                ->where('ruleset_id', $campagne->ruleset_id)
                ->selectRaw('categorie, count(*) as entrees')
                ->groupBy('categorie')
                ->orderByDesc('entrees')
                ->pluck('entrees', 'categorie'),
        ];
    }
}
