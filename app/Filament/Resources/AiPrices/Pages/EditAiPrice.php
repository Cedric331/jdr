<?php

namespace App\Filament\Resources\AiPrices\Pages;

use App\Filament\Resources\AiPrices\AiPriceResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAiPrice extends EditRecord
{
    protected static string $resource = AiPriceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
