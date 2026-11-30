<?php

declare(strict_types=1);

namespace App\Filament\Resources\MemorySummaries\Schemas;

use App\Enums\MemoryLevel;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

/**
 * Lire, corriger et verrouiller un resume.
 *
 * Le resume de campagne est injecte a CHAQUE tour : une erreur qui s'y
 * glisse est payee indefiniment, et se propage — le MJ la relit et la
 * confirme. C'est le seul endroit ou corriger a la main rapporte vraiment.
 */
class MemorySummaryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('campaign_id')
                    ->label('Partie')
                    ->relationship('campaign', 'title')
                    ->searchable()
                    ->required()
                    ->columnSpan(1),
                Select::make('level')
                    ->label('Niveau')
                    ->options(MemoryLevel::class)
                    ->required()
                    ->columnSpan(1),
                Textarea::make('content')
                    ->label('Résumé')
                    ->rows(14)
                    ->required()
                    ->columnSpanFull()
                    ->helperText(
                        'Un résumé de campagne vise quinze lignes au plus : il part '
                        .'dans le prompt à chaque tour.'
                    ),
                Toggle::make('locked')
                    ->label('Verrouillé')
                    ->helperText(
                        'Un résumé verrouillé ne sera pas écrasé par le prochain '
                        .'compactage automatique.'
                    ),
                TextInput::make('token_count')
                    ->label('Tokens estimés')
                    ->numeric()
                    ->disabled()
                    ->helperText('Recalculé à l\'enregistrement.'),
            ]);
    }
}
