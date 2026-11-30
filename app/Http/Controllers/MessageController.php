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

    /**
     * Corriger son propre message, tant que le tour n'est pas valide.
     *
     * Le MJ n'a pas encore lu ce tour : rien de ce qui est ecrit ici n'a
     * encore servi a construire quoi que ce soit.
     */
    public function update(Request $request, Campaign $partie, Message $message): RedirectResponse
    {
        $this->authorize('update', $message);

        abort_unless($message->campaign_id === $partie->id, 404);

        $donnees = $request->validate([
            'contenu' => ['required', 'string', 'max:4000'],
        ]);

        $this->messages->corriger($message, $donnees['contenu']);

        return back();
    }

    /**
     * Retirer son propre message, aux memes conditions.
     *
     * Une suppression franche, et non un masquage : ce message n'a jamais
     * ete lu par le MJ ni par le reste de la table au moment ou le tour se
     * resoudra. Il n'y a pas d'histoire a preserver.
     */
    public function destroy(Campaign $partie, Message $message): RedirectResponse
    {
        abort_unless($message->campaign_id === $partie->id, 404);

        // L'hote masque n'importe quel message ; un joueur retire le sien
        // tant qu'il n'a pas valide.
        if (Auth::user()->can('update', $message)) {
            $this->messages->retirer($message);

            return back();
        }

        $this->authorize('hide', $message);

        $message->update(['hidden_at' => now()]);

        return back();
    }
}
