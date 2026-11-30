<?php

declare(strict_types=1);

namespace App\Filament\Resources\ChronicleEntries\Schemas;

use App\Enums\ChronicleFate;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

/**
 * La Chronique du monde (regles, section 12).
 *
 * La seule table qui franchit la frontiere d'une partie : ce qu'un ancien
 * personnage a fait reste vrai pour les suivants. Une entree est creee en
 * BROUILLON a la mort d'un PJ — les regles demandent l'accord du joueur
 * avant d'inscrire quoi que ce soit, d'ou la publication explicite.
 *
 * Elle est injectee tres condensee dans le `world_prompt` a la CREATION
 * d'une partie, et nulle part ailleurs : zero token par tour. C'est la
 * raison pour laquelle chaque champ doit rester court.
 */
class ChronicleEntryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nom')
                    ->required(),
                Select::make('fate')
                    ->label('Destin')
                    ->options(ChronicleFate::class)
                    ->required(),
                TextInput::make('people')->label('Peuple'),
                TextInput::make('era')->label('Époque'),
                TextInput::make('rank')->label('Rang atteint'),
                Select::make('campaign_id')
                    ->label('Partie d\'origine')
                    ->relationship('campaign', 'title')
                    ->searchable(),
                Textarea::make('acts')
                    ->label('Ce qu\'il a fait')
                    ->rows(4)
                    ->required()
                    ->maxLength(500)
                    ->columnSpanFull()
                    ->helperText('Deux ou trois lignes. Ce texte sera condensé en une ligne.'),
                Textarea::make('world_changes')
                    ->label('Ce qui a changé dans le monde')
                    ->rows(3)
                    ->maxLength(500)
                    ->columnSpanFull()
                    ->helperText('Un pont détruit, une alliance nouée, un roi mort.'),
                Toggle::make('published')
                    ->label('Publiée')
                    ->helperText(
                        'Tant qu\'elle ne l\'est pas, l\'entrée n\'entre dans aucune '
                        .'nouvelle partie. Les règles demandent l\'accord du joueur.'
                    ),
            ]);
    }
}
