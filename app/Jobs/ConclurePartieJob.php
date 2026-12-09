<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AiPurpose;
use App\Enums\AuthorType;
use App\Enums\CampaignStatus;
use App\Enums\CharacterKind;
use App\Enums\CharacterStatus;
use App\Enums\ChronicleFate;
use App\Enums\MessageChannel;
use App\Enums\SceneStatus;
use App\Enums\SheetStatus;
use App\Enums\TurnStatus;
use App\Events\MessagePosted;
use App\Events\PartieTerminee;
use App\Mail\HistoireClose;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\ChronicleEntry;
use App\Models\Message;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\Fake\FakeNarrationProvider;
use App\Services\Ai\NarrationInterrompue;
use App\Services\Ai\NarrationResult;
use App\Services\Gm\ConclusionPromptBuilder;
use App\Services\Gm\CostGuard;
use App\Services\Gm\TamponDeNarration;
use App\Services\Jeu\PreferencesDeNotification;
use App\Systemes\Registre;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Le dernier appel d'une partie : l'epilogue.
 *
 * Il est declenche de deux facons, et c'est le meme chemin : l'hote clot la
 * partie, ou le dernier evenement de jeu l'a close tout seul, par exemple la
 * mort d'un personnage dans une partie a deux.
 *
 * Il ecrit aussi les entrees de Chronique, en BROUILLON : ce qu'un
 * personnage laisse au monde n'y entre qu'avec l'accord de son joueur
 * (regles, section 12).
 */
class ConclurePartieJob implements ShouldQueue
{
    use Queueable;

    /**
     * Pas de seconde tentative : une conclusion a moitie appliquee laisserait
     * une partie close sans epilogue, et un appel paye pour rien.
     */
    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(
        public int $campaignId,
        public string $motif,
    ) {}

    public function handle(
        ConclusionPromptBuilder $prompts,
        CostGuard $garde,
        NarrationProvider $narrateur,
    ): void {
        $campagne = Campaign::with('ruleset')->find($this->campaignId);

        if ($campagne === null || $campagne->status === CampaignStatus::Terminee) {
            // Deja conclue : un second epilogue serait un second appel pour
            // une fin qui existe.
            return;
        }

        // Reclamation ATOMIQUE : la verification ci-dessus ne protege pas de
        // deux workers concurrents (deux clics, ou l'hote qui clot pendant
        // qu'une mort collective conclut d'elle-meme), qui paieraient deux
        // epilogues. La reclamation se perime, pour qu'un worker mort ne
        // laisse pas la partie inconcluable.
        $pris = Campaign::query()
            ->whereKey($campagne->id)
            ->where('status', '!=', CampaignStatus::Terminee)
            ->where(fn ($q) => $q
                ->whereNull('conclusion_claimed_at')
                ->orWhere('conclusion_claimed_at', '<', now()->subSeconds($this->timeout + 120)))
            ->update(['conclusion_claimed_at' => now(), 'updated_at' => now()]);

        if ($pris === 0) {
            return;
        }

        $decision = null;

        try {
            $contexte = $prompts->construire($campagne, $this->motif);
            $decision = $garde->verifier($campagne, $contexte, AiPurpose::Conclusion);

            if (! $decision->autorise) {
                // Le budget refuse l'epilogue. La partie se clot quand meme :
                // l'hote a demande qu'elle s'arrete, et la laisser ouverte
                // sur un tour que personne ne jouera serait pire qu'une fin
                // sans texte.
                $this->clore($campagne, null, (string) $decision->raison);

                return;
            }

            // Le modele decide par le garde est celui qui repond, bascule
            // vers un modele moins cher comprise.
            $contexte = $contexte->avecModele($decision->modele);

            $tampon = new TamponDeNarration($campagne->id, 0);

            $resultat = $narrateur->narrer(
                contexte: $contexte,
                surMorceau: fn (string $morceau) => $tampon->ajouter($morceau),
            );

            $tampon->terminer();

            $garde->enregistrer($decision->trace, $resultat);

            $this->clore($campagne, $resultat, $this->avertissementSiMuet($resultat));
        } catch (Throwable $e) {
            if ($decision !== null) {
                $garde->enregistrerErreur(
                    $decision->trace,
                    $e->getMessage(),
                    $e instanceof NarrationInterrompue ? $e : null,
                );
            }

            $this->clore($campagne, null, 'L\'épilogue n\'a pas pu être écrit.');

            Log::error('Conclusion de partie en echec', [
                'partie' => $campagne->id,
                'erreur' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Pourquoi la partie se ferme sans un mot, quand c'est le cas.
     *
     * Le meme piege que pour l'ouverture de scene et la creation de fiche :
     * une cle presente dans le `.env` mais un worker demarre avant, et c'est
     * le faux fournisseur qui repond. Sans ce message, la partie se
     * terminerait en silence et personne ne saurait pourquoi.
     */
    private function avertissementSiMuet(NarrationResult $resultat): ?string
    {
        $epilogue = trim((string) ($resultat->cloture['narration'] ?? $resultat->narration));

        if ($epilogue !== '') {
            return null;
        }

        return $resultat->modele === FakeNarrationProvider::NOM
            ? 'Aucune clé d\'API active dans le worker : c\'est le faux '
                .'fournisseur qui a répondu, et il n\'écrit pas d\'épilogue. '
                .'Lancez `make cle`.'
            : 'Le MJ n\'a pas écrit d\'épilogue.';
    }

    /**
     * Ferme la partie, avec ou sans epilogue.
     *
     * Le statut `terminee` est pose dans tous les cas : c'est lui qui coupe
     * le composeur et empeche l'ouverture d'un tour de plus.
     */
    private function clore(Campaign $campagne, ?NarrationResult $resultat, ?string $avertissement = null): void
    {
        $epilogue = trim((string) (
            $resultat?->cloture['narration'] ?? $resultat?->narration ?? ''
        ));

        DB::transaction(function () use ($campagne, $resultat, $epilogue, $avertissement): void {
            // Un tour encore ouvert n'attend plus personne. Un tour EN
            // RESOLUTION non plus : son worker, s'il vit encore, terminera
            // sur le meme statut, et `liberer()` refuse de toute facon de
            // rebasculer un tour resolu. Sans lui, la conclusion laissait un
            // tour verrouille derriere elle.
            $campagne->turns()
                ->whereIn('status', [TurnStatus::Ouvert, TurnStatus::Echoue, TurnStatus::EnResolution])
                ->update([
                    'status' => TurnStatus::Resolu,
                    'resolved_at' => now(),
                    'lock_token' => null,
                    'locked_at' => null,
                ]);

            $campagne->scenes()
                ->where('status', SceneStatus::EnCours)
                ->update(['status' => SceneStatus::Terminee]);

            $campagne->forceFill([
                'status' => CampaignStatus::Terminee,
                'last_played_at' => now(),
                // L'attente est finie, quel que soit le chemin : la salle
                // peut cesser d'afficher « le MJ rédige l'épilogue ».
                'conclusion_requested_at' => null,
                'conclusion_error' => $avertissement,
            ])->save();

            if ($epilogue !== '') {
                MessagePosted::dispatch(Message::create([
                    'campaign_id' => $campagne->id,
                    'turn_id' => null,
                    'author_type' => AuthorType::Mj,
                    'channel' => MessageChannel::Public,
                    'content' => $epilogue,
                ]));
            }

            $this->inscrireALaChronique($campagne, $resultat?->cloture['chronique'] ?? []);
        });

        if ($avertissement !== null) {
            MessagePosted::dispatch(Message::create([
                'campaign_id' => $campagne->id,
                'turn_id' => null,
                'author_type' => AuthorType::Systeme,
                'channel' => MessageChannel::HorsJeu,
                'content' => "La partie est close. {$avertissement}",
            ]));
        }

        PartieTerminee::dispatch($campagne->fresh());

        $this->annoncerLaFin($campagne->fresh());
    }

    /**
     * Prevenir la table que l'histoire est close.
     *
     * L'epilogue arrive apres un dernier appel, parfois une minute apres
     * que l'hote a ferme la table : les autres ne le lisent jamais si
     * rien ne les rappelle. Et deux choses ne valent que maintenant : le
     * livre a relier, et l'entree de Chronique qui attend leur accord.
     */
    private function annoncerLaFin(Campaign $campagne): void
    {
        $preferences = app(PreferencesDeNotification::class);

        foreach ($campagne->members as $joueur) {
            if (! $preferences->veut($joueur, 'fin', $campagne)) {
                continue;
            }

            // La meme regle que la salle : l'entree suit le PERSONNAGE,
            // pas le compte, et elle n'attend que si elle est en brouillon.
            $aConfirmer = ChronicleEntry::query()
                ->where('campaign_id', $campagne->id)
                ->where('published', false)
                ->whereHas('character', fn ($q) => $q->where('user_id', $joueur->id))
                ->exists();

            Mail::to($joueur)->queue(new HistoireClose(
                titre: $campagne->title,
                prenom: $joueur->name,
                lienPartie: route('parties.show', $campagne->slug),
                lienLivre: route('parties.livre', $campagne->slug),
                chroniqueAConfirmer: $aConfirmer,
            ));
        }
    }

    /**
     * Prepare une entree par personnage joueur, en BROUILLON.
     *
     * Rien n'entre dans la Chronique sans l'accord du joueur : c'est son
     * personnage, et ce qui s'y inscrit sera relu par des tables qu'il ne
     * connait pas. Un brouillon non confirme reste invisible pour tout le
     * monde.
     *
     * @param  mixed  $entrees  Ce que le MJ a rendu dans `chronique`
     */
    private function inscrireALaChronique(Campaign $campagne, mixed $entrees): void
    {
        $parNom = [];

        foreach (is_array($entrees) ? $entrees : [] as $entree) {
            if (! is_array($entree)) {
                continue;
            }

            $nom = mb_strtolower(trim((string) ($entree['personnage'] ?? '')));

            if ($nom !== '') {
                $parNom[$nom] = $entree;
            }
        }

        $personnages = $campagne->characters()
            ->where('kind', CharacterKind::Pj)
            ->where('sheet_status', SheetStatus::Prete)
            ->get();

        foreach ($personnages as $pj) {
            $ecrit = $parNom[mb_strtolower($pj->name)] ?? null;
            $existante = ChronicleEntry::where('character_id', $pj->id)->first();

            // Un mort ou un perdu a eu son entree au moment de sa fin. Si
            // elle n'existe plus, c'est que son joueur l'a REFUSEE, et
            // refuser efface : la recreer ici reposerait une question deja
            // tranchee.
            if ($existante === null
                && in_array($pj->status, [CharacterStatus::Mort, CharacterStatus::Perdu], true)) {
                continue;
            }

            // Une entree CONFIRMEE ne se reecrit pas et ne se depublie pas :
            // la decision du joueur l'emporte sur l'epilogue.
            if ($existante?->published === true) {
                continue;
            }

            ChronicleEntry::updateOrCreate(
                ['character_id' => $pj->id],
                [
                    'campaign_id' => $campagne->id,
                    // Fige a l'ECRITURE : la Chronique est cloisonnee par
                    // jeu, et relire le systeme par la partie au moment de
                    // la lecture ferait changer le passe d'une campagne
                    // terminee si sa version de regles bougeait apres coup.
                    'systeme' => app(Registre::class)->pourLaPartie($campagne)->cle(),
                    'name' => $pj->name,
                    // Peuple, epoque et rang portent des noms differents
                    // d'un jeu a l'autre : les lire en dur laissait ces
                    // colonnes VIDES pour tout jeu qui n'est pas celui de
                    // Tolkien, et la Chronique est justement ce qui doit
                    // faire reconnaitre un personnage d'une partie a
                    // l'autre.
                    ...app(Registre::class)->pourLaPartie($campagne)
                        ->identiteDeChronique((array) $pj->sheet),
                    'acts' => trim((string) ($ecrit['faits'] ?? '')) ?: $this->faitsParDefaut($pj, $campagne),
                    'world_changes' => trim((string) ($ecrit['changements_du_monde'] ?? '')) ?: null,
                    'fate' => $this->sort($pj, $ecrit),
                    // Brouillon tant que le joueur n'a rien confirme.
                    'published' => false,
                ],
            );
        }
    }

    /**
     * @param  array<string, mixed>|null  $ecrit
     */
    private function sort(Character $pj, ?array $ecrit): ChronicleFate
    {
        // Le statut de la fiche l'emporte sur ce que le MJ a ecrit : un
        // personnage mort ne revient pas parce que l'epilogue l'a oublie.
        // Les deux vocabulaires ne se recouvrent pas tout a fait, d'ou la
        // traduction plutot qu'un `tryFrom` qui rendrait null sur l'exil.
        $surLaFiche = match ($pj->status) {
            CharacterStatus::Mort => ChronicleFate::Mort,
            CharacterStatus::Disparu => ChronicleFate::Disparu,
            CharacterStatus::Exile => ChronicleFate::Exil,
            CharacterStatus::Perdu => ChronicleFate::Perdu,
            CharacterStatus::Vivant => ChronicleFate::Vivant,
        };

        // La mort et la perte dans l'Ombre sont les deux sorts sans retour :
        // l'epilogue ne peut pas les adoucir.
        if ($surLaFiche === ChronicleFate::Mort || $surLaFiche === ChronicleFate::Perdu) {
            return $surLaFiche;
        }

        return ChronicleFate::tryFrom((string) ($ecrit['sort'] ?? '')) ?? $surLaFiche;
    }

    private function faitsParDefaut(Character $pj, Campaign $campagne): string
    {
        return sprintf(
            '%s, %s. Niveau %d, %d XP. Parcours acheve dans « %s ».',
            $pj->name,
            (string) data_get($pj->sheet, 'role', 'aventurier'),
            (int) data_get($pj->sheet, 'niveau', 1),
            (int) data_get($pj->sheet, 'xp', 0),
            $campagne->title,
        );
    }
}
