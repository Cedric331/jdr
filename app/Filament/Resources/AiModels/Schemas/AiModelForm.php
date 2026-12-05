<?php

namespace App\Filament\Resources\AiModels\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class AiModelForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('provider')
                    ->required(),
                TextInput::make('model_id')
                    ->required(),
                TextInput::make('label')
                    ->required(),
                TextInput::make('usages')
                    ->required(),
                TextInput::make('defaut_pour'),
                Toggle::make('actif')
                    ->required(),
                TextInput::make('ordre')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('context_window')
                    ->numeric(),
                TextInput::make('max_output_default')
                    ->required()
                    ->numeric()
                    ->default(900),
                TextInput::make('min_cacheable_tokens')
                    ->required()
                    ->numeric()
                    ->default(1024),
                Toggle::make('supporte_cache')
                    ->required(),
                Toggle::make('reflexion_active_par_defaut')
                    ->required(),
                Toggle::make('supporte_reflexion')
                    ->required(),
                Toggle::make('supporte_temperature')
                    ->required(),
                Toggle::make('supporte_effort')
                    ->label('Comprend le parametre effort')
                    ->helperText('Haiku 4.5 le rejette par une erreur 400 : eteindre pour ces modeles.')
                    ->required(),
                Select::make('effort')
                    ->label('Effort de reflexion du modele')
                    ->options([
                        'low' => 'low',
                        'medium' => 'medium',
                        'high' => 'high',
                    ])
                    ->placeholder('Reglage global (AI_EFFORT)')
                    ->helperText('Vide, le modele suit le reglage global. Medium pour Haiku 5.5 : '
                        .'a high, il met 36 s par tour a trop refléchir.'),
                Toggle::make('supporte_tool_choice')
                    ->label('Comprend tool_choice force')
                    ->helperText('La generation 5.5 le rejette par une erreur 400 : eteindre pour '
                        .'ces modeles, leur discipline de cloture passe par le filet de relance.')
                    ->required(),
                TextInput::make('allers_retours_max')
                    ->label('Allers-retours maximum par tour')
                    ->numeric()
                    ->minValue(2)
                    ->maxValue(8)
                    ->helperText('Chaque aller-retour relit tout le prefixe en cache. 5 suffit '
                        .'aux modeles prescriptifs, 8 laisse Opus consulter a sa guise.'),
                Toggle::make('prompt_prescriptif')
                    ->label('Prompt prescriptif')
                    ->helperText('Ajoute les regles de discipline imperatives au bloc systeme. '
                        .'Pour les modeles sous Opus, qui ratent les nuances.')
                    ->required(),
                Toggle::make('cloture_allegee')
                    ->label('Cloture allegee')
                    ->helperText('Retire du schema de cloturer_tour les sections complexes '
                        .'(menaces, compagnons, jets reveles, plan tactique). Pour Haiku.')
                    ->required(),
                Textarea::make('notes')
                    ->columnSpanFull(),
            ]);
    }
}
