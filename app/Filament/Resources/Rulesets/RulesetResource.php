<?php

namespace App\Filament\Resources\Rulesets;

use App\Filament\Resources\Rulesets\Pages\ListRulesets;
use App\Filament\Resources\Rulesets\Pages\ViewRuleset;
use App\Filament\Resources\Rulesets\Schemas\RulesetForm;
use App\Filament\Resources\Rulesets\Tables\RulesetsTable;
use App\Models\Ruleset;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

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

    /**
     * Une version de regles naît d'un IMPORT, jamais d'un formulaire.
     *
     * Creer une version a la main la laisserait sans sections consultables
     * et sans numero coherent, et surtout cela ouvrirait la porte a la
     * modifier ensuite. Le bouton d'import de la liste est la seule entree.
     */
    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * Un import ne modifie JAMAIS une version existante : il en cree une
     * nouvelle. Reecrire le prompt condense d'une version deja jouee
     * changerait les regles des parties qui y sont epinglees, en silence, et
     * ferait sauter leur prefixe cache au tour suivant.
     */
    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRulesets::route('/'),
            'view' => ViewRuleset::route('/{record}'),
        ];
    }
}
