<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CampaignRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * L'inscription est fermee : on n'entre que par un lien.
 */
#[Fillable([
    'token', 'email', 'campaign_id', 'invited_by_id', 'role', 'max_uses',
    'uses', 'expires_at', 'revoked_at',
])]
class Invitation extends Model
{
    use HasFactory;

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
        static::creating(function (self $invitation): void {
            $invitation->token ??= Str::random(48);
        });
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
