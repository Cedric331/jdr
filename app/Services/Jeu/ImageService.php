<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Enums\ImageStatus;
use App\Jobs\GenererImageJob;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Image;
use App\Models\Turn;
use App\Models\User;
use App\Services\Ai\Contracts\ImageProvider;
use Illuminate\Database\Eloquent\Builder;

/**
 * Demandes d'illustration.
 *
 * Trois garde-fous, tous verifies ICI pour que le MJ et le bouton
 * « Illustrer » soient soumis aux memes limites :
 *
 *  - les deux interrupteurs doivent etre actifs ;
 *  - le quota de la seance ne doit pas etre atteint ;
 *  - le budget images, SEPARE de celui de la narration, doit rester
 *    disponible. Une image ne doit jamais empecher un tour de se resoudre,
 *    et reciproquement.
 */
class ImageService
{
    public function __construct(
        private readonly ImageProvider $fournisseur,
    ) {}

    /**
     * @return Image|null Null si une limite s'y oppose.
     */
    public function demander(
        Campaign $campagne,
        string $prompt,
        ?Turn $tour = null,
        ?User $demandeur = null,
        ?Character $personnage = null,
    ): ?Image {
        if ($this->refus($campagne) !== null) {
            return null;
        }

        $image = Image::create([
            'campaign_id' => $campagne->id,
            'turn_id' => $tour?->id,
            'character_id' => $personnage?->id,
            'prompt' => $this->enrichir($campagne, $prompt),
            'provider' => 'openai',
            'status' => ImageStatus::EnAttente,
            'requested_by' => $demandeur === null ? 'mj' : 'joueur',
            'requested_by_user_id' => $demandeur?->id,
        ]);

        GenererImageJob::dispatch($image->id);

        return $image;
    }

    /**
     * Ce qui s'oppose a une illustration, ou null si rien.
     *
     * Quatre verrous, et le joueur devait deviner lequel avait parle : le
     * message les enumerait tous les quatre a chaque refus, ce qui revient
     * a n'en nommer aucun. Un plafond atteint s'attend ; un interrupteur
     * eteint se rallume ; les deux ne se corrigent pas au meme endroit, ni
     * par la meme personne.
     */
    public function refus(Campaign $campagne): ?string
    {
        if (! $this->fournisseur->estActif($campagne)) {
            // L'interrupteur de la partie appartient a l'hote, le global a
            // l'administration : dire lequel, c'est dire a qui s'adresser.
            return $campagne->imagesActivees()
                ? 'Les illustrations sont coupées pour tout le site, ou la clé du service manque.'
                : "Les illustrations sont coupées pour cette partie : l'hôte peut les rallumer dans le panneau « Partie ».";
        }

        if ($this->quotaPartieAtteint($campagne)) {
            $total = (int) $campagne->reglage('images_quota_partie', 40);

            return "Plafond d'illustrations de la partie atteint ({$total}). "
                .'Relevez-le dans les reglages de la partie.';
        }

        if ($this->quotaAtteint($campagne)) {
            $quota = (int) $campagne->reglage('images_quota_seance', config('jdr.images.quota_seance', 5));

            return "Quota d'illustrations atteint pour cette séance ({$quota}). "
                .'Il repart à la prochaine séance.';
        }

        if ($this->budgetAtteint($campagne)) {
            return 'Budget des illustrations épuisé pour cette séance.';
        }

        return null;
    }

    /**
     * Le plafond de TOUTE la partie.
     *
     * Celui de la seance empeche une soiree de deraper ; celui-ci empeche
     * une campagne de couter cher a petit feu. A zero, il n'y a plus de
     * plafond du tout : c'est un choix explicite de l'hote, pas un oubli.
     */
    public function quotaPartieAtteint(Campaign $campagne): bool
    {
        $plafond = (int) $campagne->reglage('images_quota_partie', 40);

        if ($plafond <= 0) {
            return false;
        }

        return Image::query()
            ->where('campaign_id', $campagne->id)
            ->where('status', '!=', ImageStatus::Echouee)
            ->count() >= $plafond;
    }

    public function quotaAtteint(Campaign $campagne): bool
    {
        $quota = (int) $campagne->reglage('images_quota_seance', config('jdr.images.quota_seance', 5));

        // Zero = SANS PLAFOND, comme pour le quota de partie juste
        // au-dessus. Les deux reglages sont voisins et zero y disait deux
        // choses opposees : l'hote qui debridait l'un coupait l'autre.
        // Couper les images reste possible, et par la porte prevue :
        // l'interrupteur du module.
        if ($quota <= 0) {
            return false;
        }

        return $this->imagesDeLaSeance($campagne)->count() >= $quota;
    }

    public function budgetAtteint(Campaign $campagne): bool
    {
        $budget = (float) config('jdr.images.budget_usd', 0);

        // Budget nul : on s'en remet au seul quota. C'est le reglage de
        // depart, tant qu'aucun tarif n'a ete verifie chez OpenAI.
        if ($budget <= 0) {
            return false;
        }

        return (float) $this->imagesDeLaSeance($campagne)->sum('cost_usd') >= $budget;
    }

    /**
     * Complete le prompt du MJ avec le style de la partie et l'apparence
     * des personnages presents.
     *
     * C'est ce qui donne une coherence d'une image a l'autre, et cela ne
     * coute aucun token : tout se fait cote serveur, apres la reponse.
     */
    private function enrichir(Campaign $campagne, string $prompt): string
    {
        $morceaux = [trim($prompt)];

        $style = $campagne->reglage('style_visuel')
            ?: 'dark fantasy painting, cinematic lighting, muted earth tones';

        $apparences = $campagne->playerCharacters()
            ->whereNotNull('appearance')
            ->pluck('appearance')
            ->filter()
            ->take(3);

        if ($apparences->isNotEmpty()) {
            $morceaux[] = $apparences->implode('. ');
        }

        $morceaux[] = $style;

        return implode('. ', array_filter($morceaux));
    }

    /**
     * @return Builder<Image>
     */
    private function imagesDeLaSeance(Campaign $campagne)
    {
        return Image::query()
            ->where('campaign_id', $campagne->id)
            ->where('status', '!=', ImageStatus::Echouee)
            ->where('created_at', '>=', $campagne->session_started_at ?? $campagne->created_at);
    }
}
