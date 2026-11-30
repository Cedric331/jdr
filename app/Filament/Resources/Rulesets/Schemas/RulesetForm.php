<?php

namespace App\Filament\Resources\Rulesets\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class RulesetForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('slug')
                    ->required(),
                TextInput::make('version')
                    ->required()
                    ->numeric()
                    ->default(1),
                TextInput::make('label')
                    ->required(),
                Textarea::make('core_prompt')
                    ->required()
                    ->columnSpanFull(),
                TextInput::make('core_prompt_tokens')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('source_path'),
                TextInput::make('source_hash'),
                Select::make('parent_id')
                    ->relationship('parent', 'id'),
                DateTimePicker::make('published_at'),
            ]);
    }
}
