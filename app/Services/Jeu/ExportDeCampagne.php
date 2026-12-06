<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Models\Campaign;
use App\Models\Message;
use App\Models\User;

/**
 * Tout ce qu'un joueur peut emporter d'une partie, en un seul fichier.
 *
 * La page de confidentialite promet la portabilite « sur demande ecrite » :
 * ce service tient la promesse sans que personne n'ecrive a personne, et
 * c'est lui que le courriel de corbeille pointe, « telechargez vos donnees
 * avant la suppression ».
 *
 * Il exporte CE QUE CE JOUEUR PEUT LIRE, rien de plus : les memes scopes
 * que le fil de la salle. Les messages prives des autres, les jets encore
 * caches et les carnets des autres n'entrent pas plus dans un export que
 * dans un ecran.
 */
class ExportDeCampagne
{
    /**
     * @return array<string, mixed>
     */
    public function pour(Campaign $partie, User $joueur): array
    {
        return [
            'exporte_le' => now()->toDateTimeString(),
            'joueur' => $joueur->name,
            'partie' => [
                'titre' => $partie->title,
                'regles' => $partie->ruleset->nomComplet(),
                'statut' => $partie->status->libelle(),
                'creee_le' => $partie->created_at?->toDateString(),
                'derniere_seance' => $partie->last_played_at?->toDateString(),
            ],
            'personnages' => $partie->characters()
                ->where('user_id', $joueur->id)
                ->orderBy('id')
                ->get()
                ->map(fn ($p) => [
                    'nom' => $p->name,
                    'statut' => $p->status->value,
                    'fiche' => $p->ficheAffichee(),
                    'reponses_de_creation' => $p->creation_answers,
                ])
                ->all(),
            'recit' => $partie->messages()
                ->visiblePar($joueur)
                ->with(['user:id,name', 'character:id,name', 'turn:id,number'])
                ->orderBy('id')
                ->get()
                ->map(fn (Message $m) => [
                    'tour' => $m->turn?->number,
                    'canal' => $m->channel->value,
                    'auteur' => $m->user?->name ?? $m->author_type->libelle(),
                    'personnage' => $m->character?->name,
                    'contenu' => $m->content,
                    'date' => $m->created_at?->toDateTimeString(),
                ])
                ->all(),
            // Un jet cache reste cache, meme dans un export : le filtre est
            // sur la requete, comme pour le fil.
            'jets' => $partie->diceRolls()
                ->visible()
                ->with(['character:id,name', 'turn:id,number'])
                ->orderBy('id')
                ->get()
                ->map(fn ($j) => [
                    'tour' => $j->turn?->number,
                    'expression' => $j->expression,
                    'total' => $j->total,
                    'difficulte' => $j->difficulty,
                    'personnage' => $j->character?->name,
                    'raison' => $j->reason,
                    'date' => $j->created_at?->toDateTimeString(),
                ])
                ->all(),
            'journal' => $partie->journalEntries()
                ->orderBy('id')
                ->get()
                ->map(fn ($e) => [
                    'type' => $e->type->value,
                    'titre' => $e->title,
                    'contenu' => $e->content,
                    'date_de_jeu' => $e->dateDeJeu(),
                ])
                ->all(),
            'compagnons' => $partie->companions()
                ->with('character:id,name')
                ->orderBy('id')
                ->get()
                ->map(fn ($c) => [
                    'nom' => $c->name,
                    'genre' => $c->kind,
                    'proprietaire' => $c->character?->name,
                    'loyaute' => $c->loyalty->libelle(),
                ])
                ->all(),
            // Le carnet de CELUI qui exporte. Il n'existe aucun chemin vers
            // celui d'un autre, pas meme ici.
            'carnet' => (string) $partie->playerNotes()
                ->where('user_id', $joueur->id)
                ->value('content'),
            'chronique' => $this->entreeDeChronique($partie, $joueur),
            'recapitulatif' => $partie->reglage('recap_seance'),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function entreeDeChronique(Campaign $partie, User $joueur): ?array
    {
        $entree = app(ChroniqueService::class)->entreeDe($partie, $joueur);

        if ($entree === null) {
            return null;
        }

        return [
            'nom' => $entree->name,
            'faits' => $entree->acts,
            'changements' => $entree->world_changes,
            'destin' => $entree->fate->libelle(),
            'publiee' => $entree->published,
        ];
    }
}
