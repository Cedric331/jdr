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
        $systeme = $this->systemes->pourLaPartie($campagne);
        $conventions = $systeme->conventionsDeDes();

        return [
            'name' => $this->nom(),
            'description' => 'Lance les des. Tu ne lances JAMAIS toi-meme : tu passes '
                .'par cet outil, qui calcule le jet cote serveur et l\'affiche aux '
                .'joueurs. Annonce la difficulte AVANT le jet. Pour le jet d\'un '
                .'PERSONNAGE, prefere nommer sa competence ou sa caracteristique '
                .'plutot que d\'ecrire une expression : le serveur compose le jet '
                .'depuis la fiche, et ses modificateurs font foi. '
                .$conventions['critiques'],
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'expression' => [
                        'type' => 'string',
                        'description' => $conventions['expression']
                            .' Inutile pour le jet d\'un personnage : nomme plutot '
                            .'ce qu\'il tente, et le serveur compose.',
                    ],
                    // Ce que CE jeu sait composer : une competence et un
                    // avantage chez D&D, une caracteristique et un talent en
                    // Terre du Milieu. Dans le prefixe en cache, sans cout.
                    ...$systeme->champsDeJet(),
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
                            .'tard. Un jet sans effet visible peut rester secret. Et tout '
                            .'jet qui sert une action PRIVEE d\'un joueur est cache lui '
                            .'aussi : un jet visible affiche sa raison a toute la table.',
                    ],
                ],
                // Rien n'est requis : une expression brute OU une demande
                // composee (personnage + competence) sont deux chemins
                // valables, et l'outil explique s'il ne recoit ni l'un ni
                // l'autre.
                'required' => [],
            ],
        ];
    }

    public function executer(array $entree, Campaign $campagne, ?Turn $tour = null): array
    {
        $systeme = $this->systemes->pourLaPartie($campagne);

        // Le personnage se resout d'abord : c'est sur SA fiche que le
        // serveur compose un jet, et un nom mal orthographie doit se dire
        // au MJ plutot que de retomber en silence sur un de nu.
        $personnage = isset($entree['personnage'])
            ? $campagne->characters()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $entree['personnage'])])
                ->first()
            : null;

        $expression = trim((string) ($entree['expression'] ?? ''));
        $detail = null;

        $demandeComposition = array_intersect_key($entree, $systeme->champsDeJet()) !== [];

        if ($demandeComposition && $personnage === null) {
            return [
                'erreur' => isset($entree['personnage'])
                    ? 'Personnage introuvable : « '.$entree['personnage'].' ». Le jet '
                        .'se compose depuis sa fiche, verifie le nom.'
                    : 'Une competence ou une caracteristique se lance pour un '
                        .'PERSONNAGE : donne son nom dans `personnage`.',
            ];
        }

        if ($demandeComposition) {
            $compose = $systeme->composerUnJet((array) $personnage->sheet, $entree);

            if (isset($compose['erreur'])) {
                return ['erreur' => $compose['erreur']];
            }

            if ($compose !== null) {
                // La composition du serveur l'emporte sur une expression que
                // le MJ aurait donnee en plus : ses modificateurs font foi,
                // c'est toute la raison de ce chemin.
                $expression = $compose['expression'];
                $detail = $compose['detail'];
            }
        }

        if ($expression === '') {
            return [
                'erreur' => 'Donne une expression de des, ou nomme ce que le '
                    .'personnage tente (competence, caracteristique...).',
            ];
        }

        // Le detail du calcul rejoint la raison : les joueurs verifient un
        // modificateur sorti du serveur comme ils verifient un de.
        $raison = trim((string) ($entree['raison'] ?? ''));

        if ($detail !== null) {
            $raison = $raison === '' ? $detail : $raison.' — '.$detail;
        }

        try {
            $jet = $this->des->lancer(
                expression: $expression,
                difficulte: isset($entree['difficulte']) ? (int) $entree['difficulte'] : null,
                raison: $raison === '' ? null : $raison,
            );
        } catch (InvalidArgumentException $e) {
            return [
                'erreur' => $e->getMessage(),
                'exemples' => ['1d20+7', '2d6', '2d20kh1+5', '1d100'],
            ];
        }

        $cache = (bool) ($entree['cache'] ?? false);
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
