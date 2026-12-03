<?php

declare(strict_types=1);

namespace App\Filament\Resources\Rulesets\Pages;

use App\Filament\Resources\Rulesets\RulesetResource;
use App\Models\Ruleset;
use App\Services\Rules\PackImporter;
use App\Services\Rules\RulesImporter;
use App\Services\Rules\RulesLibrary;
use App\Systemes\Contrat\SystemeDeJeu;
use App\Systemes\Registre;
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
            $this->importerUnPack(),
            $this->importer(),
        ];
    }

    /**
     * Televerser un PACK complet, en archive.
     *
     * Un document decoupe par titres suffit pour vingt-trois sections ; il ne
     * suffit plus pour mille cinq cents entrees reparties en sept cents
     * fichiers, avec leurs donnees calculables a cote. Et on ne televerse pas
     * mille fiches une par une.
     *
     * Tout entre EN UNE FOIS, dans une seule transaction. Si chaque fichier
     * s'importait pour son compte, une partie epinglee verrait les races
     * d'une version et les sorts d'une autre, sans que rien ne le signale.
     */
    private function importerUnPack(): Action
    {
        return Action::make('importer_pack')
            ->label('Importer un pack')
            ->icon('heroicon-m-archive-box-arrow-down')
            ->color('gray')
            ->modalHeading('Nouvelle version depuis un pack')
            ->modalDescription(
                'Une archive ZIP portant un index.json, les fiches Markdown que '
                .'le MJ lit, et 08_donnees_json/fr-FR que le serveur calcule. '
                .'Tout entre ensemble ou rien n\'entre. Aucun appel à l\'API.'
            )
            ->modalSubmitActionLabel('Importer le pack')
            ->schema([
                FileUpload::make('archive')
                    ->label('Pack de règles (ZIP)')
                    ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed'])
                    ->required()
                    ->storeFiles(false),

                Select::make('systeme')
                    ->label('Jeu')
                    ->options(fn () => collect(app(Registre::class)->tous())
                        ->map(fn (SystemeDeJeu $s) => $s->nom())
                        ->all())
                    ->required()
                    ->helperText(
                        'Le moteur qui arbitrera les parties bâties sur ces '
                        .'règles. Un jeu absent de cette liste n\'est pas '
                        .'installé : importer sous son nom donnerait une '
                        .'version injouable.'
                    ),

                TextInput::make('slug')
                    ->label('Identifiant de la lignée')
                    ->placeholder('dnd5e-srd')
                    ->required()
                    ->rule('alpha_dash')
                    ->helperText(
                        'Réimporter sous le même identifiant crée la version '
                        .'suivante. Les parties en cours gardent la leur.'
                    ),

                TextInput::make('label')
                    ->label('Nom affiché')
                    ->placeholder('Donjons & Dragons 5e')
                    ->required(),

                Toggle::make('publier')
                    ->label('Publier immédiatement')
                    ->default(false)
                    ->helperText(
                        'Une version non publiée n\'est proposée à aucune '
                        .'partie : le temps de la relire, ou d\'attendre que '
                        .'son moteur soit prêt.'
                    ),
            ])
            ->action(fn (array $data) => $this->executerImportDuPack($data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function executerImportDuPack(array $data): void
    {
        /** @var UploadedFile $archive */
        $archive = $data['archive'];

        try {
            $ruleset = app(PackImporter::class)->importerArchive(
                archive: (string) $archive->getRealPath(),
                slug: (string) $data['slug'],
                label: (string) $data['label'],
                systeme: (string) $data['systeme'],
                publier: (bool) ($data['publier'] ?? false),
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

        $entrees = $ruleset->sections();

        Notification::make()
            ->title("{$ruleset->nomComplet()} créée")
            ->body(sprintf(
                '%s entrées, %s tokens en moyenne par entrée, prompt condensé '
                .'à %s tokens. %s',
                number_format($entrees->count(), 0, ',', ' '),
                round((float) $entrees->avg('token_count')),
                number_format($ruleset->core_prompt_tokens, 0, ',', ' '),
                $ruleset->published_at === null
                    ? 'Non publiée : aucune partie ne la verra pour l\'instant.'
                    : 'Les parties en cours gardent leur version.',
            ))
            ->success()
            ->persistent()
            ->send();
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
