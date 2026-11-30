<?php

declare(strict_types=1);

namespace App\Filament\Resources\Characters\Pages;

use App\Enums\CharacterStatus;
use App\Events\CharacterUpdated;
use App\Filament\Resources\Characters\CharacterResource;
use App\Models\Character;
use App\Services\Gm\CompactLineBuilder;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * Correction d'une fiche par l'hote.
 *
 * Deux choses s'y passent en plus de l'enregistrement : les valeurs
 * derivees sont recalculees, et la correction est TRACEE comme n'importe
 * quelle modification du MJ. Une fiche corrigee a la main sans trace serait
 * le seul endroit du projet ou un PV pourrait changer sans qu'on sache d'ou
 * il vient.
 */
class EditCharacter extends EditRecord
{
    protected static string $resource = CharacterResource::class;

    /** @var array<string, mixed> */
    private array $avant = [];

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Character $personnage */
        $personnage = $this->getRecord();

        $this->avant = [
            'sheet' => $personnage->sheet,
            'status' => $personnage->status->value,
        ];

        $fiche = $data['sheet'] ?? [];

        // Les valeurs derivees ne se saisissent pas : elles decoulent des
        // caracteristiques. Les recalculer ici evite qu'une fiche corrigee
        // annonce une Defense qui ne correspond a rien.
        $endurance = (int) data_get($fiche, 'caracteristiques.endurance', 0);
        $dexterite = (int) data_get($fiche, 'caracteristiques.dexterite', 0);

        $pvMax = 10 + $endurance;
        $fiche['pv'] = [
            'actuels' => max(0, min($pvMax, (int) data_get($fiche, 'pv.actuels', $pvMax))),
            'max' => $pvMax,
        ];

        $fiche['defense'] = 12 + $dexterite + $this->bonusDeBouclier($fiche);

        // La mort est definitive (regles, section 5) : a 0 PV, le statut
        // suit, quoi qu'on ait coche.
        if ($fiche['pv']['actuels'] <= 0) {
            $data['status'] = CharacterStatus::Mort->value;
        }

        $data['sheet'] = $fiche;
        $data['version'] = $personnage->version + 1;
        $data['compact_line'] = app(CompactLineBuilder::class)
            ->construire((string) ($data['name'] ?? $personnage->name), $fiche);

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var Character $personnage */
        $personnage = $this->getRecord();

        $personnage->revisions()->create([
            'diff' => [
                'sheet' => $personnage->sheet,
                'statut' => $personnage->status->value,
            ],
            'before' => [
                'sheet' => $this->avant['sheet'] ?? null,
                'statut' => $this->avant['status'] ?? null,
            ],
            'reason' => 'Correction par l\'hôte depuis l\'administration',
            'source' => 'admin',
        ]);

        // Les joueurs voient la correction sans recharger.
        CharacterUpdated::dispatch($personnage);
    }

    /**
     * @param  array<string, mixed>  $fiche
     */
    private function bonusDeBouclier(array $fiche): int
    {
        foreach ((array) ($fiche['inventaire'] ?? []) as $objet) {
            $nom = mb_strtolower((string) (is_array($objet) ? ($objet['nom'] ?? '') : $objet));

            if (str_contains($nom, 'bouclier')) {
                return 2;
            }
        }

        return 0;
    }
}
