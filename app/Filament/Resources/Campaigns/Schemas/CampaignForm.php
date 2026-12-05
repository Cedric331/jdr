<?php

declare(strict_types=1);

namespace App\Filament\Resources\Campaigns\Schemas;

use App\Enums\AiUsage;
use App\Enums\CampaignStatus;
use App\Models\AiModel;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Les reglages d'une partie.
 *
 * `settings` pilote directement ce que coute un tour : c'est le seul
 * endroit de l'administration ou un champ mal rempli se paie en argent
 * reel. D'ou les bornes, et les explications a cote de chaque valeur.
 */
class CampaignForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('La partie')
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')->label('Titre')->required(),
                        TextInput::make('slug')
                            ->label('Identifiant d\'URL')
                            ->required()
                            ->unique(ignoreRecord: true),
                        Select::make('ruleset_id')
                            ->label('Version des règles')
                            ->relationship('ruleset', 'label')
                            ->getOptionLabelFromRecordUsing(fn ($record) => $record->nomComplet())
                            ->required()
                            ->helperText(
                                'Une partie est épinglée à sa version. La monter en cours '
                                .'de route change les règles sous les pieds des joueurs.'
                            ),
                        Select::make('owner_id')
                            ->label('Hôte')
                            ->relationship('owner', 'name')
                            ->searchable()
                            ->required(),
                        Select::make('status')
                            ->label('Statut')
                            ->options(CampaignStatus::class)
                            ->default(CampaignStatus::Brouillon)
                            ->required(),
                        Textarea::make('world_prompt')
                            ->label('Univers et ton')
                            ->rows(5)
                            ->columnSpanFull()
                            ->helperText(
                                'Ce texte vit dans le bloc système, donc en cache : il ne '
                                .'coûte son plein tarif qu\'une fois.'
                            ),
                    ]),

                Section::make('Récit')
                    ->columns(2)
                    ->schema([
                        Select::make('settings.longueur_narration')
                            ->label('Longueur des narrations')
                            ->options([
                                'sobre' => 'Sobre, 3 à 6 phrases, le réglage le moins cher',
                                'court' => 'Court, trois à cinq phrases',
                                'moyen' => 'Moyen, un à deux paragraphes',
                                'long' => 'Long, trois à quatre paragraphes',
                            ])
                            ->default('moyen'),
                        TextInput::make('settings.minuteur_secondes')
                            ->label('Minuteur de tour (secondes)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(3600)
                            ->helperText(
                                'Le décompte part de la PREMIÈRE validation, pas de '
                                .'l\'ouverture du tour : tant que personne n\'a joué, rien '
                                .'n\'est imposé. À zéro, on attend tout le monde '
                                .'indéfiniment.'
                            ),
                        Select::make('settings.modele_narration')
                            ->label('Modèle de narration')
                            ->options(fn () => self::modeles(AiUsage::Narration))
                            ->placeholder('Défaut du registre')
                            ->helperText('Vide : on suit le modèle par défaut de l\'administration.'),
                        Select::make('settings.modele_resume')
                            ->label('Modèle des résumés')
                            ->options(fn () => self::modeles(AiUsage::Resume))
                            ->placeholder('Défaut du registre'),
                    ]),

                Section::make('Coût')
                    ->description('Vérifié par CostGuard AVANT chaque appel. Un appel refusé ne coûte rien.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('settings.max_tokens')
                            ->label('Longueur maximale d\'une réponse')
                            ->numeric()
                            ->minValue(200)
                            ->maxValue(16000)
                            ->helperText(
                                'Une réponse coupée par cette borne n\'applique aucune '
                                .'clôture : le tour est traité comme incomplet.'
                            ),
                        TextInput::make('settings.budget_seance_usd')
                            ->label('Plafond par séance ($)')
                            ->numeric()
                            ->minValue(0)
                            ->step(0.5)
                            ->helperText(
                                'Modifiable en cours de partie : la valeur est relue avant '
                                .'chaque appel. Le compteur repart à zéro à chaque reprise '
                                .'après une pause. Le plafond MENSUEL, lui, est global à '
                                .'toutes les parties et vit dans le .env.'
                            ),
                        TextInput::make('settings.seuil_compactage_tokens')
                            ->label('Seuil de compactage (tokens)')
                            ->numeric()
                            ->minValue(0)
                            ->helperText(
                                'Au-delà, les tours résolus sont absorbés dans un résumé. '
                                .'C\'est ce qui empêche le coût d\'un tour d\'augmenter '
                                .'avec l\'âge de la campagne.'
                            ),
                        Select::make('settings.cache_ttl')
                            ->label('Durée du cache')
                            ->options([
                                'auto' => 'Automatique, court si les tours s\'enchaînent',
                                '5m' => '5 minutes',
                                '1h' => '1 heure',
                            ])
                            ->default('auto'),
                        Toggle::make('settings.bascule_modele_moins_cher')
                            ->label('Basculer sur un modèle moins cher près du plafond')
                            ->helperText(
                                'Éteint par défaut : changer de modèle change aussi le ton '
                                .'du récit en pleine séance.'
                            ),
                    ]),

                Section::make('Images')
                    ->description('Deux interrupteurs doivent être actifs : celui-ci et le global.')
                    ->columns(2)
                    ->collapsed()
                    ->schema([
                        Toggle::make('settings.images_enabled')
                            ->label('Illustrations activées pour cette partie')
                            ->helperText(
                                'Éteint, le module n\'ajoute pas un seul token au prompt, '
                                .'pas même la description du champ.'
                            ),
                        TextInput::make('settings.images_quota_seance')
                            ->label('Quota par séance')
                            ->numeric()
                            ->minValue(0),
                    ]),
            ]);
    }

    /**
     * Les modeles viennent du REGISTRE, jamais d'une liste en dur :
     * en activer un est un geste d'administration, pas un deploiement.
     *
     * @return array<string, string>
     */
    private static function modeles(AiUsage $usage): array
    {
        return AiModel::disponiblesPour($usage)
            ->mapWithKeys(fn (AiModel $m) => [$m->model_id => $m->label])
            ->all();
    }
}
