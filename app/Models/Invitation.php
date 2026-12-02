<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CampaignRole;
use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * L'inscription est fermee : on n'entre que par un lien.
 *
 * @property int $id
 * @property string $token
 * @property ?string $email
 * @property ?int $campaign_id
 * @property ?int $invited_by_id
 * @property CampaignRole $role
 * @property int $max_uses
 * @property int $uses
 * @property ?Carbon $expires_at
 * @property ?Carbon $revoked_at
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'token', 'email', 'campaign_id', 'invited_by_id', 'role', 'max_uses',
    'uses', 'expires_at', 'revoked_at',
])]
class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    /**
     * Le jeton en clair, disponible UNIQUEMENT sur l'instance qui vient de
     * creer l'invitation : c'est elle qui fabrique le lien a envoyer. La
     * base, elle, ne garde que l'empreinte.
     */
    public ?string $jetonEnClair = null;

    protected function casts(): array
    {
        return [
            'role' => CampaignRole::class,
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Le jeton n'est stocke que HACHE : une fuite de la base ou d'une
        // sauvegarde ne livre aucun lien d'entree vivant, alors qu'une
        // invitation plateforme vaut inscription. Le clair n'existe qu'au
        // moment de la creation, pour fabriquer le lien.
        static::creating(function (self $invitation): void {
            $clair = $invitation->token ?? Str::random(48);

            $invitation->jetonEnClair = $clair;
            $invitation->token = self::empreinte($clair);
        });

        // L'instance creatrice continue d'exposer le clair dans `token` :
        // c'est ce que le controleur met dans le lien, et ce que les tests
        // manipulent. Toute instance rechargee depuis la base ne verra que
        // l'empreinte.
        static::created(function (self $invitation): void {
            $invitation->setAttribute('token', $invitation->jetonEnClair);
            $invitation->syncOriginalAttribute('token');
        });
    }

    public static function empreinte(string $jeton): string
    {
        return hash('sha256', $jeton);
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<User, $this> */
    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_id');
    }

    public function estValide(): bool
    {
        return $this->revoked_at === null
            && ($this->expires_at === null || $this->expires_at->isFuture())
            && $this->uses < $this->max_uses;
    }
}
