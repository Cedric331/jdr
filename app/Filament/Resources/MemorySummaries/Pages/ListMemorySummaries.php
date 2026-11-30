<?php

namespace App\Filament\Resources\MemorySummaries\Pages;

use App\Filament\Resources\MemorySummaries\MemorySummaryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMemorySummaries extends ListRecords
{
    protected static string $resource = MemorySummaryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
