<?php

declare(strict_types=1);

namespace App\Filament\Resources\Characters\Schemas;

use App\Enums\CharacterKind;
use App\Enums\CharacterStatus;
use App\Enums\SheetStatus;
use App\Models\Character;
use App\Systemes\Registre;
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
 * champ, avec les bornes des regles, et les valeurs DERIVEES (PV maximum,
 * Defense) sont affichees mais non modifiables : elles decoulent des
 * caracteristiques, les saisir a part creerait deux verites.
 */
class CharacterForm
{
    /**
     * Les caracteristiques du jeu auquel cette fiche appartient.
     *
     * Un personnage sans partie chargee n'existe qu'a la creation depuis
     * l'administration : on retombe alors sur le systeme par defaut, le
     * temps que la partie soit choisie.
     *
     * @return array<int, string>
     */
    private static function caracteristiques(?Character $personnage): array
    {
        return app(Registre::class)->pour(self::systeme($personnage))->caracteristiques();
    }

    /**
     * Le jeu auquel appartient cette fiche.
     *
     * Un personnage sans partie chargee n'existe qu'a la creation depuis
     * l'administration : on retombe alors sur le systeme par defaut, le
     * temps que la partie soit choisie.
     */
    private static function systeme(?Character $personnage): string
    {
        return $personnage?->campaign?->ruleset?->systeme
            ?? (string) config('jdr.systeme_par_defaut', 'terre-du-milieu');
    }

    /**
     * Un champ propre a la Terre du Milieu.
     *
     * Les presenter sur une fiche de D&D ne les casserait pas, mais ce
     * serait pire : l'administrateur verrait « Peuple » et « Défense »
     * vides sur un nain guerrier, et croirait a une fiche incomplete. Ce
     * que le jeu n'a pas, le formulaire ne le demande pas.
     */
    private static function propreALaTerreDuMilieu(mixed $champ): mixed
    {
        return $champ->visible(
            fn (?Character $record): bool => self::systeme($record) === 'terre-du-milieu',
        );
    }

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
                        self::propreALaTerreDuMilieu(TextInput::make('sheet.peuple')->label('Peuple')),
                        self::propreALaTerreDuMilieu(TextInput::make('sheet.origine')->label('Origine')),
                        self::propreALaTerreDuMilieu(TextInput::make('sheet.role')->label('Rôle')),
                        self::propreALaTerreDuMilieu(TextInput::make('sheet.statut')->label('Statut social')),
                    ]),

                Section::make('Caractéristiques')
                    // « bonus compris », sans nommer le peuple ni la race :
                    // cette phrase s'affiche pour les DEUX jeux.
                    ->description('Entre 1 et 20, bonus compris.')
                    ->columns(3)
                    // Les caracteristiques dependent du JEU, et une fiche
                    // appartient a une partie : le formulaire les demande au
                    // systeme de cette partie plutot que de les ecrire ici,
                    // ou un second jeu afficherait les six de Tolkien.
                    ->schema(fn (?Character $record): array => array_map(
                        fn (string $carac) => TextInput::make("sheet.caracteristiques.{$carac}")
                            ->label(ucfirst($carac))
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(20)
                            ->required(),
                        self::caracteristiques($record),
                    )),

                Section::make('État')
                    ->columns(3)
                    ->schema([
                        TextInput::make('sheet.pv.actuels')
                            ->label('PV actuels')
                            ->numeric()
                            ->minValue(0)
                            ->required()
                            // Ce qui arrive a zero depend du jeu : la Terre
                            // du Milieu tue, D&D rend inconscient. Le
                            // serveur tranche a l'enregistrement.
                            ->helperText('Ce qui arrive à 0 dépend du jeu.'),
                        TextInput::make('sheet.pv.max')
                            ->label('PV maximum')
                            ->numeric()
                            ->disabled()
                            ->dehydrated()
                            // La formule depend du jeu : le serveur la
                            // recalcule a l'enregistrement, et l'annoncer
                            // ici risquerait de dire celle d'un autre.
                            ->helperText('Recalculé par les règles du jeu.'),
                        self::propreALaTerreDuMilieu(
                            TextInput::make('sheet.defense')
                                ->label('Défense')
                                ->numeric()
                                ->disabled()
                                ->dehydrated()
                                ->helperText('12 + Dextérité + bouclier.')
                        ),
                        TextInput::make('sheet.niveau')->label('Niveau')->numeric()->minValue(1),
                        TextInput::make('sheet.xp')->label('XP')->numeric()->minValue(0),
                        self::propreALaTerreDuMilieu(
                            TextInput::make('sheet.argent_pa')
                                ->label('Argent (pa)')
                                ->numeric()
                                ->minValue(0)
                        ),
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
