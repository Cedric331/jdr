<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Models\Campaign;
use App\Models\User;

/**
 * Qui veut recevoir quoi.
 *
 * Douze courriels sortent du jeu, et aucun ne se coupait. Deux etages,
 * comme les images et la voix : le COMPTE donne la regle generale, la
 * TABLE l'affine. Il suffit qu'un seul dise non pour que rien ne parte,
 * et l'absence de reglage vaut OUI : rejoindre une partie ne doit
 * demander aucun geste pour etre prevenu de ce qui s'y passe.
 *
 * Ce service est le SEUL point qui tranche. L'ecran du compte, celui du
 * registre et les cinq endroits qui postent passent tous par lui, sinon
 * l'un promettrait ce que l'autre refuse.
 */
class PreferencesDeNotification
{
    /**
     * Les familles, et ce qu'elles couvrent. Quatre, pas douze : un
     * joueur regle une intention, pas un courriel.
     *
     * @var array<string, array{libelle: string, aide: string}>
     */
    public const FAMILLES = [
        'lancement' => [
            'libelle' => 'Le récit commence',
            'aide' => 'Quand l\'hôte lance la partie et que la scène d\'ouverture est écrite.',
        ],
        'relance' => [
            'libelle' => 'La table vous attend',
            'aide' => 'Quand un tour reste ouvert depuis un jour et qu\'on attend votre action.',
        ],
        'fin' => [
            'libelle' => 'L\'histoire est close',
            'aide' => 'Quand l\'épilogue est écrit, avec le livre de la campagne.',
        ],
        'table' => [
            'libelle' => 'Les mouvements de la table',
            'aide' => 'Une arrivée à la table, ou l\'hospitalité qui vous est confiée.',
        ],
    ];

    /**
     * Ce qui ne se coupe pas, et pourquoi, dit a l'ecran plutot que tu.
     *
     * Un reglage qui cacherait ces deux-la ferait croire qu'on peut tout
     * eteindre, et c'est faux : l'un protege le compte, l'autre est le
     * seul avertissement avant une perte de donnees.
     *
     * @var list<string>
     */
    public const INCOMPRESSIBLES = [
        'Les courriels qui protègent votre compte : mot de passe oublié, mot de passe modifié.',
        'L\'avertissement avant la suppression d\'une partie, et son annulation : c\'est le seul délai pour emporter vos données.',
    ];

    /**
     * Les choix du compte, completes de ce qui n'a jamais ete decide.
     *
     * @return array<string, bool>
     */
    public function pourLeCompte(User $joueur): array
    {
        return $this->completer($joueur->notifications);
    }

    /**
     * Les choix pour une table. Sans reglage propre, elle suit le compte.
     *
     * @return array<string, bool>
     */
    public function pourLaPartie(User $joueur, Campaign $partie): array
    {
        // Le registre charge ses parties PAR la relation : le pivot est
        // deja la. Le relire ferait une requete par carte, pour une
        // valeur qu'on tient.
        $pivot = $partie->pivot?->user_id === $joueur->id
            ? $partie->pivot->notifications
            : $partie->members()->whereKey($joueur->id)->first()?->pivot?->notifications;

        return $this->completer(is_string($pivot) ? json_decode($pivot, true) : $pivot);
    }

    /**
     * Ce joueur veut-il ce courriel, pour cette table ?
     *
     * Les deux etages doivent dire oui. Un membre qui n'en est plus un
     * ne recoit rien : la relation est la source, pas l'intention.
     */
    public function veut(User $joueur, string $famille, ?Campaign $partie = null): bool
    {
        if (! array_key_exists($famille, self::FAMILLES)) {
            // Une famille inconnue n'est pas un refus : c'est un courriel
            // qui n'a jamais ete rendu reglable, et il doit partir.
            return true;
        }

        if ($this->pourLeCompte($joueur)[$famille] === false) {
            return false;
        }

        return $partie === null
            || $this->pourLaPartie($joueur, $partie)[$famille];
    }

    /**
     * Enregistre les choix du compte. Les cles inconnues sont ignorees.
     *
     * @param  array<string, mixed>  $choix
     */
    public function enregistrerPourLeCompte(User $joueur, array $choix): void
    {
        $joueur->forceFill(['notifications' => $this->filtrer($choix)])->save();
    }

    /**
     * Enregistre les choix pour une table.
     *
     * @param  array<string, mixed>  $choix
     */
    public function enregistrerPourLaPartie(User $joueur, Campaign $partie, array $choix): void
    {
        $partie->members()->updateExistingPivot($joueur->id, [
            'notifications' => $this->filtrer($choix),
        ]);
    }

    /**
     * Les familles telles que l'ecran les affiche.
     *
     * @return list<array{cle: string, libelle: string, aide: string}>
     */
    public function familles(): array
    {
        $familles = [];

        foreach (self::FAMILLES as $cle => $famille) {
            $familles[] = [
                'cle' => $cle,
                'libelle' => $famille['libelle'],
                'aide' => $famille['aide'],
            ];
        }

        return $familles;
    }

    /**
     * @param  mixed  $brut
     * @return array<string, bool>
     */
    private function completer($brut): array
    {
        $choix = is_array($brut) ? $brut : [];

        $complet = [];

        foreach (array_keys(self::FAMILLES) as $cle) {
            // L'absence vaut OUI : une famille ajoutee demain arrive
            // allumee chez tout le monde, sans migration de donnees.
            $complet[$cle] = ! array_key_exists($cle, $choix) || (bool) $choix[$cle];
        }

        return $complet;
    }

    /**
     * @param  array<string, mixed>  $choix
     * @return array<string, bool>
     */
    private function filtrer(array $choix): array
    {
        $propre = [];

        foreach (array_keys(self::FAMILLES) as $cle) {
            $propre[$cle] = ! array_key_exists($cle, $choix) || (bool) $choix[$cle];
        }

        return $propre;
    }
}
