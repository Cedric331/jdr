<?php

declare(strict_types=1);

namespace App\Filament\Resources\Rulesets\Tables;

use App\Models\Ruleset;
use App\Systemes\Registre;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Les versions de regles.
 *
 * Un import n'en modifie jamais une : il en cree une nouvelle. Cette table
 * montre donc une histoire, pas un etat, et ce qui compte a l'oeil est le
 * poids du prompt condense, paye a chaque tour, et le nombre de parties
 * encore accrochees a chaque version.
 */
class RulesetsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('label')
                    ->label('Règles')
                    ->searchable()
                    ->description(fn (Ruleset $record) => $record->slug),
                // Le MOTEUR, et pas seulement la lignee : deux lignees
                // peuvent etre servies par le meme jeu, et c'est lui qui
                // decide de ce qu'une partie epinglee sait faire.
                TextColumn::make('systeme')
                    ->label('Jeu')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => app(Registre::class)->connait($state)
                        ? app(Registre::class)->pour($state)->nom()
                        : $state)
                    ->color(fn (string $state) => app(Registre::class)->connait($state)
                        ? 'success'
                        // Un moteur absent rend la version INJOUABLE : il
                        // faut que ca se voie d'un coup d'oeil.
                        : 'danger')
                    ->sortable(),
                TextColumn::make('version')
                    ->label('Version')
                    ->formatStateUsing(fn ($state) => "v{$state}")
                    ->sortable(),
                TextColumn::make('sections_count')
                    ->label('Entrées')
                    ->counts('sections'),
                TextColumn::make('core_prompt_tokens')
                    ->label('Prompt condensé')
                    ->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', ' ').' tokens')
                    // Il part dans CHAQUE tour : au-dela, le cout de chaque
                    // ecriture en cache grimpe.
                    ->color(fn ($state) => (int) $state > 3500 ? 'warning' : 'gray')
                    ->sortable(),
                TextColumn::make('campaigns_count')
                    ->label('Parties')
                    ->counts('campaigns')
                    ->description('épinglées à cette version'),
                // Trois etats, pas deux : une version RESERVEE n'est
                // proposee qu'aux comptes administrateurs. C'est ce qui
                // garde une lignee jouable par son auteur sans la publier.
                TextColumn::make('etat')
                    ->label('État')
                    ->badge()
                    ->getStateUsing(fn (Ruleset $record) => match (true) {
                        $record->published_at !== null => 'Publiée',
                        $record->estReservee() => 'Réservée',
                        default => 'Brouillon',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'Publiée' => 'success',
                        'Réservée' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('source_path')
                    ->label('Fichier source')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Importée')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('etat')
                    ->label('État')
                    ->placeholder('Toutes')
                    ->options([
                        'publiee' => 'Publiées',
                        'reservee' => 'Réservées',
                        'brouillon' => 'Brouillons',
                    ])
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        'publiee' => $query->whereNotNull('published_at'),
                        'reservee' => $query->whereNull('published_at')->whereNotNull('reserved_at'),
                        'brouillon' => $query->whereNull('published_at')->whereNull('reserved_at'),
                        default => $query,
                    }),
            ])
            ->recordActions([
                // Lecture seule : une version se relit, elle ne se reecrit
                // pas. Pour faire evoluer les regles, il y a l'import, qui
                // cree la version suivante.
                ViewAction::make(),
                Action::make('publier')
                    ->label(fn (Ruleset $record) => $record->published_at === null
                        ? 'Publier'
                        : 'Dépublier')
                    ->icon(fn (Ruleset $record) => $record->published_at === null
                        ? 'heroicon-m-check-badge'
                        : 'heroicon-m-eye-slash')
                    ->color(fn (Ruleset $record) => $record->published_at === null ? 'success' : 'gray')
                    ->requiresConfirmation()
                    ->modalDescription(fn (Ruleset $record) => $record->published_at === null
                        ? 'La version deviendra disponible pour les nouvelles parties.'
                        : 'Les parties déjà épinglées à cette version ne sont pas '
                            .'touchées : elles continuent de l\'utiliser.')
                    ->action(function (Ruleset $record): void {
                        // Une version creuse publiee serait proposee aux
                        // nouvelles parties, qui joueraient sans regles.
                        // Depublier, en revanche, reste toujours permis.
                        if ($record->published_at === null && ! $record->estPubliable()) {
                            Notification::make()
                                ->title('Publication refusée')
                                ->body((string) $record->motifDeNonPublication())
                                ->danger()
                                ->send();

                            return;
                        }

                        // Publier leve la reserve : les deux etats
                        // s'excluent, sinon la version serait a la fois
                        // offerte a tous et cachee au public.
                        $record->update([
                            'published_at' => $record->published_at === null ? now() : null,
                            'reserved_at' => null,
                        ]);

                        Notification::make()
                            ->title($record->published_at === null ? 'Dépubliée.' : 'Publiée.')
                            ->success()
                            ->send();
                    }),
                Action::make('reserver')
                    ->label(fn (Ruleset $record) => $record->estReservee()
                        ? 'Ne plus réserver'
                        : 'Réserver à l\'administration')
                    ->icon(fn (Ruleset $record) => $record->estReservee()
                        ? 'heroicon-m-lock-open'
                        : 'heroicon-m-lock-closed')
                    ->color(fn (Ruleset $record) => $record->estReservee() ? 'gray' : 'warning')
                    ->requiresConfirmation()
                    ->modalDescription(fn (Ruleset $record) => $record->estReservee()
                        ? 'La version redevient un brouillon : plus personne ne '
                            .'pourra y créer de partie. Les parties déjà épinglées '
                            .'ne sont pas touchées.'
                        : 'Seuls les comptes administrateurs verront ce jeu à la '
                            .'création d\'une partie. Si la version était publiée, '
                            .'elle cesse de l\'être.')
                    ->action(function (Ruleset $record): void {
                        // Une version creuse reservee serait proposee a
                        // l'administrateur, qui jouerait sans regles : le
                        // meme garde que pour la publication.
                        if (! $record->estReservee() && ! $record->estPubliable()) {
                            Notification::make()
                                ->title('Réservation refusée')
                                ->body((string) $record->motifDeNonPublication())
                                ->danger()
                                ->send();

                            return;
                        }

                        $record->update([
                            'reserved_at' => $record->estReservee() ? null : now(),
                            'published_at' => null,
                        ]);

                        Notification::make()
                            ->title($record->estReservee()
                                ? 'Réservée à l\'administration.'
                                : 'Rendue au brouillon.')
                            ->success()
                            ->send();
                    }),
                DeleteAction::make()
                    // Supprimer une version qu'une partie utilise la priverait
                    // de ses regles en pleine seance.
                    ->disabled(fn (Ruleset $record) => $record->campaigns()->exists())
                    ->tooltip(fn (Ruleset $record) => $record->campaigns()->exists()
                        ? 'Des parties sont épinglées à cette version.'
                        : null),
            ]);
    }
}
