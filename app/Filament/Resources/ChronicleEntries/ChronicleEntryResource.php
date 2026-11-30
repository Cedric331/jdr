<?php

namespace App\Filament\Resources\ChronicleEntries;

use App\Filament\Resources\ChronicleEntries\Pages\CreateChronicleEntry;
use App\Filament\Resources\ChronicleEntries\Pages\EditChronicleEntry;
use App\Filament\Resources\ChronicleEntries\Pages\ListChronicleEntries;
use App\Filament\Resources\ChronicleEntries\Schemas\ChronicleEntryForm;
use App\Filament\Resources\ChronicleEntries\Tables\ChronicleEntriesTable;
use App\Models\ChronicleEntry;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ChronicleEntryResource extends Resource
{
    protected static ?string $model = ChronicleEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|\UnitEnum|null $navigationGroup = 'Monde';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Chronique';

    protected static ?string $modelLabel = 'entrée de chronique';

    protected static ?string $pluralModelLabel = 'entrées de chronique';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return ChronicleEntryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ChronicleEntriesTable::configure($table);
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
            'index' => ListChronicleEntries::route('/'),
            'create' => CreateChronicleEntry::route('/create'),
            'edit' => EditChronicleEntry::route('/{record}/edit'),
        ];
    }
}
