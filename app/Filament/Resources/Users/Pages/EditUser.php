<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->label('Supprimer le compte')
                ->modalDescription(
                    'Ses parties, ses personnages et ses messages restent : '
                    .'ce sont ceux de la table, pas les siens seuls. Il ne '
                    .'pourra simplement plus se connecter.'
                )
                // Se supprimer soi-meme ferme la porte derriere soi, et il
                // n'y a pas d'inscription pour la rouvrir.
                ->visible(fn (): bool => $this->record->getKey() !== Auth::id()),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // Meme raison qu'a la creation : `is_admin` n'est pas remplissable,
        // un `update()` ordinaire l'ignorerait sans rien dire.
        $champs = [
            'name' => $data['name'],
            'email' => $data['email'],
        ];

        if (array_key_exists('is_admin', $data)) {
            $champs['is_admin'] = (bool) $data['is_admin'];
        }

        // Un champ laisse vide veut dire « n'y touche pas ».
        if (filled($data['password'] ?? null)) {
            $champs['password'] = $data['password'];
        }

        // On ne se retire pas ses propres droits : il faudrait un autre
        // administrateur pour les rendre, et il n'y en a peut-etre aucun.
        if ($record->getKey() === Auth::id()) {
            unset($champs['is_admin']);
        }

        $record->forceFill($champs)->save();

        return $record;
    }
}
