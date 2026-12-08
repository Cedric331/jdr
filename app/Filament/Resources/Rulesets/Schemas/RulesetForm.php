<?php

declare(strict_types=1);

namespace App\Filament\Resources\Rulesets\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

/**
 * Une version de regles se LIT, elle ne se reecrit pas.
 *
 * Tout le projet repose sur un invariant : un import cree une version et
 * n'en modifie jamais une. Une partie epingle la sienne et n'est donc
 * jamais perturbee au milieu d'une seance.
 *
 * Ce formulaire etait reste l'echafaudage par defaut, et permettait
 * exactement ce que l'invariant interdit : reecrire le `core_prompt` d'une
 * version deja jouee. Les parties accrochees a cette version auraient
 * change de regles en silence, et leur prefixe cache aurait saute au tour
 * suivant sans que personne ne sache pourquoi.
 *
 * Tous les champs sont donc en lecture seule. Pour faire evoluer les
 * regles, il y a l'import, qui cree la version suivante.
 */
class RulesetForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->disabled()
            ->components([
                TextInput::make('label')
                    ->label('Système'),
                TextInput::make('slug')
                    ->label('Identifiant'),
                TextInput::make('version')
                    ->label('Version')
                    ->numeric(),
                TextInput::make('core_prompt_tokens')
                    ->label('Poids du prompt condensé')
                    ->numeric()
                    ->helperText('Payé à chaque tour de chaque partie accrochée à cette version.'),
                Textarea::make('core_prompt')
                    ->label('Règles condensées')
                    ->rows(20)
                    ->columnSpanFull(),
                TextInput::make('source_path')
                    ->label('Fichier source'),
                DateTimePicker::make('published_at')
                    ->label('Publiée le')
                    ->helperText('Se change depuis la liste, par « Publier » ou « Dépublier ».'),
                DateTimePicker::make('reserved_at')
                    ->label('Réservée à l\'administration le')
                    ->helperText('Se change depuis la liste. Réservée, la version n\'est proposée qu\'aux comptes administrateurs.'),
            ]);
    }
}
