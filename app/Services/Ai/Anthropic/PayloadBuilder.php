<?php

declare(strict_types=1);

namespace App\Services\Ai\Anthropic;

use App\Services\Ai\PromptBlock;
use App\Services\Ai\PromptContext;

/**
 * Traduit un PromptContext en corps de requete Anthropic.
 *
 * Cette classe est volontairement PURE : aucun appel reseau, aucune
 * dependance au conteneur. C'est ce qui permet de verifier par des tests,
 * sans cle d'API, que la requete envoyee respecte les regles de cout du
 * projet, a commencer par les deux pieges qui coutent le plus cher :
 *
 *  1. la reflexion adaptative, ACTIVE par defaut sur certains modeles si on
 *     omet le parametre, dont les tokens sont factures au prix de SORTIE ;
 *  2. `temperature`, refuse par ces memes modeles, qui ferait echouer
 *     l'appel entier avec une erreur 400.
 */
class PayloadBuilder
{
    /**
     * @param  array<int, array<string, mixed>>  $historique  Tours d'outils deja joues
     * @param  bool  $forcerLaCloture  Dernier aller-retour : seule la cloture est permise
     * @return array<string, mixed>
     */
    public function construire(
        PromptContext $contexte,
        array $historique = [],
        bool $forcerLaCloture = false,
    ): array {
        $modele = $contexte->modele;

        $corps = [
            'model' => $modele->model_id,
            'maxTokens' => $contexte->maxTokens,
            'system' => $this->system($contexte),
            'messages' => [...$this->messages($contexte), ...$historique],
            'tools' => $this->outils($contexte),
        ];

        // Les modeles prescriptifs rendent parfois un tour en texte seul,
        // sans jamais appeler `cloturer_tour` : rien n'est applique, le
        // tour est paye pour rien. Constate sur Sonnet 5 (banc du
        // 5 decembre 2026), et la consigne, meme repetee en tete et en
        // pied de bloc, n'a pas suffi. Une regle qui depend de la
        // vigilance du modele n'est pas une regle : `any` rend la reponse
        // en texte seul impossible cote API. Le texte libre reste permis
        // AVANT l'appel, rien ne change pour la narration.
        //
        // Mais `any` a son propre piege, constate dans la foulee : force
        // d'appeler UN outil a chaque aller-retour, le modele peut
        // enchainer les lectures jusqu'au plafond de la boucle sans jamais
        // cloturer, et le tour se resout muet. Au dernier aller-retour, on
        // ne lui laisse donc plus que la cloture.
        //
        // Et la generation 5.5 refuse `tool_choice` force par une 400
        // (constate le 6 decembre 2026) : pour elle, pas de verrou, la
        // discipline repose sur le bloc prescriptif et sur sa reflexion
        // adaptative, celle dont l'absence faisait justement perdre la
        // cloture a Sonnet 5.
        if ($modele->prompt_prescriptif && $modele->supporte_tool_choice) {
            $corps['toolChoice'] = $forcerLaCloture
                ? ['type' => 'tool', 'name' => $contexte->sortie]
                : ['type' => 'any'];
        }

        // Le piege n'est pas d'activer la reflexion, c'est de l'OUBLIER :
        // sur les modeles concernes, omettre le parametre l'active, et ses
        // tokens sont factures au prix de SORTIE. On se prononce donc
        // toujours explicitement.
        //
        // Mais la FACON de se prononcer depend de la generation du modele,
        // et c'est le registre qui la porte. Les modeles recents refusent
        // `disabled` par une erreur 400 : il faut `adaptive`, et c'est
        // `output_config.effort` qui regle alors le volume de reflexion.
        if ($modele->supporte_reflexion || $modele->reflexion_active_par_defaut) {
            $corps['thinking'] = ['type' => $modele->mode_reflexion ?: 'disabled'];
        }

        // `temperature` est refuse par les modeles recents, et le projet ne
        // s'en sert pas : la variete vient du prompt, pas du tirage.
        // On ne l'envoie donc jamais, meme quand le modele l'accepte.

        // L'effort du registre prime sur le reglage global : high est le
        // bon niveau pour la narration d'Opus et de Sonnet, mais il faisait
        // trop refléchir Haiku 5.5 (36 s par tour mesurees), et un modele
        // choisi pour sa vitesse ne doit pas la perdre a un reglage pense
        // pour un autre. Nul, le champ s'efface derriere le global.
        $effort = $modele->effort ?: config('jdr.prompt.effort');

        // Toujours explicite quand le modele le comprend : un defaut d'API
        // peut changer d'un modele a l'autre, et la table a constate que
        // descendre l'effort degrade la narration. Mais tous ne le
        // comprennent pas : Haiku 4.5 rejette le parametre par une 400
        // (constate contre l'API vivante), et l'envoyer sans condition
        // rendait tout modele sans effort incapable de narrer. Le registre
        // tranche, comme pour `mode_reflexion`.
        if ($modele->supporte_effort && is_string($effort) && $effort !== '') {
            $corps['outputConfig'] = ['effort' => $effort];
        }

        return $corps;
    }

    /**
     * Blocs systeme, avec leur point de cache.
     *
     * @return array<int, array<string, mixed>>
     */
    private function system(PromptContext $contexte): array
    {
        return array_map(
            fn (PromptBlock $bloc) => $this->blocTexte($bloc, $contexte->cacheTtl),
            $contexte->blocsSysteme(),
        );
    }

    /**
     * Messages, dans l'ordre, chacun dans son propre tour.
     *
     * Un bloc = un message : c'est ce qui permet de poser un point de cache
     * a la frontiere exacte voulue, et de n'AJOUTER que du contenu d'un tour
     * a l'autre.
     *
     * @return array<int, array<string, mixed>>
     */
    private function messages(PromptContext $contexte): array
    {
        return array_map(
            fn (PromptBlock $bloc) => [
                'role' => $bloc->role,
                'content' => [$this->blocTexte($bloc, $contexte->cacheTtl)],
            ],
            $contexte->blocsMessages(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function blocTexte(PromptBlock $bloc, string $ttl): array
    {
        $texte = ['type' => 'text', 'text' => $bloc->contenu];

        if (! $bloc->cachable) {
            return $texte;
        }

        $texte['cacheControl'] = ['type' => 'ephemeral'];

        // La duree n'est precisee que si elle differe du defaut : un
        // parametre en moins est un octet en moins dans le prefixe.
        if (($bloc->ttl ?? $ttl) === '1h') {
            $texte['cacheControl']['ttl'] = '1h';
        }

        return $texte;
    }

    /**
     * Definitions d'outils, au format attendu par le SDK PHP.
     *
     * Le SDK emploie `inputSchema` en camelCase et le convertit lui-meme en
     * `input_schema` sur le fil.
     *
     * @return array<int, array<string, mixed>>
     */
    private function outils(PromptContext $contexte): array
    {
        return array_map(
            fn (array $outil) => [
                'name' => $outil['name'],
                'description' => $outil['description'],
                'inputSchema' => $outil['input_schema'],
            ],
            $contexte->outils,
        );
    }
}
