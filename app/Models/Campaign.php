<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiUsage;
use App\Enums\CampaignStatus;
use App\Enums\CharacterKind;
use App\Enums\MemoryLevel;
use App\Enums\SceneStatus;
use App\Enums\TurnStatus;
use App\Services\Economie\Bourse;
use Database\Factories\CampaignFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property int $ruleset_id
 * @property int $owner_id
 * @property CampaignStatus $status
 * @property ?string $world_prompt
 * @property array<array-key, mixed> $settings
 * @property ?array<array-key, mixed> $combat
 * @property ?array<array-key, mixed> $temps
 * @property ?array<array-key, mixed> $threats
 * @property ?string $ambiance
 * @property ?Carbon $last_played_at
 * @property ?Carbon $pending_deletion_at
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property ?Carbon $session_started_at
 * @property ?Carbon $opening_requested_at
 * @property ?string $opening_error
 * @property ?Carbon $conclusion_requested_at
 * @property ?string $conclusion_error
 * @property ?Carbon $opening_claimed_at
 * @property ?Carbon $conclusion_claimed_at
 */
#[Fillable([
    'title', 'slug', 'ruleset_id', 'owner_id', 'status', 'world_prompt',
    'settings', 'last_played_at', 'session_started_at', 'combat', 'temps',
    'threats', 'pending_deletion_at', 'ambiance',
])]
class Campaign extends Model
{
    /** @use HasFactory<CampaignFactory> */
    use HasFactory;

    /**
     * Le sejour a la corbeille avant l'effacement reel.
     *
     * Sept jours, comme l'audio du MJ : assez pour se raviser et pour que
     * chaque joueur, prevenu par courriel, exporte ses donnees.
     */
    public const JOURS_DE_CORBEILLE = 7;

    /**
     * Reglages par defaut d'une partie.
     *
     * Les TARIFS n'apparaissent pas ici : ils vivent dans `ai_prices`. On ne
     * stocke que des choix de jeu et des garde-fous.
     *
     * @var array<string, mixed>
     */
    public const REGLAGES_PAR_DEFAUT = [
        // Vides : les modeles viennent du registre `ai_models`, qui se
        // pilote depuis Filament. Une partie ne fige un identifiant que si
        // son hote a explicitement choisi autre chose que le defaut.
        'modele_narration' => null,
        'modele_resume' => null,
        // Le vrai levier de cout, et de plaisir : c'est lui qui decide de
        // ce que le MJ ecrit, donc de 60 a 80 % du prix d'un tour. « long »
        // par defaut : la difference avec « court » est d'environ cinq
        // dollars par mois a raison de dix seances, ce qui ne justifie pas
        // de brider le recit.
        'longueur_narration' => 'long',   // sobre | court | moyen | long
        // QUI PAIE les tours de cette table (9 decembre 2026).
        //
        // `tour_de_role` par defaut : le cout passe d'un joueur a l'autre,
        // en sautant ceux qui n'ont plus de tours. Une table est une
        // affaire commune, et faire porter une campagne entiere a l'hote
        // le ferait renoncer a inviter. `hote` fait l'inverse : il assume
        // tout, ce qui a son sens quand il invite des gens qui n'ont pas
        // de bourse.
        'paiement' => 'tour_de_role',   // tour_de_role | hote
        // PLAFOND, pas quota : on ne paie que ce que le MJ ecrit vraiment.
        //
        // UNE NARRATION NE SE TRONQUE JAMAIS, decision actee : si le MJ
        // ecrit cinq paragraphes, la table les lit tous. Une reponse
        // coupee n'applique AUCUNE cloture, et le tour est alors paye pour
        // rien, ce qui est le pire des deux mondes.
        //
        // 16 000 et non 8 000. La plus longue reponse mesuree en vraie
        // partie faisait 8 726 tokens pour UN TOUR ENTIER, allers-retours
        // d'outils additionnes, donc nettement moins par appel. Le double
        // de ce maximum laisse la marge qu'il faut sans etre un chiffre en
        // l'air.
        //
        // Ce n'est pas gratuit, et il faut le savoir : `CostGuard` estime
        // le cout AVANT l'appel a partir de ce plafond. Le relever releve
        // l'estimation, donc rapproche le refus de budget. C'est le prix a
        // payer pour ne jamais couper une narration.
        'max_tokens' => 16000,
        'minuteur_secondes' => 180,
        // `auto` laisse ContextBuilder decider : cache court quand les
        // tours s'enchainent, long quand les joueurs trainent. Mettre
        // `5m` ou `1h` fige le choix et desactive la bascule.
        'cache_ttl' => 'auto',
        'seuil_compactage_tokens' => 6000,
        'budget_seance_usd' => 5.0,
        // Pas de plafond MENSUEL ici : la depense du mois se mesure sur
        // TOUTES les parties confondues. Un plafond par partie compare a une
        // depense globale ne voudrait rien dire, deux parties a 10 $ ne font
        // pas 20 $ de marge. Le plafond mensuel est global, dans le .env
        // (`AI_BUDGET_MENSUEL_USD`), et s'affiche sur le tableau de bord.
        // Finir la seance sur un modele moins cher plutot que de
        // s'arreter net quand le budget approche. Eteint par defaut :
        // changer de modele change aussi le ton du recit.
        'bascule_modele_moins_cher' => false,
        'images_enabled' => false,
        'images_quota_seance' => 5,
        // Le plafond de TOUTE la partie, en plus de celui de la seance.
        // Le second empeche une soiree de deraper ; celui-ci empeche une
        // campagne de couter cher a petit feu, cinq images a la fois.
        'images_quota_partie' => 40,
        // Le theme des illustrations, en mots libres. Vide, c'est le style
        // de depart qui s'applique. Il est PARLE au fournisseur d'images,
        // pas au MJ : changer de theme ne coute pas un token de narration.
        'style_visuel' => null,
        // La voix payante est PROPOSEE par defaut quand le global et la cle
        // le permettent : l'hote la coupe s'il ne veut pas que sa table
        // l'utilise. Les illustrations, elles, sont un choix d'activation.
        'voix_openai_enabled' => true,
        // Le MJ a-t-il le droit de souffler ? ETEINT par defaut : chercher
        // quoi faire EST le jeu, et un MJ qui termine ses tours par « vous
        // pourriez utiliser la corde » joue a la place de la table par un
        // autre chemin que de lui prendre ses actions. Allume, il glisse
        // une piste DANS la fiction, jamais un menu d'options.
        //
        // Ce reglage entre dans le bloc systeme, donc dans le prefixe mis
        // en cache : le basculer en pleine seance fait sauter le cache une
        // fois, au tour suivant. C'est le meme prix qu'une montee de
        // version de regles, et il se paie une seule fois.
        'indices_mj' => false,
        // Le timbre impose a toute la table, ou null pour laisser chacun
        // choisir le sien.
        //
        // C'est le SEUL vrai levier d'economie sur la voix. Le son est
        // garde sous l'empreinte du texte ET du timbre : deux joueurs sur
        // la meme voix ne paient qu'une synthese, deux joueurs sur deux
        // voix en paient deux pour le meme texte. A cinq joueurs libres de
        // choisir, une narration peut se payer cinq fois.
        //
        // Libre par defaut : le timbre est une preference d'ecoute, et
        // l'imposer est un geste d'hote, pas un reglage d'usine.
        'voix_imposee' => null,
    ];

    protected function casts(): array
    {
        return [
            'status' => CampaignStatus::class,
            'settings' => 'array',
            'combat' => 'array',
            'temps' => 'array',
            'threats' => 'array',
            'last_played_at' => 'datetime',
            'pending_deletion_at' => 'datetime',
            'session_started_at' => 'datetime',
            'opening_requested_at' => 'datetime',
            'opening_claimed_at' => 'datetime',
            'conclusion_claimed_at' => 'datetime',
            'conclusion_requested_at' => 'datetime',
        ];
    }

    /**
     * Lecture d'un reglage, avec repli sur la valeur par defaut.
     */
    public function reglage(string $cle, mixed $defaut = null): mixed
    {
        return data_get($this->settings, $cle)
            ?? self::REGLAGES_PAR_DEFAUT[$cle]
            ?? $defaut;
    }

    /** @return BelongsTo<Ruleset, $this> */
    public function ruleset(): BelongsTo
    {
        return $this->belongsTo(Ruleset::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot(['role', 'active', 'last_seen_at', 'notifications'])
            ->withTimestamps();
    }

    /**
     * Joueurs dont on attend l'action pour resoudre un tour.
     *
     * @return BelongsToMany<User, $this>
     */
    public function activeMembers(): BelongsToMany
    {
        return $this->members()->wherePivot('active', true);
    }

    /** @return HasMany<Character, $this> */
    public function characters(): HasMany
    {
        return $this->hasMany(Character::class);
    }

    /** @return HasMany<Character, $this> */
    public function playerCharacters(): HasMany
    {
        return $this->characters()->where('kind', CharacterKind::Pj);
    }

    /** @return HasMany<Scene, $this> */
    public function scenes(): HasMany
    {
        return $this->hasMany(Scene::class);
    }

    /** @return HasMany<Turn, $this> */
    public function turns(): HasMany
    {
        return $this->hasMany(Turn::class);
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** @return HasMany<JournalEntry, $this> */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    /**
     * Les carnets personnels des joueurs.
     *
     * Jamais charges pour construire un prompt : chaque joueur ne lit que
     * le sien, et le MJ n'en lit aucun.
     *
     * @return HasMany<PlayerNote, $this>
     */
    public function playerNotes(): HasMany
    {
        return $this->hasMany(PlayerNote::class);
    }

    /** @return HasMany<MemorySummary, $this> */
    public function memorySummaries(): HasMany
    {
        return $this->hasMany(MemorySummary::class);
    }

    /** @return HasMany<DiceRoll, $this> */
    public function diceRolls(): HasMany
    {
        return $this->hasMany(DiceRoll::class);
    }

    /**
     * Compagnons, troupes et montures (regles, section 21).
     *
     * @return HasMany<Companion, $this>
     */
    public function companions(): HasMany
    {
        return $this->hasMany(Companion::class);
    }

    /** @return HasMany<AiCall, $this> */
    public function aiCalls(): HasMany
    {
        return $this->hasMany(AiCall::class);
    }

    /** @return HasMany<Image, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(Image::class);
    }

    /** @return HasMany<Invitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    public function enCorbeille(): bool
    {
        return $this->pending_deletion_at !== null;
    }

    /**
     * L'hote est-il seul a sa table ?
     *
     * C'est lui qui decide du sort de la corbeille : les sept jours
     * existent pour que LES AUTRES soient prevenus et exportent. Seul, il
     * n'attend qu'une heure, le temps de se raviser d'un clic malheureux.
     */
    public function hoteSeulALaTable(): bool
    {
        return ! $this->members()->whereKeyNot($this->owner_id)->exists();
    }

    /**
     * La date a laquelle la purge effacera la partie pour de bon.
     */
    public function suppressionPrevueLe(): ?Carbon
    {
        if ($this->pending_deletion_at === null) {
            return null;
        }

        return $this->hoteSeulALaTable()
            ? $this->pending_deletion_at->copy()->addHour()
            : $this->pending_deletion_at->copy()->addDays(self::JOURS_DE_CORBEILLE);
    }

    public function sceneCourante(): ?Scene
    {
        return $this->scenes()
            ->where('status', SceneStatus::EnCours)
            ->orderByDesc('number')
            ->first();
    }

    /**
     * Le tour sur lequel la table est posee.
     *
     * Un tour ECHOUE en fait partie. L'exclure le faisait disparaitre de la
     * salle : plus de bandeau, plus de composeur, et l'hote n'avait aucun
     * moyen de relancer la resolution alors que c'est exactement ce qu'on
     * lui demandait de faire.
     */
    public function tourCourant(): ?Turn
    {
        return $this->turns()
            ->whereIn('status', [
                TurnStatus::Ouvert,
                TurnStatus::EnResolution,
                TurnStatus::Echoue,
            ])
            ->orderByDesc('number')
            ->first();
    }

    public function resumeCampagne(): ?MemorySummary
    {
        return $this->memorySummaries()
            ->where('level', MemoryLevel::Campagne)
            ->latest('id')
            ->first();
    }

    /**
     * Modele retenu pour un usage donne.
     *
     * L'hote peut en imposer un dans les reglages de la partie ; sinon on
     * prend le defaut du registre. Un modele choisi puis desactive dans
     * Filament ne bloque pas la partie : on retombe sur le defaut.
     */
    public function modelePour(AiUsage $usage): ?AiModel
    {
        // Une table facturee joue sur le modele des abonnes, quel que soit
        // le reglage de la partie : seul Haiku est propose aux abonnes
        // (decision du 9 decembre 2026), et un reglage qui laisserait
        // choisir Opus ferait payer 25 jetons un tour vendu 1.
        if ($usage === AiUsage::Narration && $this->facturee()) {
            $impose = AiModel::parIdentifiant(
                (string) config('jdr.economie.modele_abonnes', ''),
            );

            if ($impose?->actif === true && $impose->sertA($usage)) {
                return $impose;
            }
        }

        $cle = match ($usage) {
            AiUsage::Narration => 'modele_narration',
            AiUsage::Resume => 'modele_resume',
            AiUsage::Image => 'modele_image',
        };

        $choisi = data_get($this->settings, $cle);

        if (is_string($choisi) && $choisi !== '') {
            $modele = AiModel::parIdentifiant($choisi);

            if ($modele?->actif === true && $modele->sertA($usage)) {
                return $modele;
            }
        }

        return AiModel::defautPour($usage);
    }

    /**
     * La table est-elle facturee en jetons ?
     *
     * Deux conditions, et les deux se lisent d'un cote : l'economie est
     * allumee (interrupteur d'administration), et l'hote PROPRIETAIRE
     * n'est pas administrateur. Le payeur est `owner_id`, jamais le role
     * pivot : deux personnes peuvent etre « hote », une seule paie.
     */
    public function facturee(): bool
    {
        return Bourse::active()
            && ($this->owner?->is_admin ?? false) === false;
    }

    public function modeleNarration(): ?AiModel
    {
        return $this->modelePour(AiUsage::Narration);
    }

    public function modeleResume(): ?AiModel
    {
        return $this->modelePour(AiUsage::Resume);
    }

    /**
     * Le combat en cours, s'il y en a un.
     *
     * Hors combat, la colonne est vide et RIEN n'est injecte dans le
     * prompt : la table se bat quelques tours par seance, elle ne doit pas
     * payer un ordre d'initiative pendant les trois heures de voyage.
     *
     * @return array<string, mixed>|null
     */
    public function combatEnCours(): ?array
    {
        $combat = $this->combat;

        return is_array($combat) && $combat !== [] ? $combat : null;
    }

    /**
     * Les jauges secretes des menaces (regles, sections 16 et 22).
     *
     * « Les ennemis et allies importants poursuivent leurs propres plans. »
     * Cet etat est tenu POUR LE MJ : il ne part jamais au navigateur, sans
     * quoi la menace cesserait d'etre une menace.
     *
     * @return array<int, array<string, mixed>>
     */
    public function menaces(): array
    {
        $menaces = $this->threats;

        return is_array($menaces) ? array_values($menaces) : [];
    }

    /**
     * La date de jeu, telle que le serveur la tient.
     *
     * @return array<string, mixed>|null
     */
    public function tempsDeJeu(): ?array
    {
        $temps = $this->temps;

        return is_array($temps) && $temps !== [] ? $temps : null;
    }

    /**
     * Le module images demande DEUX interrupteurs actifs : le global et celui
     * de la partie. Eteint, il n'ajoute pas un token au prompt.
     */
    public function imagesActivees(): bool
    {
        // Les illustrations sont reservees aux tables d'un hote
        // administrateur (decision du 9 decembre 2026), comme la voix
        // payante : une image se facture au token et mangerait la marge
        // d'un abonnement. Le jour ou elles s'ouvrent aux abonnes, elles
        // auront leur prix en jetons.
        if (($this->owner?->is_admin ?? false) === false) {
            return false;
        }

        // DEUX interrupteurs : le global, en base et pilote depuis Filament,
        // et celui de la partie, aux mains de l'hote. Il suffit qu'un seul
        // manque pour que rien ne parte, pas meme un token dans le prompt.
        return AppSetting::actif('images_enabled', (bool) config('jdr.images.enabled'))
            && (bool) $this->reglage('images_enabled', false);
    }

    /**
     * La voix payante est-elle proposee a CETTE table ?
     *
     * C'est le reglage de l'hote. L'interrupteur global, lui, est tenu par
     * l'administration et s'applique en amont, dans la liaison du
     * fournisseur : coupe la-bas, ce reglage-ci n'a plus rien a autoriser.
     */
    public function voixOpenAiActivee(): bool
    {
        return (bool) $this->reglage('voix_openai_enabled', true);
    }
}
