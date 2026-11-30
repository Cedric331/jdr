<?php

declare(strict_types=1);

namespace App\Filament\Resources\Invitations\Tables;

use App\Models\Invitation;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Les liens d'invitation, et le moyen de les couper.
 *
 * L'inscription est fermee : ces liens sont la SEULE porte d'entree de
 * l'application. En revoquer un doit donc etre immediat et visible.
 */
class InvitationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('campaign.title')
                    ->label('Partie')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('invitedBy.name')
                    ->label('Invité par')
                    ->placeholder('—'),
                TextColumn::make('email')
                    ->label('Adresse')
                    ->placeholder('Lien ouvert')
                    ->searchable(),
                TextColumn::make('role')
                    ->label('Rôle')
                    ->badge(),
                TextColumn::make('utilisation')
                    ->label('Utilisations')
                    ->state(fn (Invitation $record) => "{$record->uses} / {$record->max_uses}"),
                TextColumn::make('expires_at')
                    ->label('Expire')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Jamais'),
                TextColumn::make('etat')
                    ->label('État')
                    ->badge()
                    ->state(fn (Invitation $record) => match (true) {
                        $record->revoked_at !== null => 'Révoqué',
                        ! $record->estValide() => 'Épuisé ou expiré',
                        default => 'Valide',
                    })
                    ->color(fn (string $state) => $state === 'Valide' ? 'success' : 'gray'),
                TextColumn::make('token')
                    ->label('Jeton')
                    ->copyable()
                    ->copyMessage('Jeton copié')
                    ->limit(12)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('campaign')
                    ->label('Partie')
                    ->relationship('campaign', 'title'),
                Filter::make('valides')
                    ->label('Valides seulement')
                    ->query(fn (Builder $query) => $query
                        ->whereNull('revoked_at')
                        ->where(fn (Builder $q) => $q
                            ->whereNull('expires_at')
                            ->orWhere('expires_at', '>', now()))
                        ->whereColumn('uses', '<', 'max_uses')),
            ])
            ->recordActions([
                Action::make('revoquer')
                    ->label('Révoquer')
                    ->icon('heroicon-m-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(
                        'Le lien cessera immédiatement de fonctionner. Les joueurs déjà '
                        .'entrés par ce lien restent dans la partie.'
                    )
                    ->visible(fn (Invitation $record) => $record->revoked_at === null)
                    ->action(function (Invitation $record): void {
                        $record->update(['revoked_at' => now()]);

                        Notification::make()->title('Lien révoqué.')->success()->send();
                    }),
            ]);
    }
}
