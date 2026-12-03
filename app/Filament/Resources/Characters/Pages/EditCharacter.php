<?php

declare(strict_types=1);

namespace App\Filament\Resources\Characters\Pages;

use App\Enums\CharacterStatus;
use App\Events\CharacterUpdated;
use App\Filament\Resources\Characters\CharacterResource;
use App\Models\Character;
use App\Systemes\Registre;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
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
     * Ce que le formulaire a saisi, POSE sur la fiche existante.
     *
     * Recursif sur les tableaux associatifs (`pv`, `caracteristiques`), et
     * remplacant sur les LISTES : un inventaire ramene de cinq objets a
     * trois doit en compter trois, pas cinq dont deux fantomes.
     *
     * @param  array<string, mixed>  $existante
     * @param  array<string, mixed>  $saisie
     * @return array<string, mixed>
     */
    private function fusionner(array $existante, array $saisie): array
    {
        foreach ($saisie as $cle => $valeur) {
            $existante[$cle] = is_array($valeur)
                && is_array($existante[$cle] ?? null)
                && ! array_is_list($valeur)
                    ? $this->fusionner($existante[$cle], $valeur)
                    : $valeur;
        }

        return $existante;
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

        // Le formulaire ne porte QUE les champs qu'il affiche : tout ce
        // qu'il ignore manquerait de `$data` et serait efface a
        // l'enregistrement. Invisible en Terre du Milieu, dont le
        // formulaire couvre toute la fiche ; destructeur partout ailleurs,
        // ou le de de vie, les maitrises, les sorts et les aptitudes
        // disparaissaient en silence a la premiere correction de nom.
        $fiche = $this->fusionner($personnage->sheet, $data['sheet'] ?? []);

        // Les valeurs derivees ne se saisissent pas : elles decoulent des
        // caracteristiques. Mais LESQUELLES, et COMMENT, depend du jeu : ce
        // code recalculait « 10 + Endurance » et « 12 + Dexterite », deux
        // formules de la Terre du Milieu. Sur une fiche de D&D, qui n'a pas
        // d'Endurance, il ramenait les points de vie maximum a dix et TUAIT
        // le personnage au passage. On repasse donc par la normalisation du
        // systeme, la meme qui valide ce que rend l'IA.
        $systeme = app(Registre::class)->pourLaPartie($personnage->campaign);

        [$fiche, $corrections] = $systeme->normaliser(
            $fiche,
            (array) $personnage->creation_roll,
            (array) $personnage->creation_answers,
        );

        // Une correction silencieuse dans l'administration serait pire
        // qu'ailleurs : celui qui corrige une fiche doit savoir ce que le
        // serveur a refait derriere lui.
        if ($corrections !== []) {
            Notification::make()
                ->title('Fiche ajustée par les règles du jeu')
                ->body(implode(' ', $corrections))
                ->warning()
                ->send();
        }

        // Et le destin que la fiche impose, quoi qu'on ait coche : a zero
        // point de vie, la Terre du Milieu tue et D&D rend inconscient. La
        // regle vient du jeu, elle n'est pas ecrite ici.
        // Filament rend parfois l'enum, parfois sa valeur : les deux
        // arrivent ici selon que le champ a ete touche ou non.
        $declare = $data['status'] ?? $personnage->status;
        $statut = $declare instanceof CharacterStatus
            ? $declare
            : CharacterStatus::from((string) $declare);

        $data['status'] = ($systeme->destinImpose($fiche, $statut) ?? $statut)->value;

        $data['sheet'] = $fiche;
        $data['version'] = $personnage->version + 1;
        $data['compact_line'] = app(Registre::class)
            ->pourLaPartie($personnage->campaign)
            ->ligneDEtat((string) ($data['name'] ?? $personnage->name), $fiche);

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
}
