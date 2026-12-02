<?php

namespace App\Filament\Resources\AiPrices\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

/**
 * Les tarifs ne sont JAMAIS codes en dur : c'est ce formulaire qui les
 * tient a jour, et CostCalculator qui les lit. Chaque champ est donc un
 * nombre, y compris le prix unitaire d'une image : un reliquat de
 * generation automatique en avait fait un champ de televersement, qui
 * aurait range un chemin de fichier dans une colonne de prix, exactement
 * le « tarif mal recopie qui fausse tout en silence » que la depense
 * reelle existe pour detecter.
 */
class AiPriceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('provider')
                    ->label('Fournisseur')
                    ->required(),
                TextInput::make('model')
                    ->label('Modèle')
                    ->required(),
                TextInput::make('input_usd_per_mtok')
                    ->label('Entrée ($ / Mtok)')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('output_usd_per_mtok')
                    ->label('Sortie ($ / Mtok)')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('cache_write_5m_usd_per_mtok')
                    ->label('Écriture cache 5 min ($ / Mtok)')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('cache_write_1h_usd_per_mtok')
                    ->label('Écriture cache 1 h ($ / Mtok)')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('cache_read_usd_per_mtok')
                    ->label('Lecture cache ($ / Mtok)')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('image_usd_per_unit')
                    ->label('Image ($ / unité)')
                    ->numeric()
                    ->minValue(0),
                TextInput::make('batch_multiplier')
                    ->label('Multiplicateur de lot')
                    ->required()
                    ->numeric()
                    ->default(0.5),
                DatePicker::make('effective_from')
                    ->label('En vigueur à partir du')
                    ->required(),
                TextInput::make('note')
                    ->label('Note'),
            ]);
    }
}
