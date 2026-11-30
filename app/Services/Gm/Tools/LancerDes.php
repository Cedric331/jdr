<?php

declare(strict_types=1);

namespace App\Services\Gm\Tools;

use App\Events\DiceRolled;
use App\Models\Campaign;
use App\Models\Turn;
use App\Services\Dice\DiceRoller;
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
    ) {}

    public function nom(): string
    {
        return 'lancer_des';
    }

    public function definition(): array
    {
        return [
            'name' => $this->nom(),
            'description' => 'Lance les des. Tu ne lances JAMAIS toi-meme : tu passes '
                .'par cet outil, qui calcule le jet cote serveur et l\'affiche aux '
                .'joueurs. Annonce la difficulte AVANT le jet. Un 20 naturel est une '
                .'reussite critique, un 1 naturel un echec critique.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'expression' => [
                        'type' => 'string',
                        'description' => 'Par exemple « 1d20+7 », « 2d6 », « 1d100 », '
                            .'« 1d10+3 ». Le modificateur comprend la caracteristique '
                            .'et les bonus de situation.',
                    ],
                    'difficulte' => [
                        'type' => 'integer',
                        'description' => 'Total a atteindre : 20 facile, 25 moyenne, '
                            .'30 difficile, 35 heroique. A omettre pour un jet de '
                            .'degats, de soins ou de quantite.',
                    ],
                    'personnage' => [
                        'type' => 'string',
                        'description' => 'Qui lance. Facultatif pour un jet du monde.',
                    ],
                    'raison' => [
                        'type' => 'string',
                        'description' => 'Ce qui est tente, en quelques mots.',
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

        $enregistre = $campagne->diceRolls()->create([
            ...$jet->pourLaBase(),
            'turn_id' => $tour?->id,
            'character_id' => $personnage?->id,
        ]);

        // Les joueurs voient le de tomber avant la narration qui en decoule.
        DiceRolled::dispatch($enregistre);

        return [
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
