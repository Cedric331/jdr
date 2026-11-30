<?php

namespace App\Filament\Resources\MemorySummaries;

use App\Filament\Resources\MemorySummaries\Pages\CreateMemorySummary;
use App\Filament\Resources\MemorySummaries\Pages\EditMemorySummary;
use App\Filament\Resources\MemorySummaries\Pages\ListMemorySummaries;
use App\Filament\Resources\MemorySummaries\Schemas\MemorySummaryForm;
use App\Filament\Resources\MemorySummaries\Tables\MemorySummariesTable;
use App\Models\MemorySummary;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class MemorySummaryResource extends Resource
{
    protected static ?string $model = MemorySummary::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|\UnitEnum|null $navigationGroup = 'Jeu';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Mémoire';

    protected static ?string $modelLabel = 'résumé';

    protected static ?string $pluralModelLabel = 'résumés';

    public static function form(Schema $schema): Schema
    {
        return MemorySummaryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MemorySummariesTable::configure($table);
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
            'index' => ListMemorySummaries::route('/'),
            'create' => CreateMemorySummary::route('/create'),
            'edit' => EditMemorySummary::route('/{record}/edit'),
        ];
    }
}
