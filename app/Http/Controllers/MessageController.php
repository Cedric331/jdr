<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\MessageChannel;
use App\Models\Campaign;
use App\Models\Message;
use App\Services\Jeu\MessageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MessageController extends Controller
{
    public function __construct(
        private readonly MessageService $messages,
    ) {}

    public function store(Request $request, Campaign $partie): RedirectResponse
    {
        $donnees = $request->validate([
            'contenu' => ['required', 'string', 'max:4000'],
            'canal' => ['required', 'string', 'in:public,prive_mj,hors_jeu'],
            'hors_fiction' => ['nullable', 'boolean'],
        ]);

        $canal = MessageChannel::from($donnees['canal']);

        // Le canal entre dans l'autorisation : une partie en brouillon
        // n'accepte que le hors-jeu.
        $this->authorize('create', [Message::class, $partie, $canal]);

        $this->messages->poster(
            campagne: $partie,
            auteur: Auth::user(),
            contenu: $donnees['contenu'],
            canal: $canal,
            // Une question de regles n'a de sens que sur le canal du MJ :
            // sur le hors-jeu elle n'atteindrait personne.
            horsFiction: $canal === MessageChannel::PriveMj
                && (bool) ($donnees['hors_fiction'] ?? false),
        );

        return back();
    }

    public function destroy(Campaign $partie, Message $message): RedirectResponse
    {
        $this->authorize('hide', $message);

        $message->update(['hidden_at' => now()]);

        return back();
    }
}
