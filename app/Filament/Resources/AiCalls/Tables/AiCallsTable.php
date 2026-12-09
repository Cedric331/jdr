<?php

declare(strict_types=1);

namespace App\Filament\Resources\AiCalls\Tables;

use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use App\Models\AiCall;
use App\Services\Ai\Fake\FakeNarrationProvider;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Le journal de tous les appels.
 *
 * C'est la piece a conviction du projet : chaque ligne dit ce qu'un tour a
 * coute, combien d'entree a ete relue depuis le cache, et surtout QUI a
 * repondu, un appel servi par le faux fournisseur ne doit pas se confondre
 * avec un vrai.
 */
class AiCallsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Quand')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),
                TextColumn::make('campaign.title')
                    ->label('Partie')
                    ->searchable()
                    ->placeholder(' '),
                TextColumn::make('purpose')
                    ->label('Objet')
                    ->badge()
                    ->formatStateUsing(fn (AiPurpose $state) => $state->libelle()),
                TextColumn::make('model')
                    ->label('Modèle demandé')
                    ->searchable(),
                TextColumn::make('served_model')
                    ->label('A répondu')
                    ->placeholder(' ')
                    ->badge()
                    ->color(fn (?string $state) => $state === FakeNarrationProvider::NOM
                        ? 'danger'
                        : 'gray')
                    ->tooltip(fn (?string $state) => $state === FakeNarrationProvider::NOM
                        ? 'Réponse toute faite : aucune clé active dans le worker.'
                        : null),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->color(fn (AiCallStatus $state) => match ($state) {
                        AiCallStatus::Ok => 'success',
                        AiCallStatus::Refuse => 'warning',
                        AiCallStatus::Erreur => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('entree')
                    ->label('Entrée')
                    ->state(fn (AiCall $record) => number_format(
                        $record->input_tokens + $record->cache_write_tokens + $record->cache_read_tokens,
                        0,
                        ',',
                        ' ',
                    )),
                // L'indicateur principal du projet : on vise plus de 60 %.
                TextColumn::make('cache')
                    ->label('Cache lu')
                    ->state(fn (AiCall $record) => number_format(
                        $record->tauxCacheLecture() * 100,
                        0,
                        ',',
                        ' ',
                    ).' %')
                    ->color(fn (AiCall $record) => $record->tauxCacheLecture() >= 0.6
                        ? 'success'
                        : 'gray'),
                TextColumn::make('output_tokens')
                    ->label('Sortie')
                    ->numeric()
                    ->sortable(),
                // Ce que la table a REELLEMENT lu, sur tout ce qui a ete
                // ecrit. Mesure a l'ouverture : 554 signes de recit pour
                // 4 043 tokens de sortie, soit un huitieme. Le reste est
                // paye plein tarif et attendu a la meme vitesse.
                TextColumn::make('recit_signes')
                    ->label('Dont récit')
                    ->state(function (AiCall $record): string {
                        $part = $record->partDuRecit();

                        return $part === null
                            ? '·'
                            : number_format($part * 100, 0, ',', ' ').' %';
                    })
                    ->description(fn (AiCall $record): ?string => $record->recit_signes === null
                        ? null
                        : "{$record->recit_signes} signes, "
                            ."réflexion {$record->reflexion_signes}, "
                            ."outils {$record->outils_signes}")
                    ->color(fn (AiCall $record) => match (true) {
                        $record->partDuRecit() === null => 'gray',
                        $record->partDuRecit() >= 0.3 => 'success',
                        default => 'warning',
                    })
                    ->toggleable(),
                // Une reponse COUPEE est payee et perdue : la cloture n'est
                // pas arrivee, donc le tour n'a rien applique. C'est le seul
                // motif d'arret qui demande une action.
                TextColumn::make('stop_reason')
                    ->label('Arrêt')
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        null => '·',
                        'max_tokens' => 'Coupée',
                        'end_turn', 'stop_sequence' => 'Terminée',
                        'tool_use' => 'Outil',
                        default => $state,
                    })
                    ->badge()
                    ->color(fn (?string $state) => $state === 'max_tokens' ? 'danger' : 'gray')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('cost_usd')
                    ->label('Coût')
                    ->state(fn (AiCall $record) => number_format((float) $record->cost_usd, 4, ',', ' ').' $')
                    ->sortable(),
                TextColumn::make('estimated_cost_usd')
                    ->label('Estimé')
                    ->state(fn (AiCall $record) => number_format((float) $record->estimated_cost_usd, 4, ',', ' ').' $')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->description('Comparé au réel, il ne doit jamais sous-évaluer.'),
                TextColumn::make('latency_ms')
                    ->label('Latence')
                    ->formatStateUsing(fn (?int $state) => $state === null ? ' ' : "{$state} ms")
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('prompt_version')
                    ->label('Version du prompt')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->description('Un changement fait sauter le cache une fois.'),
            ])
            ->filters([
                SelectFilter::make('purpose')
                    ->label('Objet')
                    ->options(AiPurpose::class),
                SelectFilter::make('status')
                    ->label('Statut')
                    ->options(AiCallStatus::class),
                SelectFilter::make('campaign')
                    ->label('Partie')
                    ->relationship('campaign', 'title'),
            ]);
    }
}
