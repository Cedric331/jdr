<?php

declare(strict_types=1);

namespace App\Services\Gm\Tools;

use App\Events\DiceRolled;
use App\Models\Campaign;
use App\Models\Turn;
use App\Services\Dice\DiceRoller;
use App\Systemes\Registre;
use InvalidArgumentException;

/**
 * Jet de des calcule par le SERVEUR.
 *
 * Les regles l'exigent (section 1) : « tous les jets sont faits avec un
 * script et affiches », la difficulte est annoncee avant le jet, et aucun
 * resultat n'est modifie. L'IA demande un jet, elle ne le fabrique pas.
 *
 * Le resultat est enregistre et diffuse aux joueurs au moment meme ou il est
 * calcule : ils le voient avant la narration qui en decoule.
 */
class LancerDes implements OutilDeLecture
{
    public function __construct(
        private readonly DiceRoller $des,
        private readonly Registre $systemes,
    ) {}

    public function nom(): string
    {
        return 'lancer_des';
    }

    public function definition(Campaign $campagne): array
    {
        // Les echelles et la forme des expressions viennent du JEU : la
        // Terre du Milieu compte 20 facile et 35 heroique, D&D 10 facile et
        // 25 tres difficile. Les ecrire ici ferait annoncer au MJ des
        // difficultes d'un autre jeu, et il les annonce AVANT le jet :
        // l'erreur serait invisible et jouee.
        $conventions = $this->systemes->pourLaPartie($campagne)->conventionsDeDes();

        return [
            'name' => $this->nom(),
            'description' => 'Lance les des. Tu ne lances JAMAIS toi-meme : tu passes '
                .'par cet outil, qui calcule le jet cote serveur et l\'affiche aux '
                .'joueurs. Annonce la difficulte AVANT le jet. '
                .$conventions['critiques'],
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'expression' => [
                        'type' => 'string',
                        'description' => $conventions['expression'],
                    ],
                    'difficulte' => [
                        'type' => 'integer',
                        'description' => $conventions['difficulte'],
                    ],
                    'personnage' => [
                        'type' => 'string',
                        'description' => 'Qui lance. Facultatif pour un jet du monde.',
                    ],
                    'raison' => [
                        'type' => 'string',
                        'description' => 'Ce qui est tente, en quelques mots.',
                    ],
                    'cache' => [
                        'type' => 'boolean',
                        'description' => 'Jet SECRET, invisible des joueurs jusqu\'a ce '
                            .'que tu le reveles. Pour tout ce que le personnage ne peut '
                            .'pas savoir : etre suivi, remarquer un piege, deviner un '
                            .'mensonge, etre repere. Lance-en aussi quand il ne se passe '
                            .'rien, sinon un jet annonce un danger a coup sur. Tu le '
                            .'reveles par `jets_reveles` dans `cloturer_tour` au moment '
                            .'ou il PRODUIT un effet, meme des scenes ou des jours plus '
                            .'tard. Un jet sans effet visible peut rester secret.',
                    ],
                ],
                'required' => ['expression'],
            ],
        ];
    }

    public function executer(array $entree, Campaign $campagne, ?Turn $tour = null): array
    {
        $expression = (string) ($entree['expression'] ?? '');

        try {
            $jet = $this->des->lancer(
                expression: $expression,
                difficulte: isset($entree['difficulte']) ? (int) $entree['difficulte'] : null,
                raison: $entree['raison'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return [
                'erreur' => $e->getMessage(),
                'exemples' => ['1d20+7', '2d6', '1d100', '1d10+3'],
            ];
        }

        $personnage = isset($entree['personnage'])
            ? $campagne->characters()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $entree['personnage'])])
                ->first()
            : null;

        $cache = (bool) ($entree['cache'] ?? false);

        $enregistre = $campagne->diceRolls()->create([
            ...$jet->pourLaBase(),
            'turn_id' => $tour?->id,
            'character_id' => $personnage?->id,
            'secret' => $cache,
        ]);

        // Les joueurs voient le de tomber avant la narration qui en decoule,
        // SAUF s'il est cache : la diffusion est ce qui le rendrait visible,
        // et un jet secret diffuse puis masque a l'ecran serait deja lisible
        // dans la console du navigateur.
        if (! $cache) {
            DiceRolled::dispatch($enregistre);
        }

        return [
            // L'identifiant sert au MJ a reveler ce jet precis plus tard.
            'id' => $enregistre->id,
            'cache' => $cache,
            'expression' => $jet->expression,
            'des' => $jet->des(),
            'modificateur' => $jet->modificateur,
            'total' => $jet->total,
            'difficulte' => $jet->difficulte,
            'reussi' => $jet->estReussi(),
            'reussite_critique' => $jet->reussiteCritique,
            'echec_critique' => $jet->echecCritique,
            'affichage' => $jet->enTexte(),
        ];
    }
}
