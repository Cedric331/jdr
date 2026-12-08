<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Models\AiModel;
use App\Models\Message;
use App\Models\Turn;

/**
 * Une tentative se joue aux des, elle ne se tranche pas dans la prose.
 *
 * Mesure du 7 decembre 2026, meme scenario joue quatre fois : Haiku 5.5
 * lance 0,78 a 1,45 de par tour quand Opus en lance 3,17. Il ne triche
 * pas, il TRANCHE : il decide dans son recit ce qu'un jet devait decider,
 * et la table n'a rien a verifier. La section 1 des regles est pourtant
 * nette, « tous les jets sont faits avec un script et affiches ».
 *
 * La consigne seule a ete essayee et n'a rien donne : une huitieme regle
 * imperative dans le bloc de discipline n'a pas deplace le chiffre au-dela
 * de la variance entre deux executions. C'est donc du code, comme pour les
 * acquisitions sans source : une regle qui depend de la vigilance du
 * modele n'est pas une regle.
 *
 * Trois bornes, et chacune evite un degat :
 *
 * - elle ne regarde QUE les modeles prescriptifs. Opus lance deja ses des,
 *   le rappel ne se declencherait jamais chez lui, et il paie ses
 *   allers-retours bien plus cher ;
 * - elle ne se declenche que sur un tour a ZERO jet, jamais action par
 *   action. Reclamer un de par geste donnerait l'inverse du but : les
 *   regles disent « aucun jet pour une action banale ou sure », et un MJ
 *   qui fait lancer pour traverser une piece est pire qu'un MJ qui ne
 *   lance pas assez ;
 * - c'est un RAPPEL, pas un veto. Le MJ peut le renvoyer en cloturant a
 *   nouveau sans jet : rien ne l'oblige, et c'est voulu. On ne veut pas
 *   d'un modele qui lance des des pour se debarrasser du garde.
 */
class GardeDesJets
{
    /**
     * Les verbes qui disent une TENTATIVE, c'est-a-dire une action dont
     * l'issue n'est pas acquise.
     *
     * La liste est volontairement courte et sans ambiguite : chaque entree
     * designe un geste que les regles font passer par un jet. Les verbes
     * de deplacement et de parole en sont absents, parce qu'on marche et
     * qu'on parle sans rien risquer.
     *
     * @var list<string>
     */
    private const TENTATIVES = [
        'fouille', 'fouiller', 'cherche', 'chercher', 'pist', 'suis les traces',
        'ecoute', 'écoute', 'crochet', 'force la', 'forcer la', 'enfonce',
        'grimpe', 'grimper', 'escalad', 'saute', 'sauter', 'nage',
        'cache', 'cacher', 'discret', 'faufil', 'approche sans',
        'convainc', 'convaincre', 'persuad', 'marchand', 'negoci', 'négoci',
        'intimid', 'menti', 'mentir', 'bluff',
        'soigne', 'soigner', 'panse', 'desarm', 'désarm', 'assomm',
        'attaque', 'attaquer', 'frappe', 'frapper', 'tire sur', 'vise',
        'tente', 'tenter', 'essaie', 'essayer', 'j\'examine', 'examiner',
        'observe', 'guette', 'repere', 'repère', 'detecte', 'détecte',
        'fuit', 'fuir', 'esquive', 'resiste', 'résiste',
    ];

    /**
     * Ce que le MJ doit corriger, ou rien.
     *
     * @param  array<string, mixed>  $cloture
     * @return array<int, string>
     */
    public function refus(Turn $tour, array $cloture, ?AiModel $modele): array
    {
        if ($modele?->prompt_prescriptif !== true) {
            return [];
        }

        // Un jet deja lance, ou un jet DECLARE pour apres la narration :
        // dans les deux cas le hasard a tranche, et le garde se tait.
        if ($tour->diceRolls()->exists() || $this->jetsDiffieres($cloture)) {
            return [];
        }

        $tentative = $this->premiereTentative($tour);

        if ($tentative === null) {
            return [];
        }

        return [
            'Ce tour se cloture sans un seul jet, alors qu\'un joueur a '
            ."tente quelque chose : « {$tentative} ». Les regles veulent "
            .'que tout ce qui peut echouer passe par `lancer_des`, avec sa '
            .'difficulte annoncee, AVANT d\'etre raconte : la table doit '
            .'pouvoir verifier. Lance ce qui manque et clotura a nouveau. '
            .'Si l\'issue etait vraiment certaine, clotura tel quel : '
            .'c\'est ton arbitrage.',
        ];
    }

    /**
     * La premiere action de joueur qui engage une tentative, abregee.
     *
     * Elle est citee au MJ : un rappel qui nomme l'action se corrige, un
     * rappel general se contourne.
     */
    private function premiereTentative(Turn $tour): ?string
    {
        $actions = $tour->campaign->messages()
            ->envoyableAIa()
            ->where('turn_id', $tour->id)
            ->orderBy('id')
            ->get();

        foreach ($actions as $action) {
            // Une question de regles n'est pas une action : le joueur n'a
            // rien fait dans la fiction ce tour-ci.
            if ($action->estHorsFiction() || ! $this->estUneAction($action)) {
                continue;
            }

            $texte = mb_strtolower($action->content);

            foreach (self::TENTATIVES as $verbe) {
                if (str_contains($texte, $verbe)) {
                    return mb_substr(trim($action->content), 0, 120);
                }
            }
        }

        return null;
    }

    /** Les mots du MJ et du serveur ne sont pas des tentatives. */
    private function estUneAction(Message $message): bool
    {
        return $message->user_id !== null;
    }

    /** @param  array<string, mixed>  $cloture */
    private function jetsDiffieres(array $cloture): bool
    {
        $differes = $cloture['jets_differes'] ?? null;

        return is_array($differes) && $differes !== [];
    }
}
