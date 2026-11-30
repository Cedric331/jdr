<?php

namespace App\Filament\Resources\AiPrices;

use App\Filament\Resources\AiPrices\Pages\CreateAiPrice;
use App\Filament\Resources\AiPrices\Pages\EditAiPrice;
use App\Filament\Resources\AiPrices\Pages\ListAiPrices;
use App\Filament\Resources\AiPrices\Schemas\AiPriceForm;
use App\Filament\Resources\AiPrices\Tables\AiPricesTable;
use App\Models\AiPrice;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class AiPriceResource extends Resource
{
    protected static ?string $model = AiPrice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Coûts';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Tarifs';

    protected static ?string $modelLabel = 'tarif';

    protected static ?string $pluralModelLabel = 'tarifs';

    public static function form(Schema $schema): Schema
    {
        return AiPriceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AiPricesTable::configure($table);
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
            'index' => ListAiPrices::route('/'),
            'create' => CreateAiPrice::route('/create'),
            'edit' => EditAiPrice::route('/{record}/edit'),
        ];
    }
}
