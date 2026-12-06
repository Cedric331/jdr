<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\RegisteredUserController;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
            ],
            // L'etat de la porte publique : l'accueil et la connexion ne
            // proposent « Creer un compte » que si la route existe vraiment.
            'inscriptionOuverte' => fn () => RegisteredUserController::inscriptionOuverte(),
            // Messages d'une redirection : confirmation d'action, lien
            // d'invitation fraichement cree.
            'flash' => [
                'succes' => fn () => $request->session()->get('succes'),
                'erreur' => fn () => $request->session()->get('erreur'),
                'invitation' => fn () => $request->session()->get('invitation'),
            ],
        ];
    }
}
