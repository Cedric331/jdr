<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Enums\SheetStatus;
use App\Models\Campaign;
use App\Models\RuleSection;
use App\Systemes\Registre;
use Illuminate\Support\Facades\Log;

/**
 * Ce que la table POSSEDE deja, pose dans le prefixe mis en cache.
 *
 * C'est le levier principal du cout d'un jeu a mille cinq cents entrees.
 * Neuf consultations sur dix en pleine partie portent sur ce que les
 * personnages ont sous la main : leurs aptitudes de classe, leurs sorts
 * prepares. Chacune coute un aller-retour, et un aller-retour relit TOUT
 * le prefixe en cache.
 *
 * Les porter en permanence coute donc moins cher que de les demander une
 * seule fois par seance. Et le vrai gain n'est meme pas la : c'est que le
 * MJ ne peut plus OUBLIER une aptitude qu'il aurait du aller chercher.
 *
 * Ce bloc vit dans le bloc SYSTEME, le plus stable du prompt, et pas dans
 * la memoire : ce que le groupe possede ne change qu'a une montee de niveau
 * ou a un repos long, alors que les resumes changent a chaque compactage.
 * Le ranger plus bas ferait sauter le cache a chaque fois que l'un bouge.
 */
class AcquisDuGroupe
{
    /**
     * Le budget de ce bloc, en tokens.
     *
     * Un garde-fou, pas une cible : mieux vaut un prefixe un peu plus lourd,
     * relu a 0,20 $ le million, qu'un aller-retour qui relit le meme prefixe
     * ET paie la reponse. Mais une table de six lanceurs de sorts de haut
     * niveau ferait vingt mille tokens, et la il faut s'arreter.
     */
    public const MAX_TOKENS = 8000;

    public function __construct(
        private readonly Registre $systemes,
    ) {}

    /**
     * Le bloc a coller dans le prompt systeme, ou une chaine vide.
     */
    public function bloc(Campaign $campagne): string
    {
        $systeme = $this->systemes->pourLaPartie($campagne);

        $personnages = $campagne->characters()
            ->where('sheet_status', SheetStatus::Prete)
            ->orderBy('id')
            ->get();

        $adresses = [];

        foreach ($personnages as $personnage) {
            foreach ($systeme->acquisAConsulter((array) $personnage->sheet) as $adresse) {
                $adresses[$adresse] ??= [];
                $adresses[$adresse][] = $personnage->name;
            }
        }

        if ($adresses === []) {
            return '';
        }

        $entrees = $this->resoudre($campagne, array_keys($adresses));

        if ($entrees === []) {
            return '';
        }

        return $this->rediger($entrees, $adresses, $campagne);
    }

    /**
     * Les entrees derriere ces adresses, dans un ORDRE STABLE.
     *
     * L'ordre compte autant que le contenu : ce bloc est dans le prefixe
     * mis en cache, et le reordonner d'un tour a l'autre le ferait sauter
     * entierement sans qu'un mot ait change.
     *
     * @param  array<int, string>  $adresses
     * @return array<int, RuleSection>
     */
    private function resoudre(Campaign $campagne, array $adresses): array
    {
        $trouvees = RuleSection::query()
            ->adressees($campagne->ruleset_id, $adresses)
            ->orderBy('categorie')
            ->orderBy('cle')
            ->get();

        // Ce que la cle n'a pas trouve, le NOM le trouve peut-etre : le MJ
        // ecrit « Boule de feu » sur une fiche, pas « fireball ».
        $manquantes = array_values(array_filter(
            $adresses,
            fn (string $a): bool => ! $trouvees->contains(
                fn (RuleSection $s): bool => $s->adresse() === $a || $s->cle === $a,
            ),
        ));

        if ($manquantes === []) {
            return $trouvees->all();
        }

        $parNom = [];

        foreach ($manquantes as $adresse) {
            [$categorie, $cle] = RuleSection::decouperAdresse($adresse);
            $parNom[] = ['categorie' => $cle === null ? null : $categorie, 'nom' => $cle ?? $categorie];
        }

        $parLeNom = RuleSection::query()
            ->where('ruleset_id', $campagne->ruleset_id)
            ->where(function ($requete) use ($parNom): void {
                foreach ($parNom as $cible) {
                    $requete->orWhere(function ($q) use ($cible): void {
                        $q->where('nom_fr', $cible['nom']);

                        if ($cible['categorie'] !== null) {
                            $q->where('categorie', $cible['categorie']);
                        }
                    });
                }
            })
            ->orderBy('categorie')
            ->orderBy('cle')
            ->get();

        return $trouvees->concat($parLeNom)->unique('id')
            ->sortBy([['categorie', 'asc'], ['cle', 'asc']])
            ->values()
            ->all();
    }

    /**
     * Qui, a cette table, possede cette entree.
     *
     * Quatre ecritures possibles de la meme chose : le MJ a pu ecrire
     * « Boule de feu » sur une fiche quand l'entree s'adresse
     * « Sort/fireball ». Les essayer toutes vaut mieux qu'une attribution
     * manquante, qui ferait croire que personne ne porte le sort.
     *
     * @param  array<string, array<int, string>>  $parAdresse
     */
    private function porteurs(RuleSection $entree, array $parAdresse): string
    {
        $noms = [];

        foreach ([
            $entree->adresse(),
            $entree->cle,
            $entree->categorie.'/'.$entree->nom_fr,
            $entree->nom_fr,
        ] as $ecriture) {
            foreach ($parAdresse[$ecriture] ?? [] as $nom) {
                $noms[] = $nom;
            }
        }

        return implode(', ', array_unique($noms));
    }

    /**
     * @param  array<int, RuleSection>  $entrees
     * @param  array<string, array<int, string>>  $parAdresse
     */
    private function rediger(array $entrees, array $parAdresse, Campaign $campagne): string
    {
        $lignes = [];
        $tokens = 0;
        $abandonnees = [];

        foreach ($entrees as $entree) {
            $cout = $entree->token_count;

            if ($tokens + $cout > self::MAX_TOKENS && $lignes !== []) {
                $abandonnees[] = $entree->nom_fr;

                continue;
            }

            $porteurs = $this->porteurs($entree, $parAdresse);
            $porteurs = $porteurs === '' ? '' : " ({$porteurs})";

            $lignes[] = "### {$entree->nom_fr}{$porteurs}\n\n".trim($entree->content);
            $tokens += $cout;
        }

        if ($lignes === []) {
            return '';
        }

        // Une troncature silencieuse ferait croire au MJ qu'il a tout sous
        // les yeux, et il arbitrerait sur une aptitude qu'il n'a pas lue.
        if ($abandonnees !== []) {
            Log::warning('Acquis du groupe tronques', [
                'campagne' => $campagne->id,
                'abandonnees' => $abandonnees,
            ]);

            $lignes[] = '### Non reproduites ici, faute de place'."\n\n"
                .'Consulte-les par `consulter_entree` si elles entrent en jeu : '
                .implode(', ', $abandonnees).'.';
        }

        return "## Ce que les personnages ont deja sous la main\n\n"
            ."Tu n'as pas besoin de consulter ces entrees : elles sont ici en "
            ."entier, et elles n'en bougeront pas de la seance.\n\n"
            .implode("\n\n", $lignes);
    }
}
