<?php

namespace App\Filament\Resources\AiCalls;

use App\Filament\Resources\AiCalls\Pages\ListAiCalls;
use App\Filament\Resources\AiCalls\Schemas\AiCallForm;
use App\Filament\Resources\AiCalls\Tables\AiCallsTable;
use App\Models\AiCall;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class AiCallResource extends Resource
{
    protected static ?string $model = AiCall::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Coûts';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Appels IA';

    protected static ?string $modelLabel = 'appel IA';

    protected static ?string $pluralModelLabel = 'appels IA';

    public static function form(Schema $schema): Schema
    {
        return AiCallForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AiCallsTable::configure($table);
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
            'index' => ListAiCalls::route('/'),
        ];
    }

    /**
     * `ai_calls` est un journal de mesure, pas un contenu editable.
     *
     * Une ligne ecrite a la main fausserait le suivi de cout et les
     * plafonds verifies par CostGuard : on ne touche a rien.
     */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }
}
