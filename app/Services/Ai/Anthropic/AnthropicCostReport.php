<?php

declare(strict_types=1);

namespace App\Services\Ai\Anthropic;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * La depense REELLE, telle qu'Anthropic la compte.
 *
 * Tout le reste du projet chiffre les appels avec `ai_prices`, notre propre
 * grille. C'est une estimation : elle depend de tarifs saisis a la main, et
 * un tarif qui bouge, ou qu'on a mal recopie, fausse tout en silence. Cette
 * classe va chercher le chiffre d'Anthropic pour le confronter au notre.
 *
 * TROIS PIEGES de cette API, qu'il faut connaitre avant de lire le code :
 *
 *  1. Les montants sont des chaines decimales EN CENTIMES, a six decimales.
 *     « 41280.000000 » vaut 412,80 dollars. Les lire comme des dollars
 *     donnerait un chiffre cent fois trop grand, et personne ne le verrait
 *     tout de suite.
 *  2. Les donnees ne sont pas immediates : elles se rafraichissent en
 *     general dans les 4 heures, parfois 24, et sont revisees jusqu'a une
 *     semaine apres la fin du mois. Un ecart sur la journee en cours est
 *     NORMAL, d'ou `rafraichiesA` qu'on affiche a cote.
 *  3. Elle demande une cle d'ADMINISTRATION, differente de celle qui fait
 *     tourner le jeu, et un compte individuel doit d'abord creer une
 *     organisation pour pouvoir en fabriquer une.
 */
class AnthropicCostReport
{
    private const URL = 'https://api.anthropic.com/v1/organizations/analytics/cost';

    private const VERSION = '2026-10-21';

    /** L'API est en beta : l'en-tete est obligatoire a chaque requete. */
    private const BETA = 'analytics-usage-cost-2026-08-24';

    /** Une plage ne peut pas depasser 31 jours. */
    private const JOURS_MAX = 31;

    /**
     * Les donnees bougent au plus toutes les quelques heures : les
     * redemander a chaque affichage du tableau de bord serait du gaspillage.
     */
    private const CACHE_SECONDES = 1800;

    public function estConfigure(): bool
    {
        return $this->cle() !== null;
    }

    /**
     * Depense du mois en cours, en dollars.
     *
     * Renvoie null quand la cle manque ou que l'appel echoue : le tableau
     * de bord se contente alors de notre estimation, sans rien casser.
     */
    public function moisEnCours(?Carbon $maintenant = null): ?CostReportResult
    {
        $maintenant ??= Carbon::now();

        return $this->pourLaPeriode(
            $maintenant->copy()->startOfMonth(),
            $maintenant->copy()->addHour(),
        );
    }

    public function pourLaPeriode(Carbon $debut, Carbon $fin): ?CostReportResult
    {
        $cle = $this->cle();

        if ($cle === null) {
            return null;
        }

        $debut = $debut->copy()->utc()->startOfDay();
        $fin = $fin->copy()->utc();

        // La plage est bornee par l'API. On tronque plutot que de laisser
        // partir une requete qui serait refusee.
        if ($debut->diffInDays($fin) > self::JOURS_MAX) {
            $fin = $debut->copy()->addDays(self::JOURS_MAX);
        }

        $empreinte = 'anthropic.cout.'.$debut->toDateString().'.'.$fin->format('Y-m-d-H');

        return Cache::remember(
            $empreinte,
            self::CACHE_SECONDES,
            fn () => $this->interroger($cle, $debut, $fin),
        );
    }

    private function interroger(string $cle, Carbon $debut, Carbon $fin): ?CostReportResult
    {
        try {
            $reponse = Http::withHeaders([
                'x-api-key' => $cle,
                'anthropic-version' => self::VERSION,
                'anthropic-beta' => self::BETA,
            ])
                ->timeout(20)
                ->get(self::URL, [
                    'starting_at' => $debut->toIso8601ZuluString(),
                    'ending_at' => $fin->toIso8601ZuluString(),
                    'group_by[]' => 'model',
                    'limit' => 100,
                ]);
        } catch (Throwable $e) {
            Log::warning('Rapport de cout Anthropic injoignable', ['erreur' => $e->getMessage()]);

            return null;
        }

        if ($reponse->failed()) {
            Log::warning('Rapport de cout Anthropic refuse', [
                'statut' => $reponse->status(),
                // Le corps peut nommer la raison : cle sans droits, compte
                // sans organisation, beta non activee.
                'corps' => mb_substr($reponse->body(), 0, 300),
            ]);

            return null;
        }

        return $this->lire($reponse->json() ?? []);
    }

    /**
     * @param  array<string, mixed>  $corps
     */
    private function lire(array $corps): CostReportResult
    {
        $parModele = [];
        $total = 0.0;

        foreach ((array) ($corps['data'] ?? []) as $ligne) {
            $montant = $this->dollars($ligne['cost']['amount'] ?? null);
            $modele = (string) data_get($ligne, 'group.model', 'inconnu');

            $parModele[$modele] = ($parModele[$modele] ?? 0.0) + $montant;
            $total += $montant;
        }

        arsort($parModele);

        $rafraichies = $corps['data_refreshed_at'] ?? null;

        return new CostReportResult(
            total: round($total, 6),
            parModele: $parModele,
            rafraichiesA: is_string($rafraichies) ? Carbon::parse($rafraichies) : null,
        );
    }

    /**
     * Convertit un montant de l'API en dollars.
     *
     * Le piege numero un : « 41280.000000 » est en CENTIMES et vaut 412,80
     * dollars. C'est une chaine, pas un nombre, pour garder la precision.
     */
    private function dollars(mixed $centimes): float
    {
        return ((float) (is_string($centimes) || is_numeric($centimes) ? $centimes : 0)) / 100;
    }

    /**
     * La cle d'administration, lue UNIQUEMENT dans le .env.
     *
     * Distincte de celle qui fait tourner le jeu : celle-ci peut lire la
     * depense de toute l'organisation, on ne la confie pas a un job de
     * narration.
     */
    private function cle(): ?string
    {
        $cle = config('services.anthropic.admin_key');

        return is_string($cle) && $cle !== '' ? $cle : null;
    }
}
