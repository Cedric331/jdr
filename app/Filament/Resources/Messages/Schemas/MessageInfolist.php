<?php

declare(strict_types=1);

namespace App\Filament\Resources\Messages\Schemas;

use App\Enums\AuthorType;
use App\Enums\MessageChannel;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

/**
 * Lire un message en entier, sans pouvoir le reecrire.
 */
class MessageInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('campaign.title')->label('Partie'),
                TextEntry::make('turn.number')->label('Tour')->placeholder(' '),
                TextEntry::make('author_type')
                    ->label('Auteur')
                    ->badge()
                    ->formatStateUsing(fn (AuthorType $state) => $state->libelle()),
                TextEntry::make('user.name')->label('Joueur')->placeholder(' '),
                TextEntry::make('character.name')->label('Personnage')->placeholder(' '),
                TextEntry::make('channel')
                    ->label('Canal')
                    ->badge()
                    ->formatStateUsing(fn (MessageChannel $state) => $state->libelle())
                    ->helperText(fn (MessageChannel $state) => $state->estEnvoyeAIa()
                        ? 'Ce canal est envoyé au MJ.'
                        : 'Ce canal n\'est jamais envoyé au MJ.'),
                TextEntry::make('created_at')->label('Envoyé')->dateTime('d/m/Y H:i:s'),
                TextEntry::make('hidden_at')->label('Masqué')->dateTime('d/m/Y H:i')->placeholder(' '),
                TextEntry::make('content')
                    ->label('Contenu')
                    ->prose()
                    ->columnSpanFull(),
            ]);
    }
}
