<?php

declare(strict_types=1);

namespace App\Filament\Resources\Characters\Schemas;

use App\Enums\CharacterKind;
use App\Enums\CharacterStatus;
use App\Enums\SheetStatus;
use App\Services\Rules\SheetSchema;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Edition d'une fiche par l'hote.
 *
 * La fiche est un JSON : la montrer dans un champ texte reviendrait a
 * demander a quelqu'un de corriger des accolades. Chaque valeur a donc son
 * champ, avec les bornes des regles — et les valeurs DERIVEES (PV maximum,
 * Defense) sont affichees mais non modifiables : elles decoulent des
 * caracteristiques, les saisir a part creerait deux verites.
 */
class CharacterForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identite')
                    ->columns(2)
                    ->schema([
                        Select::make('campaign_id')
                            ->label('Partie')
                            ->relationship('campaign', 'title')
                            ->searchable()
                            ->required(),
                        Select::make('user_id')
                            ->label('Joueur')
                            ->relationship('user', 'name')
                            ->searchable()
                            ->helperText('Vide pour un PNJ.'),
                        TextInput::make('name')
                            ->label('Nom')
                            ->required(),
                        Select::make('kind')
                            ->label('Type')
                            ->options(CharacterKind::class)
                            ->default(CharacterKind::Pj)
                            ->required(),
                        TextInput::make('sheet.peuple')->label('Peuple'),
                        TextInput::make('sheet.origine')->label('Origine'),
                        TextInput::make('sheet.role')->label('Rôle'),
                        TextInput::make('sheet.statut')->label('Statut social'),
                    ]),

                Section::make('Caractéristiques')
                    ->description('Entre 1 et 20, bonus de peuple compris.')
                    ->columns(3)
                    ->schema(array_map(
                        fn (string $carac) => TextInput::make("sheet.caracteristiques.{$carac}")
                            ->label(ucfirst($carac))
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(20)
                            ->required(),
                        SheetSchema::CARACTERISTIQUES,
                    )),

                Section::make('État')
                    ->columns(3)
                    ->schema([
                        TextInput::make('sheet.pv.actuels')
                            ->label('PV actuels')
                            ->numeric()
                            ->minValue(0)
                            ->required()
                            ->helperText('À 0, le personnage est mort — définitivement.'),
                        TextInput::make('sheet.pv.max')
                            ->label('PV maximum')
                            ->numeric()
                            ->disabled()
                            ->dehydrated()
                            ->helperText('10 + Endurance.'),
                        TextInput::make('sheet.defense')
                            ->label('Défense')
                            ->numeric()
                            ->disabled()
                            ->dehydrated()
                            ->helperText('12 + Dextérité + bouclier.'),
                        TextInput::make('sheet.niveau')->label('Niveau')->numeric()->minValue(1),
                        TextInput::make('sheet.xp')->label('XP')->numeric()->minValue(0),
                        TextInput::make('sheet.argent_pa')
                            ->label('Argent (pa)')
                            ->numeric()
                            ->minValue(0),
                        Select::make('status')
                            ->label('Statut')
                            ->options(CharacterStatus::class)
                            ->default(CharacterStatus::Vivant)
                            ->required(),
                        Select::make('sheet_status')
                            ->label('État de la fiche')
                            ->options(SheetStatus::class)
                            ->default(SheetStatus::Prete)
                            ->required(),
                        TextInput::make('version')
                            ->label('Version')
                            ->numeric()
                            ->disabled()
                            ->helperText('Incrémentée à chaque modification.'),
                    ]),

                Section::make('Inventaire, états et séquelles')
                    ->collapsed()
                    ->schema([
                        Repeater::make('sheet.inventaire')
                            ->label('Inventaire')
                            ->columns(4)
                            ->schema([
                                TextInput::make('nom')->required(),
                                TextInput::make('degats')->label('Dégâts'),
                                TextInput::make('protection')->numeric(),
                                TextInput::make('solidite')->label('Solidité')->numeric(),
                                TextInput::make('quantite')->label('Quantité')->numeric(),
                            ])
                            ->itemLabel(fn (array $state): ?string => $state['nom'] ?? null)
                            ->collapsed(),
                        KeyValue::make('sheet.etats')
                            ->label('États')
                            ->keyLabel('Effet')
                            ->valueLabel('Détail'),
                        KeyValue::make('sheet.sequelles')
                            ->label('Séquelles')
                            ->keyLabel('Séquelle')
                            ->valueLabel('Effet')
                            ->helperText('Les séquelles sont permanentes (règles, section 5).'),
                    ]),

                Section::make('Création et illustrations')
                    ->collapsed()
                    ->columns(2)
                    ->schema([
                        Textarea::make('creation_brief')
                            ->label('Description écrite par le joueur')
                            ->disabled()
                            ->columnSpanFull(),
                        Textarea::make('appearance')
                            ->label('Apparence (anglais)')
                            ->helperText('Sert à garder les illustrations cohérentes.')
                            ->columnSpanFull(),
                        TextInput::make('compact_line')
                            ->label('Ligne d\'état')
                            ->disabled()
                            ->helperText(
                                'Recalculée à chaque modification. Elle part dans le prompt '
                                .'à CHAQUE tour, en plein tarif.'
                            )
                            ->columnSpanFull(),
                        Toggle::make('sheet.resume_verrouille')
                            ->label('Ne pas laisser le MJ réécrire le résumé')
                            ->default(false),
                    ]),
            ]);
    }
}
