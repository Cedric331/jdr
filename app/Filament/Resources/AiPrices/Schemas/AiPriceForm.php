<?php

namespace App\Filament\Resources\AiPrices\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class AiPriceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('provider')
                    ->required(),
                TextInput::make('model')
                    ->required(),
                TextInput::make('input_usd_per_mtok')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('output_usd_per_mtok')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('cache_write_5m_usd_per_mtok')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('cache_write_1h_usd_per_mtok')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('cache_read_usd_per_mtok')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                FileUpload::make('image_usd_per_unit')
                    ->image(),
                TextInput::make('batch_multiplier')
                    ->required()
                    ->numeric()
                    ->default(0.5),
                DatePicker::make('effective_from')
                    ->required(),
                TextInput::make('note'),
            ]);
    }
}
