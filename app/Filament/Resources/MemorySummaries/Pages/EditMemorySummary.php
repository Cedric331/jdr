<?php

declare(strict_types=1);

namespace App\Filament\Resources\MemorySummaries\Pages;

use App\Filament\Resources\MemorySummaries\MemorySummaryResource;
use App\Services\Ai\TokenEstimator;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMemorySummary extends EditRecord
{
    protected static string $resource = MemorySummaryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * Le poids en tokens suit le texte.
     *
     * Sans ce recalcul, un resume rallonge a la main continuerait d'etre
     * annonce a son ancienne taille — et le tableau de bord mentirait sur
     * ce qu'il coute a chaque tour.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['token_count'] = app(TokenEstimator::class)
            ->estimer((string) ($data['content'] ?? ''));

        return $data;
    }
}
