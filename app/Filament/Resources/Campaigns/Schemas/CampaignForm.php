<?php

namespace App\Filament\Resources\Campaigns\Schemas;

use App\Enums\CampaignStatus;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CampaignForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->required(),
                TextInput::make('slug')
                    ->required(),
                Select::make('ruleset_id')
                    ->relationship('ruleset', 'id')
                    ->required(),
                Select::make('owner_id')
                    ->relationship('owner', 'name')
                    ->required(),
                Select::make('status')
                    ->options(CampaignStatus::class)
                    ->default('brouillon')
                    ->required(),
                Textarea::make('world_prompt')
                    ->columnSpanFull(),
                TextInput::make('settings')
                    ->required(),
                DateTimePicker::make('last_played_at'),
            ]);
    }
}
