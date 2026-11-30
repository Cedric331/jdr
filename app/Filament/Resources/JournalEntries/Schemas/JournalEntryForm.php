<?php

declare(strict_types=1);

namespace App\Filament\Resources\JournalEntries\Schemas;

use App\Enums\JournalType;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

/**
 * Le journal : ce que le monde sait de lui-meme.
 *
 * Il n'entre JAMAIS dans le prompt : le MJ le consulte par outil. On peut
 * donc le laisser s'etoffer sans que cela coute un token par tour — mais
 * une erreur ici sera relue et confirmee par le MJ, d'ou l'interet de
 * pouvoir la corriger.
 */
class JournalEntryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('campaign_id')
                    ->label('Partie')
                    ->relationship('campaign', 'title')
                    ->searchable()
                    ->required(),
                Select::make('type')
                    ->label('Type')
                    ->options(JournalType::class)
                    ->required(),
                TextInput::make('key')
                    ->label('Clé')
                    ->required()
                    ->helperText(
                        'Identifiant stable. C\'est elle qui fait qu\'une mise à jour '
                        .'retrouve l\'entrée au lieu d\'en créer une seconde.'
                    ),
                TextInput::make('title')
                    ->label('Titre')
                    ->required(),
                TextInput::make('status')
                    ->label('Statut')
                    ->placeholder('en cours, résolue, hostile…'),
                Textarea::make('content')
                    ->label('Contenu')
                    ->rows(8)
                    ->required()
                    ->columnSpanFull(),
                KeyValue::make('meta')
                    ->label('Détails')
                    ->keyLabel('Clé')
                    ->valueLabel('Valeur')
                    ->helperText('Attitude d\'un PNJ, réputation, distance établie.')
                    ->columnSpanFull(),
            ]);
    }
}
