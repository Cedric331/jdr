<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Enums\ImageStatus;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\Scene;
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
     *     dernierTour: int|null,
     *     plusAncien: bool,
     *     plusRecent: bool,
     * }
     */
    public function fenetre(
        Campaign $partie,
        User $utilisateur,
        ?int $avantTour = null,
        ?int $autourTour = null,
        ?int $apresTour = null,
    ): array {
        $numeros = $partie->turns()
            ->when($avantTour !== null, fn ($q) => $q->where('number', '<', $avantTour))
            // `autourTour` ouvre la fenetre QUI CONTIENT ce tour, pour le
            // sommaire : on saute au tour 12 d'une partie qui en compte
            // cent sans remonter les quatre-vingt-huit autres.
            ->when($autourTour !== null, fn ($q) => $q->where('number', '<=', $autourTour))
            ->when($apresTour !== null, fn ($q) => $q->where('number', '>', $apresTour))
            // Vers l'avant, on prend les dix tours les plus PROCHES, donc
            // on trie a l'endroit : trie a l'envers, la limite ramenerait
            // les dix derniers de la partie et sauterait tout l'entre-deux.
            ->orderBy('number', $apresTour !== null ? 'asc' : 'desc')
            ->limit(self::TOURS_PAR_PAGE)
            ->pluck('number')
            ->all();

        $premier = $numeros === [] ? null : min($numeros);
        $dernier = $numeros === [] ? null : max($numeros);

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
            'dernierTour' => $dernier,
            // Reste-t-il quelque chose au-dessus ? C'est ce qui decide si
            // le navigateur continue de demander en remontant.
            'plusAncien' => ! $plusRien,
            // Et AU-DESSOUS. Sans cette borne, un saut du sommaire laissait
            // le lecteur enferme : la fenetre s'arretait au tour vise, qui
            // devenait le dernier de la partie pour tout ce que le fil
            // pouvait en savoir, et redescendre ne menait nulle part.
            'plusRecent' => $dernier !== null
                && $partie->turns()->where('number', '>', $dernier)->exists(),
        ];
    }

    /**
     * LE SOMMAIRE de toute la partie, scene par scene.
     *
     * La table des tours ne liste que ce que le fil contient, donc les dix
     * derniers : au tour cent, elle ne menait pas au tour douze. Le
     * sommaire, lui, connait tout, et ne coute qu'une requete de numeros.
     *
     * Aucun texte : des numeros et des titres de scene. Mille tours tiennent
     * ainsi dans quelques kilooctets, la ou leur contenu tiendrait des
     * megaoctets.
     *
     * @return list<array{numero: int, titre: string|null, tours: list<int>}>
     */
    public function sommaire(Campaign $partie): array
    {
        $tours = $partie->turns()
            ->orderBy('number')
            ->get(['number', 'scene_id'])
            ->groupBy('scene_id');

        return $partie->scenes()
            ->orderBy('number')
            ->get(['id', 'number', 'title'])
            ->map(fn (Scene $scene): array => [
                'numero' => $scene->number,
                'titre' => $scene->title,
                'tours' => ($tours[$scene->id] ?? collect())
                    ->pluck('number')
                    ->values()
                    ->all(),
            ])
            // Une scene sans tour n'a rien ou aller : la scene qui vient de
            // s'ouvrir, par exemple, avant le premier tour.
            ->filter(fn (array $s): bool => $s['tours'] !== [])
            ->values()
            ->all();
    }

    /**
     * Chercher dans le fil : « comment s'appelait le forgeron, deja ? »
     *
     * Le MJ a sa recherche FULLTEXT dans le journal ; les joueurs n'avaient
     * que le sommaire et leur memoire. On cherche ici dans ce que CE joueur
     * peut lire, memes scopes que le fil, et chaque resultat porte son
     * numero de tour : le sommaire sait deja y sauter.
     *
     * Un LIKE borne a la partie suffit : quelques milliers de lignes au
     * pire, et l'index de campagne fait le gros du tri.
     *
     * @return list<array{tour: int|null, auteur: string, personnage: string|null, extrait: string}>
     */
    public function rechercher(Campaign $partie, User $utilisateur, string $terme): array
    {
        $terme = trim($terme);

        if (mb_strlen($terme) < 2) {
            return [];
        }

        return $partie->messages()
            ->visiblePar($utilisateur)
            ->where('content', 'like', '%'.addcslashes($terme, '%_\\').'%')
            ->with(['user:id,name', 'character:id,name', 'turn:id,number'])
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (Message $m) => [
                'tour' => $m->turn?->number,
                'auteur' => $m->user?->name ?? $m->author_type->libelle(),
                'personnage' => $m->character?->name,
                'extrait' => $this->extrait($m->content, $terme),
            ])
            ->values()
            ->all();
    }

    /**
     * L'extrait autour de la premiere occurrence : assez pour se situer,
     * jamais le message entier, une narration fait plusieurs paragraphes.
     */
    private function extrait(string $texte, string $terme): string
    {
        $texte = trim((string) preg_replace('/\s+/', ' ', $texte));
        $position = mb_stripos($texte, $terme) ?: 0;

        $debut = max(0, $position - 40);
        $morceau = mb_substr($texte, $debut, 150);

        return ($debut > 0 ? '… ' : '').$morceau
            .($debut + 150 < mb_strlen($texte) ? ' …' : '');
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
                // Le retrait est plus etroit : son message PRIVE au MJ
                // seulement, un public est deja parti a toute la table.
                'retirable' => $utilisateur->can('delete', $m),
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
