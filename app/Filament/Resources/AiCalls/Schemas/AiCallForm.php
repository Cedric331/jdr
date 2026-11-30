<?php

namespace App\Filament\Resources\AiCalls\Schemas;

use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class AiCallForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('campaign_id')
                    ->relationship('campaign', 'title'),
                Select::make('turn_id')
                    ->relationship('turn', 'id'),
                Select::make('ruleset_id')
                    ->relationship('ruleset', 'id'),
                TextInput::make('provider')
                    ->required(),
                TextInput::make('model')
                    ->required(),
                Select::make('purpose')
                    ->options(AiPurpose::class)
                    ->required(),
                TextInput::make('prompt_version'),
                TextInput::make('input_tokens')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('cache_write_tokens')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('cache_read_tokens')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('output_tokens')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('images')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('estimated_cost_usd')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('cost_usd')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('latency_ms')
                    ->numeric(),
                TextInput::make('cache_ttl'),
                Toggle::make('batched')
                    ->required(),
                Select::make('status')
                    ->options(AiCallStatus::class)
                    ->default('estime')
                    ->required(),
                TextInput::make('error_payload'),
            ]);
    }
}
