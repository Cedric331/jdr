<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Un compte ouvert par l'administration.
 *
 * `is_admin` et `email_verified_at` ne sont PAS remplissables sur le
 * modele, et c'est deliberе : aucun formulaire public ne doit pouvoir se
 * donner les droits. Un `create()` ordinaire les laisserait donc tomber EN
 * SILENCE, et le compte naitrait sans pouvoir se connecter. D'ou le
 * `forceFill`, exactement comme `jdr:creer-admin`.
 */
class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $utilisateur = new User;

        $utilisateur->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'is_admin' => (bool) ($data['is_admin'] ?? false),
            // Personne a qui prouver son adresse : c'est un administrateur
            // qui ouvre ce compte, pas un inconnu qui s'inscrit.
            'email_verified_at' => now(),
        ])->save();

        return $utilisateur;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
