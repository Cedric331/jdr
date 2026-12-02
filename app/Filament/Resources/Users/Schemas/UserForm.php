<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

/**
 * Creer un compte depuis l'administration.
 *
 * L'inscription publique est fermee : on n'entre que par un lien
 * d'invitation, et une invitation se fabrique depuis une partie. Il restait
 * donc un trou : impossible de donner acces au site a quelqu'un qui n'est
 * invite nulle part, alors que c'est exactement ce qu'il faut pour lui
 * laisser CREER sa propre partie.
 *
 * Deux champs n'apparaissent pas ici, et c'est voulu. `email_verified_at`
 * est pose par le serveur : un compte ouvert par un administrateur n'a
 * personne a qui prouver son adresse. Et le mot de passe n'est jamais
 * reaffiche, pas meme masque, parce qu'il n'est pas lisible en base.
 */
class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nom affiché')
                    ->helperText('Celui que la table verra.')
                    ->required()
                    ->maxLength(255),

                TextInput::make('email')
                    ->label('Adresse de connexion')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),

                TextInput::make('password')
                    ->label('Mot de passe')
                    ->password()
                    ->revealable()
                    ->rule(Password::default())
                    // Obligatoire a la creation, facultatif ensuite : un
                    // champ vide en modification veut dire « n'y touche
                    // pas », sinon ouvrir une fiche pour corriger un nom
                    // effacerait le mot de passe.
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->helperText(fn (string $operation): string => $operation === 'create'
                        ? 'À transmettre à la personne, qui pourra le changer ensuite.'
                        : 'Laissez vide pour conserver le mot de passe actuel.')
                    ->dehydrated(fn (?string $state): bool => filled($state)),

                Toggle::make('is_admin')
                    ->label('Administrateur')
                    ->helperText(
                        'Donne accès à cette administration : appels à l\'IA, '
                        .'tarifs, fiches, journal. À n\'accorder qu\'à quelqu\'un '
                        .'qui doit vraiment voir les coulisses.'
                    )
                    ->default(false),
            ]);
    }
}
