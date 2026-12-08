<?php

declare(strict_types=1);

namespace App\Services\Ai\Anthropic;

use Anthropic\Client;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\NarrationInterrompue;
use App\Services\Ai\NarrationResult;
use App\Services\Ai\PromptContext;
use App\Services\Ai\ReparationDesChamps;
use RuntimeException;
use Throwable;

/**
 * Acces reel a l'API Anthropic.
 *
 * La construction de la requete vit dans PayloadBuilder, qui est pur et
 * teste sans cle. Cette classe ne fait que porter l'appel et la boucle
 * d'outils.
 *
 * NOTE SUR LA DIFFUSION EN DIRECT
 * L'affichage au fil de l'ecriture est fait ici par decoupage de la reponse
 * recue, et non par consommation du flux SSE token par token. Le rendu est
 * le meme pour les joueurs, mais le gain de latence reel ne sera acquis
 * qu'en branchant `createStream()`, ce qui demande de verifier la forme
 * exacte des evenements contre l'API vivante. Tant qu'aucune cle n'existe,
 * ecrire ce decodage reviendrait a deviner. Le point de bascule est
 * volontairement isole dans `diffuser()`.
 */
class AnthropicNarrationProvider implements NarrationProvider
{
    /**
     * Garde-fou : une boucle d'outils qui s'emballe coute cher.
     *
     * C'est le plafond ABSOLU ; chaque modele peut porter le sien, plus
     * bas, dans le registre (`allers_retours_max`). Mesure sur la partie
     * longue du 5 decembre 2026 : sous `tool_choice: any`, Sonnet fouille
     * jusqu'au plafond sur les tours charges, et chaque aller relit tout
     * le prefixe. Opus ne depasse jamais 3.
     */
    private const MAX_ALLERS_RETOURS = 8;

    /** Taille des morceaux diffuses aux joueurs. */
    private const TAILLE_MORCEAU = 60;

    /**
     * Le filet de cloture : un tour rendu sans `cloturer_tour` n'applique
     * rien, il est paye pour rien. La generation 5.5 refuse `tool_choice`
     * par une 400, le verrou mecanique ne la couvre donc pas, et une regle
     * qui depend de la vigilance du modele n'est pas une regle : quand la
     * boucle s'acheve sans cloture, UNE relance repart avec cette consigne,
     * et la narration deja payee est conservee. La consigne interdit de
     * reecrire le recit : le champ `narration` de la cloture prime sur le
     * texte libre a l'application, et une redite doublerait le tour.
     */
    private const CONSIGNE_DE_RELANCE = 'Tu n\'as pas appelé `cloturer_tour` : '
        .'tant que ce n\'est pas fait, RIEN de ce tour n\'est appliqué et les '
        .'joueurs ne reçoivent rien. Appelle `cloturer_tour` maintenant. Si ta '
        .'narration est déjà écrite plus haut, ne la répète pas : laisse le '
        .'champ `narration` vide et remplis les autres champs du tour.';

    public function __construct(
        private readonly Client $client,
        private readonly PayloadBuilder $payloads,
    ) {}

    public function narrer(
        PromptContext $contexte,
        ?callable $surMorceau = null,
        ?callable $executerOutil = null,
        ?callable $validerCloture = null,
    ): NarrationResult {
        $debut = microtime(true);

        $historique = [];
        $narration = '';
        $cloture = [];
        $appelsOutils = [];

        $input = $cacheWrite = $cacheRead = $output = 0;
        $recitSignes = $reflexionSignes = $outilsSignes = 0;
        $allersRetours = 0;
        $stopReason = null;
        $modeleServi = null;

        $plafond = min(
            self::MAX_ALLERS_RETOURS,
            max(2, (int) ($contexte->modele->allers_retours_max ?: self::MAX_ALLERS_RETOURS)),
        );

        $relanceFaite = false;

        for ($tour = 0; $tour < $plafond; $tour++) {
            try {
                $reponse = $this->appeler($this->payloads->construire(
                    $contexte,
                    $historique,
                    // Dernier aller-retour : la cloture ou rien. Sans ce
                    // verrou, un modele force d'appeler un outil a
                    // chaque tour peut enchainer les lectures jusqu'au
                    // plafond et rendre un tour muet.
                    forcerLaCloture: $tour === $plafond - 1,
                ));
            } catch (Throwable $e) {
                // Les allers-retours deja servis ont ete factures : les
                // compteurs partent avec l'exception, pour que CostGuard
                // solde l'appel a son cout reel au lieu de zero.
                throw new NarrationInterrompue($e, $input, $cacheWrite, $cacheRead, $output, $modeleServi);
            }

            // Les compteurs s'additionnent sur tous les allers-retours : le
            // prompt est relu depuis le cache a chaque fois, donc ils sont
            // bon marche, mais ils ne sont pas gratuits. On compte aussi les
            // allers-retours eux-memes : CostGuard en estime quatre par
            // tour, et seule la mesure dira si c'est encore vrai.
            $allersRetours++;
            $usage = $reponse->usage ?? null;
            $input += (int) ($usage->inputTokens ?? 0);
            $cacheWrite += (int) ($usage->cacheCreationInputTokens ?? 0);
            $cacheRead += (int) ($usage->cacheReadInputTokens ?? 0);
            $output += (int) ($usage->outputTokens ?? 0);

            $stopReason = $reponse->stopReason ?? null;
            $modeleServi = $reponse->model ?? $contexte->modele->model_id;

            [$texte, $demandes, $reflexion] = $this->depouiller($reponse);

            // Comptes en SIGNES, et des les blocs recus : c'est la seule
            // mesure exacte dont on dispose, l'API ne detaillant pas ses
            // tokens de sortie par bloc.
            $recitSignes += mb_strlen($texte);
            $reflexionSignes += $reflexion;

            foreach ($demandes as $demande) {
                $entree = $demande['entree'];

                // La narration ecrite DANS la cloture est du recit, pas du
                // formulaire : certains modeles n'ecrivent jamais de bloc
                // de texte libre, et tout leur recit passait pour des
                // formulaires d'outils, ce qui faussait le diagnostic.
                if ($demande['nom'] === $contexte->sortie && is_string($entree['narration'] ?? null)) {
                    $recitSignes += mb_strlen($entree['narration']);
                    $entree['narration'] = '';
                }

                $outilsSignes += mb_strlen(
                    (string) json_encode($entree, JSON_UNESCAPED_UNICODE)
                );
            }

            if ($texte !== '') {
                $this->diffuser($texte, $surMorceau);
                $narration .= ($narration === '' ? '' : "\n\n").$texte;
            }

            if ($demandes === []) {
                // Tour rendu en texte seul, donc sans cloture : le filet
                // relance une fois, avec le recit deja paye dans
                // l'historique. La relance devient le dernier aller-retour,
                // cloture forcee pour les modeles qui acceptent
                // `tool_choice`, consigne seule pour les autres.
                if (! $relanceFaite) {
                    $relanceFaite = true;
                    $historique[] = ['role' => 'assistant', 'content' => $reponse->content];
                    $historique[] = ['role' => 'user', 'content' => self::CONSIGNE_DE_RELANCE];
                    // ETEND la boucle d'un tour, sans jamais la raccourcir :
                    // une affectation seche ramenait le plafond de 5 a 2
                    // quand le texte seul tombait au PREMIER appel, et
                    // c'est precisement le modele sans `tool_choice`
                    // (Haiku) qui peut rendre du texte seul (audit du
                    // 8 decembre 2026).
                    $plafond = max($plafond, $tour + 2);

                    continue;
                }

                break;
            }

            $resultats = [];

            foreach ($demandes as $demande) {
                if ($demande['nom'] === $contexte->sortie) {
                    // La cloture se VERIFIE avant de s'accepter : une
                    // acquisition sans source revient au MJ en resultat
                    // d'outil, et il corrige dans la meme boucle. Au
                    // dernier aller-retour, plus de seconde chance : la
                    // cloture est prise telle quelle, et l'application
                    // finale retirera ce qui reste illegitime.
                    $refusDeCloture = ($validerCloture !== null && $tour < $plafond - 1)
                        ? $validerCloture($demande['entree'])
                        : [];

                    if ($refusDeCloture !== []) {
                        $resultats[] = $this->resultatOutil($demande['id'], [
                            'erreur' => 'Cloture refusee. Corrige les points suivants '
                                .'puis rappelle `cloturer_tour` en entier.',
                            'refus' => array_values($refusDeCloture),
                        ]);

                        continue;
                    }

                    // La sortie d'ecriture termine le tour. On rend un
                    // accuse de reception pour que la conversation reste
                    // valide, mais on ne rappelle pas l'IA.
                    $cloture = $demande['entree'];
                    $resultats[] = $this->resultatOutil($demande['id'], ['ok' => true]);

                    continue;
                }

                $appelsOutils[] = ['nom' => $demande['nom'], 'entree' => $demande['entree']];

                $resultat = $executerOutil !== null
                    ? $executerOutil($demande['nom'], $demande['entree'])
                    : ['erreur' => 'Aucun executeur d\'outil fourni.'];

                $resultats[] = $this->resultatOutil($demande['id'], $resultat);
            }

            $historique[] = ['role' => 'assistant', 'content' => $reponse->content];

            // Dernier aller-retour consomme en lectures, toujours pas de
            // cloture : le meme filet, glisse dans le message des resultats
            // (deux messages utilisateur de suite seraient refuses).
            if ($cloture === [] && $tour === $plafond - 1 && ! $relanceFaite) {
                $relanceFaite = true;
                $resultats[] = ['type' => 'text', 'text' => self::CONSIGNE_DE_RELANCE];
                $plafond++;
            }

            $historique[] = ['role' => 'user', 'content' => $resultats];

            if ($cloture !== []) {
                break;
            }
        }

        return new NarrationResult(
            narration: trim($narration),
            cloture: $cloture,
            appelsOutils: $appelsOutils,
            inputTokens: $input,
            cacheWriteTokens: $cacheWrite,
            cacheReadTokens: $cacheRead,
            outputTokens: $output,
            latenceMs: (int) round((microtime(true) - $debut) * 1000),
            modele: $modeleServi,
            stopReason: $stopReason,
            recitSignes: $recitSignes,
            reflexionSignes: $reflexionSignes,
            outilsSignes: $outilsSignes,
            allersRetours: $allersRetours,
            clotureRendue: $cloture !== [],
            clotureRelancee: $relanceFaite,
        );
    }

    /**
     * L'unique point de sortie vers le reseau.
     *
     * Isole pour que la boucle d'outils, et surtout son filet de cloture,
     * se testent sans cle : le SDK rend ses services finals, impossibles a
     * doubler, alors que cette couture se remplace d'une ligne.
     *
     * @param  array<string, mixed>  $corps
     */
    protected function appeler(array $corps): mixed
    {
        return $this->client->messages->create(...$corps);
    }

    /**
     * Separe le texte des demandes d'outils dans une reponse.
     *
     * Les blocs de REFLEXION sont comptes au passage, et rien de plus :
     * ils ne sont ni diffuses ni gardes. Mais ils sont factures au tarif de
     * sortie et attendus a la vitesse de sortie, donc les ignorer laissait
     * croire que le MJ passait 44 secondes a ecrire deux mille signes.
     *
     * @return array{0: string, 1: array<int, array{id: string, nom: string, entree: array<string, mixed>}>, 2: int}
     */
    private function depouiller(mixed $reponse): array
    {
        $texte = '';
        $demandes = [];
        $reflexion = 0;

        foreach ($reponse->content ?? [] as $bloc) {
            $type = $bloc->type ?? null;

            if ($type === 'text') {
                $texte .= $bloc->text;

                continue;
            }

            if ($type === 'tool_use') {
                // Le modele laisse parfois fuir sa syntaxe d'appel d'outil
                // DANS une valeur (« </resume> <parameter name="traits"> »),
                // et ces balises partaient telles quelles jusqu'a la fiche
                // du joueur. Repare ici, au seul point par ou passent toutes
                // les reponses reelles.
                $demandes[] = [
                    'id' => $bloc->id,
                    'nom' => $bloc->name,
                    'entree' => ReparationDesChamps::reparer((array) $bloc->input),
                ];

                continue;
            }

            // Une reflexion chiffree ne rend pas son texte : on la compte
            // sur sa signature, faute de mieux, plutot que de l'oublier.
            if ($type === 'thinking') {
                $reflexion += mb_strlen((string) ($bloc->thinking ?? ''));
            } elseif ($type === 'redacted_thinking') {
                $reflexion += mb_strlen((string) ($bloc->data ?? ''));
            }
        }

        return [trim($texte), $demandes, $reflexion];
    }

    /**
     * @param  array<string, mixed>  $resultat
     * @return array<string, mixed>
     */
    private function resultatOutil(string $id, array $resultat): array
    {
        return [
            'type' => 'tool_result',
            'toolUseID' => $id,
            'content' => json_encode($resultat, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                ?: '{"erreur":"Resultat illisible."}',
        ];
    }

    /**
     * Point de bascule vers la diffusion token par token.
     *
     * @param  callable(string): void|null  $surMorceau
     */
    private function diffuser(string $texte, ?callable $surMorceau): void
    {
        if ($surMorceau === null) {
            return;
        }

        foreach (mb_str_split($texte, self::TAILLE_MORCEAU) as $morceau) {
            $surMorceau($morceau);
        }
    }

    /**
     * Construit le client a partir de la cle du .env.
     *
     * La cle n'est lue qu'ici, cote serveur, et n'est jamais stockee en base
     * ni envoyee au navigateur.
     */
    public static function depuisLaConfiguration(PayloadBuilder $payloads): self
    {
        $cle = config('services.anthropic.key');

        if (! is_string($cle) || $cle === '') {
            throw new RuntimeException(
                'ANTHROPIC_API_KEY absente. Renseignez-la dans le .env, ou laissez '
                .'le faux fournisseur prendre le relais.'
            );
        }

        return new self(new Client(apiKey: $cle), $payloads);
    }
}
