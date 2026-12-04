<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Enums\ImageStatus;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Le fil de la salle, par FENETRE de tours.
 *
 * Il se chargeait en entier, ou presque : deux cents messages, vingt jets,
 * vingt images, a chaque ouverture de la page. Au vingt-neuvieme tour
 * d'une vraie partie, cela fait arriver trois heures de recit dont on lit
 * le dernier quart, et la charge ne fera que grossir.
 *
 * On sert donc les DIX DERNIERS TOURS, et le navigateur demande les
 * precedents quand le joueur remonte. C'est l'ordre naturel de la lecture
 * : on arrive en bas, sur ce qui vient de se passer.
 *
 * Rien de tout cela ne touche la memoire du MJ, qui a ses propres bornes :
 * `ContextBuilder` lui sert les tours NON COMPACTES, et `MemoryCompactor`
 * resume le reste. Les deux fenetres n'ont ni la meme taille, ni la meme
 * raison d'etre, et il ne faut pas les confondre.
 */
class FilDeLaPartie
{
    /**
     * Assez pour couvrir ce dont on se souvient en jouant, et pour que
     * remonter d'un cran soit rare pendant une seance.
     */
    public const TOURS_PAR_PAGE = 10;

    /**
     * Une fenetre du fil.
     *
     * `avantTour` nul demande la plus recente. Sinon, les tours qui
     * precedent STRICTEMENT ce numero.
     *
     * @return array{
     *     messages: list<array<string, mixed>>,
     *     jets: list<array<string, mixed>>,
     *     images: list<array<string, mixed>>,
     *     premierTour: int|null,
     *     plusAncien: bool,
     * }
     */
    public function fenetre(Campaign $partie, User $utilisateur, ?int $avantTour = null): array
    {
        $numeros = $partie->turns()
            ->when($avantTour !== null, fn ($q) => $q->where('number', '<', $avantTour))
            ->orderByDesc('number')
            ->limit(self::TOURS_PAR_PAGE)
            ->pluck('number')
            ->all();

        $premier = $numeros === [] ? null : min($numeros);

        // Le plancher atteint, la fenetre ramasse aussi ce qui n'appartient
        // a AUCUN tour : la scene d'ouverture, ecrite avant le premier. Sans
        // cela, elle serait la seule chose de la partie qu'on ne pourrait
        // jamais relire.
        $plusRien = $premier === null
            || ! $partie->turns()->where('number', '<', $premier)->exists();

        $tours = $premier === null
            ? []
            : $partie->turns()->whereIn('number', $numeros)->pluck('id')->all();

        return [
            'messages' => $this->messages($partie, $utilisateur, $tours, $plusRien),
            'jets' => $this->jets($partie, $tours, $plusRien),
            'images' => $this->images($partie, $tours, $plusRien),
            'premierTour' => $premier,
            // Reste-t-il quelque chose au-dessus ? C'est ce qui decide si
            // le navigateur continue de demander en remontant.
            'plusAncien' => ! $plusRien,
        ];
    }

    /**
     * Restreint une requete a la fenetre de tours.
     *
     * @param  array<int, int>  $tours
     */
    private function borner(mixed $requete, array $tours, bool $avecHorsTour): mixed
    {
        return $requete->where(function ($q) use ($tours, $avecHorsTour): void {
            $q->whereIn('turn_id', $tours);

            if ($avecHorsTour) {
                $q->orWhereNull('turn_id');
            }
        });
    }

    /**
     * @param  array<int, int>  $tours
     * @return list<array<string, mixed>>
     */
    private function messages(
        Campaign $partie,
        User $utilisateur,
        array $tours,
        bool $avecHorsTour,
    ): array {
        return $this->borner(
            $partie->messages()
                ->visiblePar($utilisateur)
                // Le tour est charge EN ENTIER, sans liste de colonnes :
                // `MessagePolicy` lit son statut juste apres, et un modele
                // ampute faisait tomber la salle en 500.
                ->with(['user:id,name', 'character:id,name', 'turn']),
            $tours,
            $avecHorsTour,
        )
            ->orderBy('id')
            ->get()
            ->map(fn (Message $m) => [
                'id' => $m->id,
                'tour' => $m->turn?->number,
                'canal' => $m->channel->value,
                'auteur' => $m->user?->name ?? $m->author_type->libelle(),
                'auteurType' => $m->author_type->value,
                'personnage' => $m->character?->name,
                'contenu' => $m->content,
                // Le recit du MJ arrive deja decoupe : l'ecran met les
                // repliques en italique sans avoir a decider lui-meme ce
                // qui en est une.
                'segments' => $m->segments(),
                'horsFiction' => $m->estHorsFiction(),
                'date' => $m->created_at->format(DATE_RFC3339_EXTENDED),
                // Tant qu'on n'a pas valide, on peut se corriger.
                'modifiable' => $utilisateur->can('update', $m),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, int>  $tours
     * @return list<array<string, mixed>>
     */
    private function jets(Campaign $partie, array $tours, bool $avecHorsTour): array
    {
        return $this->borner(
            // Un jet cache n'existe pas pour la table tant que le MJ ne
            // l'a pas revele. Le filtre est sur la REQUETE : un jet secret
            // envoye au navigateur est deja perdu, quoi qu'en fasse
            // l'affichage ensuite.
            $partie->diceRolls()->visible()->with(['character:id,name', 'turn']),
            $tours,
            $avecHorsTour,
        )
            ->orderBy('id')
            ->get()
            // Meme forme que l'evenement `des.lances` : le fil doit
            // afficher de la meme facon un jet recu en direct et un jet
            // relu au rechargement de la page.
            ->map(fn ($j) => [
                'id' => $j->id,
                'tour' => $j->turn?->number,
                'expression' => $j->expression,
                'des' => array_merge(...array_column($j->results, 'resultats')),
                'modificateur' => $j->modifier,
                'total' => $j->total,
                'difficulte' => $j->difficulty,
                'reussi' => $j->estReussi(),
                'critique' => $j->critical_success,
                'echecCritique' => $j->critical_failure,
                'personnage' => $j->character?->name,
                'raison' => $j->reason,
                // Secret au moment du jet, montre depuis.
                'revele' => $j->secret,
                'date' => $j->created_at->format(DATE_RFC3339_EXTENDED),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, int>  $tours
     * @return list<array<string, mixed>>
     */
    private function images(Campaign $partie, array $tours, bool $avecHorsTour): array
    {
        return $this->borner(
            $partie->images()->where('status', ImageStatus::Generee)->with('turn'),
            $tours,
            $avecHorsTour,
        )
            ->orderBy('id')
            ->get()
            ->map(fn ($i) => [
                'id' => $i->id,
                'tourId' => $i->turn_id,
                'tour' => $i->turn?->number,
                'url' => Storage::disk(
                    config('jdr.images.disque', 'public'),
                )->url($i->path),
                'prompt' => $i->prompt,
                'date' => $i->created_at->format(DATE_RFC3339_EXTENDED),
            ])
            ->values()
            ->all();
    }
}
