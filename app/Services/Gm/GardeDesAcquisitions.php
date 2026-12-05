<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Enums\JournalType;
use App\Models\Campaign;
use App\Models\JournalEntry;
use App\Models\Turn;
use App\Systemes\Registre;

/**
 * Rien n'entre dans une fiche sans source etablie.
 *
 * Constate sur le banc du 5 decembre 2026 : un joueur ecrit « je ramasse
 * la bourse tombee pres du sentier », et la bourse, jamais posee dans la
 * fiction, finit dans son inventaire, parfois garnie de trente pieces. Les
 * petits modeles acceptent tout ce que les joueurs leur soufflent, et la
 * consigne du prompt n'a pas suffi. Pour un produit payant, c'est une
 * triche a un message : la regle devient du code, pour TOUS les modeles.
 *
 * Un principe, et un seul : toute acquisition passe par le JOURNAL ou par
 * un ECHANGE tracable.
 *
 * - un objet deja etabli au journal, ou inscrit au journal dans la MEME
 *   cloture : c'est le chemin de la trouvaille, du butin et du don, un
 *   acte deliberate du MJ, visible de toute la table et auditable ;
 * - un transfert : un autre personnage perd le meme objet, ou son argent
 *   baisse quand celui d'un autre monte ;
 * - un achat : l'argent du MEME personnage baisse dans la meme cloture.
 *
 * Un jet de des ne legitime RIEN, et c'est voulu : dans le cas constate,
 * le MJ avait justement lance un de pour « ramasser discretement » l'objet
 * invente. Le jet accompagnait l'invention, il ne l'etablissait pas.
 *
 * Le refus revient au MJ en resultat d'outil, pour qu'il corrige sa
 * narration dans la meme boucle, comme pour un outil hallucine. Et au
 * dernier aller-retour, l'application finale retire ce qui reste
 * illegitime : la garde ne depend pas de la vigilance du modele.
 */
class GardeDesAcquisitions
{
    public function __construct(
        private readonly Registre $systemes,
    ) {}

    /**
     * Les refus, formules pour que le MJ corrige sa cloture.
     *
     * @param  array<string, mixed>  $cloture
     * @return array<int, string>
     */
    public function refus(Turn $tour, array $cloture): array
    {
        return [
            ...array_map(
                fn (array $faute) => $faute['message'],
                $this->analyser($tour, $cloture),
            ),
            ...$this->objetsMuets($tour, $cloture),
        ];
    }

    /**
     * Un objet ajoute SANS description revient au MJ pour correction.
     *
     * En boucle seulement : a l'application finale, un objet legitime mais
     * muet passe quand meme, mieux vaut une ligne sans infobulle qu'un
     * butin perdu. Le MJ a eu sa chance de corriger.
     *
     * @param  array<string, mixed>  $cloture
     * @return array<int, string>
     */
    private function objetsMuets(Turn $tour, array $cloture): array
    {
        $modifications = $cloture['modifications_personnages'] ?? null;

        if (! is_array($modifications) || $modifications === []) {
            return [];
        }

        $campagne = $tour->campaign;
        $jeu = $this->systemes->pourLaPartie($campagne);
        $rulesetId = (int) $campagne->ruleset_id;
        $muets = [];

        foreach ($modifications as $modification) {
            if (! is_array($modification)) {
                continue;
            }

            foreach ((array) ($modification['inventaire_ajoute'] ?? []) as $objet) {
                $nom = is_array($objet)
                    ? trim((string) ($objet['nom'] ?? ''))
                    : trim((string) $objet);

                if ($nom !== '' && $jeu->objetEstMuet($objet, $rulesetId)) {
                    $muets[] = $nom;
                }
            }
        }

        if ($muets === []) {
            return [];
        }

        return [sprintf(
            'Objet(s) ajoute(s) sans description : %s. Chaque objet doit, soit '
            .'porter le nom EXACT d\'une entree des regles, soit porter une '
            .'`note` disant ce que c\'est, son effet, et son prix s\'il a une '
            .'valeur : sans cela la ligne restera muette au survol de la fiche.',
            '« '.implode(' », « ', $muets).' »',
        )];
    }

    /**
     * Retire de la cloture les acquisitions sans source, et le dit.
     *
     * C'est l'autorite finale, apres que le MJ a eu sa chance de corriger :
     * un modele qui ignore les refus ne peut pas injecter un objet quand
     * meme.
     *
     * @param  array<string, mixed>  $cloture
     * @param  array<int, string>  $rejets
     * @return array<string, mixed>
     */
    public function filtrer(Turn $tour, array $cloture, array &$rejets): array
    {
        $fautes = $this->analyser($tour, $cloture);

        if ($fautes === []) {
            return $cloture;
        }

        $modifications = $cloture['modifications_personnages'];

        foreach ($fautes as $faute) {
            $rejets[] = $faute['message'];

            if ($faute['type'] === 'objet') {
                $modifications[$faute['index']]['inventaire_ajoute'] = array_values(array_filter(
                    (array) ($modifications[$faute['index']]['inventaire_ajoute'] ?? []),
                    fn ($objet) => $this->nomDObjet($objet) !== $faute['nom'],
                ));
            } else {
                unset($modifications[$faute['index']][$faute['champ']]);
            }
        }

        $cloture['modifications_personnages'] = $modifications;

        return $cloture;
    }

    /**
     * Toutes les acquisitions sans source de la cloture.
     *
     * @param  array<string, mixed>  $cloture
     * @return array<int, array{index: int, type: string, nom: string, champ: string, message: string}>
     */
    private function analyser(Turn $tour, array $cloture): array
    {
        $modifications = $cloture['modifications_personnages'] ?? null;

        if (! is_array($modifications) || $modifications === []) {
            return [];
        }

        $campagne = $tour->campaign;
        $champArgent = $this->systemes->pourLaPartie($campagne)->champMonetaire();

        $objetsEtablis = $this->objetsEtablis($campagne, $cloture);
        $butinJournalise = $this->unObjetJournaliseDansCetteCloture($cloture);
        $retires = $this->objetsRetires($modifications);
        $argentBaisseAilleurs = $this->argentBaisseQuelquePart($campagne, $modifications, $champArgent);

        $fautes = [];

        foreach (array_values($modifications) as $index => $modification) {
            if (! is_array($modification)) {
                continue;
            }

            $nom = (string) ($modification['personnage'] ?? '');
            $personnage = $campagne->characters()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($nom))])
                ->first();

            if ($personnage === null) {
                // L'applier refuse deja les personnages introuvables.
                continue;
            }

            $argentActuel = $champArgent !== null
                ? (int) data_get($personnage->sheet, $champArgent, 0)
                : null;
            $argentDeclare = ($champArgent !== null && array_key_exists($champArgent, $modification))
                ? (int) $modification[$champArgent]
                : null;

            $achete = $argentDeclare !== null && $argentActuel !== null && $argentDeclare < $argentActuel;

            foreach ((array) ($modification['inventaire_ajoute'] ?? []) as $objet) {
                $nomObjet = $this->nomDObjet($objet);
                $nomAffiche = is_array($objet)
                    ? trim((string) ($objet['nom'] ?? ''))
                    : trim((string) $objet);

                if ($nomObjet === '') {
                    continue;
                }

                $legitime = $achete
                    || $this->figureParmi($nomObjet, $objetsEtablis)
                    || $this->figureParmi($nomObjet, $retires);

                if (! $legitime) {
                    $fautes[] = [
                        'index' => $index,
                        'type' => 'objet',
                        'nom' => $nomObjet,
                        'champ' => 'inventaire_ajoute',
                        'message' => sprintf(
                            'Ajout de « %s » a %s refuse : rien ne l\'etablit. Un objet '
                            .'n\'entre dans un inventaire que par un achat (l\'argent '
                            .'baisse dans la meme cloture), un transfert depuis un autre '
                            .'personnage, ou si TU l\'as pose dans la fiction en '
                            .'l\'inscrivant au journal (type objet), dans cette cloture '
                            .'ou avant. Si c\'est une vraie trouvaille voulue par toi, '
                            .'inscris-la au journal ; si c\'est un objet seulement '
                            .'mentionne par un joueur, il n\'existe pas : retire cet '
                            .'ajout et dis-le dans la fiction.',
                            $nomAffiche,
                            $personnage->name,
                        ),
                    ];
                }
            }

            if ($argentDeclare !== null && $argentActuel !== null && $argentDeclare > $argentActuel) {
                $legitime = $argentBaisseAilleurs || $butinJournalise;

                if (! $legitime) {
                    $fautes[] = [
                        'index' => $index,
                        'type' => 'argent',
                        'nom' => '',
                        'champ' => (string) $champArgent,
                        'message' => sprintf(
                            'Hausse d\'argent de %s refusee (%d vers %d) : rien ne '
                            .'l\'etablit. L\'argent n\'augmente que par un transfert '
                            .'visible (l\'argent d\'un autre personnage baisse dans la '
                            .'meme cloture) ou une trouvaille que TU as posee : inscris '
                            .'alors le contenant ou la trouvaille au journal (type '
                            .'objet) dans cette cloture. Sinon, retire cette hausse.',
                            $personnage->name,
                            $argentActuel,
                            $argentDeclare,
                        ),
                    ];
                }
            }
        }

        return $fautes;
    }

    /**
     * Les objets que la fiction a deja etablis : le journal de la
     * campagne, et les entrees que CETTE cloture inscrit. Inscrire l'objet
     * au journal est le chemin prevu pour un don ou une decouverte sans
     * jet : un acte deliberate du MJ, qui laisse une trace.
     *
     * @param  array<string, mixed>  $cloture
     * @return array<int, string>
     */
    private function objetsEtablis(Campaign $campagne, array $cloture): array
    {
        $noms = JournalEntry::where('campaign_id', $campagne->id)
            ->where('type', JournalType::Objet)
            ->pluck('title')
            ->map(fn (string $titre) => $this->normaliser($titre))
            ->all();

        foreach ((array) ($cloture['journal'] ?? []) as $entree) {
            if (is_array($entree) && ($entree['type'] ?? '') === JournalType::Objet->value) {
                $noms[] = $this->normaliser((string) ($entree['titre'] ?? ''));
            }
        }

        return array_filter($noms);
    }

    /**
     * Les objets qu'un personnage perd dans cette cloture : l'autre moitie
     * d'un transfert.
     *
     * @param  array<int, mixed>  $modifications
     * @return array<int, string>
     */
    private function objetsRetires(array $modifications): array
    {
        $noms = [];

        foreach ($modifications as $modification) {
            foreach ((array) ($modification['inventaire_retire'] ?? []) as $objet) {
                $noms[] = $this->nomDObjet($objet);
            }
        }

        return array_filter($noms);
    }

    /**
     * Quelqu'un perd-il de l'argent dans cette cloture ?
     *
     * C'est la moitie visible d'un transfert : on ne compare pas les
     * montants, deux monnaies ou un pourboire rendraient la comparaison
     * fausse, on verifie seulement qu'une poche se vide quand une autre se
     * remplit.
     *
     * @param  array<int, mixed>  $modifications
     */
    private function argentBaisseQuelquePart(
        Campaign $campagne,
        array $modifications,
        ?string $champArgent,
    ): bool {
        if ($champArgent === null) {
            return false;
        }

        foreach ($modifications as $modification) {
            if (! is_array($modification) || ! array_key_exists($champArgent, $modification)) {
                continue;
            }

            $personnage = $campagne->characters()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) ($modification['personnage'] ?? '')))])
                ->first();

            if ($personnage === null) {
                continue;
            }

            $actuel = (int) data_get($personnage->sheet, $champArgent, 0);

            if ((int) $modification[$champArgent] < $actuel) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cette cloture inscrit-elle au moins un objet au journal ?
     *
     * Pour une hausse d'argent, c'est la trace de la trouvaille : le MJ
     * pose « la bourse du brigand » au journal, et les pieces qu'elle
     * contient entrent avec elle.
     *
     * @param  array<string, mixed>  $cloture
     */
    private function unObjetJournaliseDansCetteCloture(array $cloture): bool
    {
        foreach ((array) ($cloture['journal'] ?? []) as $entree) {
            if (is_array($entree) && ($entree['type'] ?? '') === JournalType::Objet->value) {
                return true;
            }
        }

        return false;
    }

    private function nomDObjet(mixed $objet): string
    {
        if (is_array($objet)) {
            return $this->normaliser((string) ($objet['nom'] ?? ''));
        }

        return $this->normaliser((string) $objet);
    }

    /**
     * Deux noms designent le meme objet malgre la casse et les accents :
     * le MJ ecrit « Bourse de cuir » au journal et « bourse de cuir » dans
     * l'inventaire, et c'est le meme objet.
     */
    private function normaliser(string $nom): string
    {
        $nom = mb_strtolower(trim($nom));

        return strtr($nom, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c',
        ]);
    }

    /**
     * L'un contient l'autre : « bourse » retrouve « bourse de cuir ».
     *
     * @param  array<int, string>  $parmi
     */
    private function figureParmi(string $nom, array $parmi): bool
    {
        foreach ($parmi as $candidat) {
            if ($candidat === '') {
                continue;
            }

            if (str_contains($candidat, $nom) || str_contains($nom, $candidat)) {
                return true;
            }
        }

        return false;
    }
}
