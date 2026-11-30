<?php

namespace App\Filament\Resources\AiCalls\Pages;

use App\Filament\Resources\AiCalls\AiCallResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAiCalls extends ListRecords
{
    protected static string $resource = AiCallResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
