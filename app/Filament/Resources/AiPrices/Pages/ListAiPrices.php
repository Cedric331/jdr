<?php

namespace App\Filament\Resources\AiPrices\Pages;

use App\Filament\Resources\AiPrices\AiPriceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAiPrices extends ListRecords
{
    protected static string $resource = AiPriceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
