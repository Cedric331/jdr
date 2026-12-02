<?php

namespace App\Filament\Resources\AppSettings;

use App\Filament\Resources\AppSettings\Pages\ListAppSettings;
use App\Filament\Resources\AppSettings\Tables\AppSettingsTable;
use App\Models\AppSetting;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Les interrupteurs globaux : illustrations et voix payante.
 *
 * Ils se BASCULENT, ils ne se creent ni ne se suppriment : la liste des
 * interrupteurs est une affaire de code, leur etat une affaire
 * d'administration. Couper ici prime sur tous les reglages de partie.
 */
class AppSettingResource extends Resource
{
    protected static ?string $model = AppSetting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPower;

    protected static string|\UnitEnum|null $navigationGroup = 'Coûts';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Interrupteurs';

    protected static ?string $modelLabel = 'interrupteur';

    protected static ?string $pluralModelLabel = 'interrupteurs';

    public static function table(Table $table): Table
    {
        return AppSettingsTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAppSettings::route('/'),
        ];
    }
}
