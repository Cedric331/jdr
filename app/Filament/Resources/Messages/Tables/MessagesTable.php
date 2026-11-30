<?php

declare(strict_types=1);

namespace App\Filament\Resources\Messages\Tables;

use App\Enums\AuthorType;
use App\Enums\MessageChannel;
use App\Models\Message;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Les messages se LISENT et se MASQUENT ; ils ne se reecrivent pas.
 *
 * Reecrire un message changerait ce que les joueurs ont dit, et surtout ce
 * que le MJ a deja lu — il a pu batir un tour dessus. Masquer suffit : le
 * message sort du fil et du prompt, sans que l'histoire soit falsifiee.
 */
class MessagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Quand')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('campaign.title')
                    ->label('Partie')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('turn.number')
                    ->label('Tour')
                    ->placeholder('—'),
                TextColumn::make('author_type')
                    ->label('Auteur')
                    ->badge()
                    ->formatStateUsing(fn (AuthorType $state) => $state->libelle()),
                TextColumn::make('user.name')
                    ->label('Joueur')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('channel')
                    ->label('Canal')
                    ->badge()
                    ->formatStateUsing(fn (MessageChannel $state) => $state->libelle())
                    // Le hors-jeu n'est jamais envoye au MJ : il se
                    // distingue d'un coup d'oeil.
                    ->color(fn (MessageChannel $state) => match ($state) {
                        MessageChannel::HorsJeu => 'gray',
                        MessageChannel::PriveMj => 'warning',
                        MessageChannel::Public => 'primary',
                    }),
                TextColumn::make('content')
                    ->label('Contenu')
                    ->limit(100)
                    ->searchable()
                    ->wrap(),
                IconColumn::make('compacted')
                    ->label('Compacté')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('hidden_at')
                    ->label('Masqué')
                    ->boolean()
                    ->getStateUsing(fn (Message $record) => $record->hidden_at !== null),
            ])
            ->filters([
                SelectFilter::make('campaign')
                    ->label('Partie')
                    ->relationship('campaign', 'title'),
                SelectFilter::make('channel')
                    ->label('Canal')
                    ->options(MessageChannel::class),
                Filter::make('masques')
                    ->label('Masqués seulement')
                    ->query(fn (Builder $query) => $query->whereNotNull('hidden_at')),
                Filter::make('envoyes_a_l_ia')
                    ->label('Envoyés au MJ seulement')
                    ->query(fn (Builder $query) => $query->whereIn(
                        'channel',
                        MessageChannel::valeursEnvoyeesAIa(),
                    )),
            ])
            ->recordActions([
                ViewAction::make()->label('Lire'),
                Action::make('basculerVisibilite')
                    ->label(fn (Message $record) => $record->hidden_at === null ? 'Masquer' : 'Réafficher')
                    ->icon(fn (Message $record) => $record->hidden_at === null
                        ? 'heroicon-m-eye-slash'
                        : 'heroicon-m-eye')
                    ->color(fn (Message $record) => $record->hidden_at === null ? 'danger' : 'gray')
                    ->requiresConfirmation()
                    ->modalDescription(
                        'Un message masqué disparaît du fil des joueurs et n\'est plus '
                        .'envoyé au MJ. Son texte reste en base.'
                    )
                    ->action(fn (Message $record) => $record->update([
                        'hidden_at' => $record->hidden_at === null ? now() : null,
                    ])),
            ]);
    }
}
