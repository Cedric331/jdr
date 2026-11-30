<?php

namespace App\Filament\Resources\Rulesets;

use App\Filament\Resources\Rulesets\Pages\CreateRuleset;
use App\Filament\Resources\Rulesets\Pages\EditRuleset;
use App\Filament\Resources\Rulesets\Pages\ListRulesets;
use App\Filament\Resources\Rulesets\Schemas\RulesetForm;
use App\Filament\Resources\Rulesets\Tables\RulesetsTable;
use App\Models\Ruleset;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class RulesetResource extends Resource
{
    protected static ?string $model = Ruleset::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Jeu';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Systèmes de règles';

    protected static ?string $modelLabel = 'système de règles';

    protected static ?string $pluralModelLabel = 'systèmes de règles';

    public static function form(Schema $schema): Schema
    {
        return RulesetForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RulesetsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRulesets::route('/'),
            'create' => CreateRuleset::route('/create'),
            'edit' => EditRuleset::route('/{record}/edit'),
        ];
    }
}
