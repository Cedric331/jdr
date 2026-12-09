<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CampaignRole;
use App\Mail\MotDePasseModifie;
use App\Services\Jeu\HospitaliteService;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Laravel\Cashier\Billable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property ?Carbon $email_verified_at
 * @property ?Carbon $cgu_acceptees_at
 * @property ?Carbon $age_minimum_declare_at
 * @property string $password
 * @property bool $is_admin
 * @property ?array<string, bool> $notifications
 * @property int $jetons_mois
 * @property int $jetons_recharge
 * @property int $jetons_dotation
 * @property ?Carbon $jetons_alerte_envoyee_at
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use Billable, HasFactory, Notifiable;

    /**
     * Un compte qui part ne doit emporter ni la table des autres ni y
     * laisser un personnage fantome. Sur l'evenement du MODELE, et non dans
     * le controleur du compte : la suppression depuis l'administration
     * passe par le meme chemin.
     */
    protected static function booted(): void
    {
        static::deleting(function (self $joueur): void {
            app(HospitaliteService::class)
                ->avantSuppressionDuCompte($joueur);
        });

        // Le seul courriel qui s'adresse a quelqu'un qui n'a peut-etre
        // rien demande, et c'est tout son interet : un compte vole se
        // reconnait a ce message. Sur l'evenement du modele, donc quel
        // que soit le chemin : reglages, lien de reinitialisation,
        // administration.
        static::updated(function (self $joueur): void {
            if (! $joueur->wasChanged('password')) {
                return;
            }

            Mail::to($joueur)->queue(new MotDePasseModifie(
                prenom: $joueur->name,
                lienOubli: route('password.request'),
            ));
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            // Les preuves de l'inscription : conditions acceptees, age
            // minimum declare. Posees a la creation, jamais modifiees.
            'cgu_acceptees_at' => 'datetime',
            'age_minimum_declare_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            // La copie de compte des preferences d'affichage (theme,
            // taille, largeurs, polices). Le navigateur reste la source
            // immediate ; elle le resynchronise d'un appareil a l'autre.
            'reglages_lecture' => 'array',
            // Les familles de courriels que ce compte accepte. Null vaut
            // « toutes » : rejoindre une table ne demande aucun reglage.
            'notifications' => 'array',
            'jetons_alerte_envoyee_at' => 'datetime',
        ];
    }

    /**
     * L'administration est reservee aux comptes marques administrateurs.
     *
     * Les cles d'API n'y sont jamais saisies : elles restent dans le .env du
     * serveur.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_admin;
    }

    /** @return BelongsToMany<Campaign, $this> */
    public function campaigns(): BelongsToMany
    {
        return $this->belongsToMany(Campaign::class)
            ->withPivot(['role', 'active', 'last_seen_at', 'notifications'])
            ->withTimestamps();
    }

    /** @return HasMany<Campaign, $this> */
    public function ownedCampaigns(): HasMany
    {
        return $this->hasMany(Campaign::class, 'owner_id');
    }

    /** @return HasMany<Character, $this> */
    public function characters(): HasMany
    {
        return $this->hasMany(Character::class);
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function estHoteDe(Campaign $campaign): bool
    {
        if ($campaign->owner_id === $this->id) {
            return true;
        }

        $role = $campaign->relationLoaded('members')
            ? $campaign->members->firstWhere('id', $this->id)?->pivot?->role
            : $campaign->members()->where('users.id', $this->id)->first()?->pivot?->role;

        return $role === CampaignRole::Hote->value;
    }

    public function participeA(Campaign $campaign): bool
    {
        return $campaign->owner_id === $this->id
            || $campaign->members()->whereKey($this->id)->exists();
    }
}
