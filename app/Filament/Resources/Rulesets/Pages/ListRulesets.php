<?php

declare(strict_types=1);

namespace App\Filament\Resources\Rulesets\Pages;

use App\Filament\Resources\Rulesets\RulesetResource;
use App\Models\Ruleset;
use App\Services\Rules\RulesImporter;
use App\Services\Rules\RulesLibrary;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Http\UploadedFile;
use Throwable;

class ListRulesets extends ListRecords
{
    protected static string $resource = RulesetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->importer(),
        ];
    }

    /**
     * Televerser un Markdown de regles et en faire une nouvelle version.
     *
     * Jusqu'ici, faire evoluer les regles demandait de deposer un fichier
     * dans le depot puis de lancer une commande : impraticable pour qui
     * tient simplement une table.
     *
     * Un import ne modifie JAMAIS une version existante, il en cree une
     * nouvelle. Les parties en cours restent accrochees a la leur, et leur
     * hote decide de monter entre deux seances.
     */
    private function importer(): Action
    {
        return Action::make('importer')
            ->label('Importer des règles')
            ->icon('heroicon-m-arrow-up-tray')
            ->modalHeading('Nouvelle version de règles')
            ->modalDescription(
                'Le document doit être découpé par des titres de niveau 2 (##). '
                .'Chaque titre devient une section consultable par le MJ. '
                .'Aucun appel à l\'API n\'est fait : tout est découpé hors ligne.'
            )
            ->modalSubmitActionLabel('Importer')
            ->schema([
                FileUpload::make('regles')
                    ->label('Règles détaillées (Markdown)')
                    ->acceptedFileTypes(['text/markdown', 'text/plain', 'text/x-markdown'])
                    ->required()
                    ->storeFiles(false)
                    ->helperText('Le fichier est archivé sous son nom d\'origine, '
                        .'renommé si ce nom est déjà pris.'),

                Select::make('slug')
                    ->label('Système de règles')
                    ->options(fn () => Ruleset::query()
                        ->distinct()
                        ->pluck('label', 'slug')
                        ->all())
                    ->helperText(
                        'Choisir un système existant crée sa version suivante. '
                        .'Laisser vide pour en commencer un nouveau.'
                    )
                    ->searchable()
                    ->live(),

                TextInput::make('nouveau_slug')
                    ->label('Identifiant du nouveau système')
                    ->placeholder('terre-du-milieu')
                    ->visible(fn (Get $get) => blank($get('slug')))
                    ->required(fn (Get $get) => blank($get('slug')))
                    ->rule('alpha_dash'),

                TextInput::make('label')
                    ->label('Nom affiché')
                    ->placeholder('Terre du Milieu')
                    ->visible(fn (Get $get) => blank($get('slug')))
                    ->required(fn (Get $get) => blank($get('slug'))),

                FileUpload::make('core_prompt')
                    ->label('Règles condensées (facultatif)')
                    ->acceptedFileTypes(['text/markdown', 'text/plain', 'text/x-markdown'])
                    ->storeFiles(false)
                    ->helperText(
                        'Le résumé injecté dans CHAQUE tour, donc payé à chaque '
                        .'tour. Laissé vide, la nouvelle version reprend celui de '
                        .'la précédente.'
                    ),

                Toggle::make('publier')
                    ->label('Publier immédiatement')
                    ->default(true)
                    ->helperText(
                        'Une version non publiée n\'est proposée à aucune partie : '
                        .'pratique pour la relire avant de la rendre disponible.'
                    ),
            ])
            ->action(fn (array $data) => $this->executerImport($data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function executerImport(array $data): void
    {
        $bibliotheque = app(RulesLibrary::class);

        /** @var UploadedFile $fichier */
        $fichier = $data['regles'];

        $slug = filled($data['slug'] ?? null)
            ? (string) $data['slug']
            : (string) $data['nouveau_slug'];

        $label = filled($data['slug'] ?? null)
            ? (string) (Ruleset::where('slug', $slug)->value('label') ?? $slug)
            : (string) $data['label'];

        try {
            // Le fichier est archive AVANT l'import : si le decoupage echoue,
            // on garde de quoi comprendre ce qui a ete envoye.
            $chemin = $bibliotheque->ranger($fichier);

            $corePrompt = null;

            if (($data['core_prompt'] ?? null) instanceof UploadedFile) {
                $bibliotheque->ranger($data['core_prompt']);
                $corePrompt = $data['core_prompt']->get();
            }

            $ruleset = app(RulesImporter::class)->importerDepuisContenu(
                regles: (string) $fichier->get(),
                corePrompt: $corePrompt,
                slug: $slug,
                label: $label,
                publier: (bool) ($data['publier'] ?? true),
                source: $chemin,
            );
        } catch (Throwable $e) {
            Notification::make()
                ->title('Import refusé')
                ->body($e->getMessage())
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        Notification::make()
            ->title("{$ruleset->nomComplet()} créée")
            ->body(sprintf(
                '%d sections, prompt condensé à %s tokens. %s',
                $ruleset->sections()->count(),
                number_format($ruleset->core_prompt_tokens, 0, ',', ' '),
                $ruleset->published_at === null
                    ? 'Non publiée : aucune partie ne la verra pour l\'instant.'
                    : 'Les parties en cours gardent leur version ; leurs hôtes '
                        .'décideront de monter.',
            ))
            ->success()
            ->persistent()
            ->send();
    }
}
