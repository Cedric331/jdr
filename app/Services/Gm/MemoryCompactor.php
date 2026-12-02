<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Enums\AiPurpose;
use App\Enums\MemoryLevel;
use App\Models\Campaign;
use App\Models\MemorySummary;
use App\Models\Message;
use App\Models\Scene;
use App\Services\Ai\Contracts\SummaryProvider;
use App\Services\Ai\TokenEstimator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Compactage de la memoire.
 *
 * C'est ce qui empeche le cout d'un tour d'augmenter avec l'age de la
 * campagne. Sans lui, le bloc des tours recents grossirait indefiniment et
 * chaque tour coûterait un peu plus que le precedent.
 *
 * Le principe : on n'enleve jamais un message isolement, cela changerait
 * le prefixe et ferait sauter le cache. On les absorbe par PAQUETS dans un
 * resume, et le bloc repart a zero.
 */
class MemoryCompactor
{
    /** Le resume de campagne reste court : il est injecte a chaque tour. */
    private const MAX_TOKENS_CAMPAGNE = 600;

    private const MAX_TOKENS_SCENE = 500;

    public function __construct(
        private readonly SummaryProvider $resumeur,
        private readonly TokenEstimator $estimateur,
        private readonly CostGuard $garde,
    ) {}

    /**
     * Poids actuel du bloc « tours recents ».
     */
    public function tokensEnAttente(Campaign $campagne): int
    {
        $textes = $this->messagesACompacter($campagne)->pluck('content')->all();

        return $this->estimateur->estimerBlocs($textes);
    }

    public function doitCompacter(Campaign $campagne): bool
    {
        $seuil = (int) $campagne->reglage('seuil_compactage_tokens', 6000);

        return $seuil > 0 && $this->tokensEnAttente($campagne) > $seuil;
    }

    /**
     * Absorbe les tours resolus dans le resume de scene.
     *
     * Renvoie null si rien n'etait a compacter, ou si le budget a refuse
     * l'appel : le jeu continue, le bloc restera simplement plus gros au
     * tour suivant.
     */
    public function compacter(Campaign $campagne): ?MemorySummary
    {
        $messages = $this->messagesACompacter($campagne);

        if ($messages->isEmpty()) {
            return null;
        }

        $modele = $campagne->modeleResume();

        if ($modele === null) {
            return null;
        }

        $scene = $campagne->sceneCourante();
        $existant = $this->resumeCourant($campagne, MemoryLevel::Scene, $scene);

        // Un resume verrouille dans Filament GELE le compactage de sa scene,
        // en amont de tout : payer un resume qui serait jete, puis marquer
        // les messages compactes sans qu'ils soient entres nulle part,
        // c'etait une amnesie silencieuse facturee. Les tours restent dans
        // le bloc brut jusqu'a la fin de la scene, rien n'est perdu.
        if ($existant?->locked === true) {
            return $existant;
        }

        $matiere = $this->matiere($messages, $existant?->content);

        $decision = $this->garde->verifierSimple(
            campagne: $campagne,
            modele: $modele,
            tokensEntree: $this->estimateur->estimer($matiere),
            maxTokensSortie: self::MAX_TOKENS_SCENE,
            objet: AiPurpose::Compactage,
        );

        if (! $decision->autorise) {
            return null;
        }

        $resultat = $this->resumeur->resumer(
            consigne: $this->consigneScene(),
            matiere: $matiere,
            modele: $decision->modele,
            maxTokens: self::MAX_TOKENS_SCENE,
        );

        $this->garde->enregistrer($decision->trace, $resultat);

        return DB::transaction(function () use ($campagne, $scene, $messages, $resultat, $existant) {
            $resume = $this->ecrireResume(
                campagne: $campagne,
                niveau: MemoryLevel::Scene,
                contenu: $resultat->narration,
                scene: $scene,
                premier: $messages->first()->id,
                dernier: $messages->last()->id,
                existant: $existant,
            );

            // Marques en bloc : le prefixe change une fois, pas a chaque
            // message.
            Message::query()
                ->whereIn('id', $messages->pluck('id'))
                ->update(['compacted' => true]);

            return $resume;
        });
    }

    /**
     * Fin de scene : le resume de scene est verse dans celui de campagne.
     *
     * C'est le seul moment ou « l'histoire jusqu'ici » est reecrite. Elle
     * reste bornee : injectee a chaque tour, elle ne doit pas deriver.
     */
    public function terminerScene(Scene $scene): ?MemorySummary
    {
        $campagne = $scene->campaign;
        $modele = $campagne->modeleResume();

        if ($modele === null) {
            return null;
        }

        $resumeScene = $this->resumeCourant($campagne, MemoryLevel::Scene, $scene);
        $resumeCampagne = $this->resumeCourant($campagne, MemoryLevel::Campagne);

        // Meme gel qu'au compactage de scene : un resume de campagne
        // verrouille ne s'ecrase pas, donc on ne paie pas un appel pour un
        // texte qui serait jete, et on ne marque rien compacte.
        if ($resumeCampagne?->locked === true) {
            return $resumeCampagne;
        }

        $restants = $this->messagesACompacter($campagne);

        $matiere = trim(implode("\n\n", array_filter([
            $resumeCampagne !== null ? "Histoire jusqu'ici :\n".$resumeCampagne->content : null,
            $resumeScene !== null ? "Scene qui s'acheve :\n".$resumeScene->content : null,
            $restants->isNotEmpty() ? "Derniers echanges :\n".$this->matiere($restants) : null,
        ])));

        if ($matiere === '') {
            return null;
        }

        $decision = $this->garde->verifierSimple(
            campagne: $campagne,
            modele: $modele,
            tokensEntree: $this->estimateur->estimer($matiere),
            maxTokensSortie: self::MAX_TOKENS_CAMPAGNE,
            objet: AiPurpose::ResumeScene,
        );

        if (! $decision->autorise) {
            return null;
        }

        $resultat = $this->resumeur->resumer(
            consigne: $this->consigneCampagne(),
            matiere: $matiere,
            modele: $decision->modele,
            maxTokens: self::MAX_TOKENS_CAMPAGNE,
        );

        $this->garde->enregistrer($decision->trace, $resultat);

        return DB::transaction(function () use ($campagne, $restants, $resultat, $resumeCampagne) {
            $resume = $this->ecrireResume(
                campagne: $campagne,
                niveau: MemoryLevel::Campagne,
                contenu: $resultat->narration,
                existant: $resumeCampagne,
            );

            if ($restants->isNotEmpty()) {
                Message::query()
                    ->whereIn('id', $restants->pluck('id'))
                    ->update(['compacted' => true]);
            }

            return $resume;
        });
    }

    /*
    |---------------------------------------------------------------------
    | Internes
    |---------------------------------------------------------------------
    */

    /**
     * Messages candidats : visibles de l'IA, pas encore absorbes, et deja
     * joues. Un tour en cours ne se compacte pas.
     *
     * La scene d'ouverture en fait partie bien qu'elle n'ait aucun tour :
     * elle est ce qui a ouvert l'histoire, et l'exclure la laissait grossir
     * le prefixe pour toujours sans jamais entrer dans un resume.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Message>
     */
    private function messagesACompacter(Campaign $campagne)
    {
        return $campagne->messages()
            ->envoyableAIa()
            ->nonCompacte()
            ->dejaJoue()
            ->with(['user:id,name', 'character:id,name'])
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, Message>  $messages
     */
    private function matiere($messages, ?string $resumePrecedent = null): string
    {
        $lignes = $messages->map(function (Message $m) {
            $qui = $m->character?->name ?? $m->user?->name ?? 'MJ';

            return "{$qui} : {$m->content}";
        })->implode("\n");

        return $resumePrecedent !== null
            ? "Resume existant :\n{$resumePrecedent}\n\nNouveaux echanges :\n{$lignes}"
            : $lignes;
    }

    private function resumeCourant(
        Campaign $campagne,
        MemoryLevel $niveau,
        ?Scene $scene = null,
    ): ?MemorySummary {
        return $campagne->memorySummaries()
            ->where('level', $niveau)
            ->when($scene !== null, fn ($q) => $q->where('scene_id', $scene->id))
            ->latest('id')
            ->first();
    }

    private function ecrireResume(
        Campaign $campagne,
        MemoryLevel $niveau,
        string $contenu,
        ?Scene $scene = null,
        ?int $premier = null,
        ?int $dernier = null,
        ?MemorySummary $existant = null,
    ): MemorySummary {
        // Un resume corrige a la main dans Filament ne doit pas etre ecrase
        // par le prochain compactage automatique.
        if ($existant?->locked === true) {
            return $existant;
        }

        $donnees = [
            'campaign_id' => $campagne->id,
            'scene_id' => $scene?->id,
            'level' => $niveau,
            'content' => trim($contenu),
            'from_message_id' => $premier,
            'to_message_id' => $dernier,
            'token_count' => $this->estimateur->estimer($contenu),
        ];

        if ($existant !== null) {
            $existant->update($donnees);

            return $existant;
        }

        return MemorySummary::create($donnees);
    }

    private function consigneScene(): string
    {
        return <<<'TXT'
        Tu resumes une partie de jeu de role en cours, pour que le maitre du
        jeu puisse reprendre sans relire tous les echanges.

        Ecris en francais, a l'imparfait, en un a trois paragraphes.

        Garde : ce que les personnages ont fait et decide, ce qu'ils ont
        appris, les blessures et pertes subies, les promesses faites, et la
        situation exacte ou la scene en est.

        Omets : les details sensoriels, les dialogues mot a mot, et tout ce
        qui est deja consigne au journal (PNJ, lieux, objets, quetes). Le
        journal se consulte par outil : le repeter ici serait paye a chaque
        tour.

        Rends le resume seul, sans introduction ni commentaire.
        TXT;
    }

    private function consigneCampagne(): string
    {
        return <<<'TXT'
        Tu tiens « l'histoire jusqu'ici » d'une campagne de jeu de role.

        A partir du resume existant, de la scene qui s'acheve et des derniers
        echanges, produis UN SEUL recit continu, en francais, a l'imparfait.

        Il sera lu au debut de chaque tour : il doit rester court. Vise
        quinze lignes au plus, et ne garde que ce qui pese encore sur la
        suite, ce qui est resolu et sans consequence peut disparaitre.

        N'enumere pas les PNJ, les lieux ni les objets : ils sont au journal
        et se consultent par outil.

        Rends le recit seul, sans introduction ni commentaire.
        TXT;
    }
}
