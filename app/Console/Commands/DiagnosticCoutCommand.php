<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use App\Enums\AuthorType;
use App\Enums\MessageChannel;
use App\Models\AiCall;
use App\Models\Message;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Lit les leviers de cout sur les narrations recentes.
 *
 * `ai_calls` enregistre tout, mais personne ne le relit tour par tour. Cette
 * commande fait la lecture a la place de l'oeil humain, juste apres une
 * seance : taux de cache (indicateur principal du projet, cible 60 %),
 * repartition de la sortie entre recit, reflexion et formulaires d'outils,
 * et allers-retours reels confrontes a l'estimation de CostGuard.
 *
 * Elle ne repare rien : elle DESIGNE le levier. Un taux de cache bas, c'est
 * un octet volatil avant un point de cache ; une reflexion dominante, c'est
 * l'effort ; des formulaires dominants, c'est le schema de `cloturer_tour` ;
 * des allers-retours au-dessus de l'estimation, c'est CostGuard qui
 * sous-evalue et laisse passer ce qu'il devrait refuser.
 */
class DiagnosticCoutCommand extends Command
{
    protected $signature = 'jdr:diagnostic
        {--jours=7 : Fenetre d\'analyse, en jours}
        {--campagne= : Limiter a une campagne}';

    protected $description = 'Diagnostique le cout des narrations recentes : cache, sortie, allers-retours';

    /** En dessous, le cache ne rembourse pas ses ecritures. */
    private const CIBLE_CACHE = 0.60;

    public function handle(): int
    {
        $jours = max(1, (int) $this->option('jours'));

        $appels = AiCall::query()
            ->where('purpose', AiPurpose::Narration)
            ->where('status', AiCallStatus::Ok)
            ->where('created_at', '>=', now()->subDays($jours))
            ->when($this->option('campagne'), fn ($q, $id) => $q->where('campaign_id', $id))
            ->orderBy('created_at')
            ->get();

        if ($appels->isEmpty()) {
            $this->warn("Aucune narration aboutie sur les {$jours} derniers jours.");
            $this->line('Jouez un tour avec la vraie cle, puis relancez.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->line(sprintf(
            '  %d narrations sur %d jours, %s depenses au total (%s par tour).',
            $appels->count(),
            $jours,
            $this->dollars((float) $appels->sum('cost_usd')),
            $this->dollars((float) $appels->avg('cost_usd')),
        ));

        $alertes = [
            ...$this->toursChers($appels),
            ...$this->cloture($appels),
            ...$this->accents($jours),
            ...$this->cache($appels),
            ...$this->sortie($appels),
            ...$this->allersRetours($appels),
        ];

        $this->newLine();

        if ($alertes === []) {
            $this->info('  Rien a signaler : les leviers sont la ou on les attend.');

            return self::SUCCESS;
        }

        $this->warn('  A regarder :');

        foreach ($alertes as $alerte) {
            $this->line('  - '.$alerte);
        }

        return self::SUCCESS;
    }

    /**
     * Les tours qui depassent le seuil d'alerte.
     *
     * C'est la rentabilite par client qui se joue : un abonnement vend un
     * nombre de tours, et un tour hors norme les mange par cinq.
     *
     * @param  Collection<int, AiCall>  $appels
     * @return array<int, string>
     */
    private function toursChers(Collection $appels): array
    {
        $seuil = (float) config('jdr.budget.alerte_tour_usd', 0);

        if ($seuil <= 0) {
            return [];
        }

        $chers = $appels->filter(fn (AiCall $a) => (float) $a->cost_usd > $seuil);

        if ($chers->isEmpty()) {
            return [];
        }

        return [sprintf(
            '%d tour(s) au-dessus du seuil de %s par tour, le pire a %s : chercher la boucle d\'outils ou la sortie geante dans le journal.',
            $chers->count(),
            $this->dollars($seuil),
            $this->dollars((float) $chers->max('cost_usd')),
        )];
    }

    /**
     * Les tours rendus sans `cloturer_tour`, et ceux que le filet a sauves.
     *
     * Un tour sans cloture n'applique rien : il est paye pour rien, et la
     * generation 5.5, qui refuse le verrou `tool_choice`, n'a que la
     * consigne et le filet de relance pour le garantir. Un filet qui tire
     * souvent dit que la discipline du modele se degrade.
     *
     * @param  Collection<int, AiCall>  $appels
     * @return array<int, string>
     */
    private function cloture(Collection $appels): array
    {
        $mesures = $appels->whereNotNull('cloture_rendue');

        if ($mesures->isEmpty()) {
            return [];
        }

        $muets = $mesures->where('cloture_rendue', false)->count();
        $relances = $mesures->where('cloture_relancee', true)->count();

        $alertes = [];

        if ($muets > 0) {
            $alertes[] = sprintf(
                '%d tour(s) rendu(s) SANS cloture malgre le filet de relance : payes pour rien, le modele n\'ecoute plus la consigne.',
                $muets,
            );
        }

        if ($relances > 0) {
            $alertes[] = sprintf(
                'Le filet de cloture a tire %d fois sur %d tours : chaque relance est un aller-retour paye en plus, surveiller la discipline du modele.',
                $relances,
                $mesures->count(),
            );
        }

        return $alertes;
    }

    /**
     * Les narrations ecrites SANS accents, une faute certaine et mesurable.
     *
     * Constate sur Haiku 5.5 a l'effort medium (banc du 6 decembre 2026) :
     * des tours entiers sortent sans un seul accent malgre la regle du
     * bloc prescriptif. Un texte francais de plus de 300 signes sans un
     * seul caractere accentue n'existe pas : le serveur peut donc compter
     * la faute, gratuitement, la ou un lecteur humain devrait relire
     * chaque seance. Si le compteur monte, le rattrapage mecanique (une
     * relance, comme la cloture) se decidera au vu du chiffre, pas d'une
     * impression.
     *
     * @return array<int, string>
     */
    private function accents(int $jours): array
    {
        $narrations = Message::query()
            ->where('author_type', AuthorType::Mj)
            ->where('channel', MessageChannel::Public)
            ->where('created_at', '>=', now()->subDays($jours))
            ->when($this->option('campagne'), fn ($q, $id) => $q->where('campaign_id', $id))
            ->pluck('content');

        $longues = $narrations->filter(fn (string $t) => mb_strlen($t) > 300);

        if ($longues->isEmpty()) {
            return [];
        }

        $fautives = $longues->filter(
            fn (string $t) => preg_match('/[\x{00C0}-\x{00FF}\x{0152}\x{0153}]/u', $t) !== 1,
        )->count();

        $this->newLine();
        $this->line('  Accents');
        $this->line(sprintf(
            '    %d narration(s) sur %d sans un seul accent',
            $fautives,
            $longues->count(),
        ));

        if ($fautives === 0) {
            return [];
        }

        return [sprintf(
            '%d narration(s) ecrites sans aucun accent sur la fenetre : la regle du bloc prescriptif ne suffit pas, envisager le rattrapage mecanique si le chiffre se maintient.',
            $fautives,
        )];
    }

    /**
     * Le cache, indicateur principal du projet.
     *
     * @param  Collection<int, AiCall>  $appels
     * @return array<int, string>
     */
    private function cache(Collection $appels): array
    {
        $lus = (int) $appels->sum('cache_read_tokens');
        $ecrits = (int) $appels->sum('cache_write_tokens');
        $pleins = (int) $appels->sum('input_tokens');
        $entree = $lus + $ecrits + $pleins;

        $taux = $entree > 0 ? $lus / $entree : 0.0;

        // Un appel qui ne lit RIEN du cache alors qu'il ecrit peu est le
        // symptome d'un octet volatil avant un point de cache : tout le
        // prefixe est repaye plein tarif, en silence. Le premier tour d'une
        // seance ecrit legitimement, il est reconnaissable a ses ecritures.
        $froids = $appels->filter(
            fn (AiCall $a) => (int) $a->cache_read_tokens === 0 && (int) $a->cache_write_tokens === 0
                && (int) $a->input_tokens > 2000
        )->count();

        // Chaque empreinte de prompt differente est un saut de cache : une
        // montee de version de regles ou un reglage bascule en pleine
        // seance, c'est normal une fois, pas a chaque tour.
        $empreintes = $appels->pluck('prompt_version')->filter()->unique()->count();

        $this->newLine();
        $this->line('  Cache');
        $this->line(sprintf('    Lecture : %s de l\'entree (cible > %d %%)', $this->pourcent($taux), (int) (self::CIBLE_CACHE * 100)));
        $this->line(sprintf('    Entree  : %s lus, %s ecrits, %s plein tarif', $this->nombre($lus), $this->nombre($ecrits), $this->nombre($pleins)));

        $alertes = [];

        if ($taux < self::CIBLE_CACHE) {
            $alertes[] = sprintf(
                'Taux de cache %s, sous la cible : chercher l\'octet volatil qui invalide le prefixe (diff de deux prompts assembles).',
                $this->pourcent($taux),
            );
        }

        if ($froids > 0) {
            $alertes[] = "{$froids} appel(s) sans AUCUNE activite de cache malgre un prompt consequent : point de cache absent ou prefixe sous le minimum cachable.";
        }

        if ($empreintes > 2) {
            $alertes[] = "{$empreintes} empreintes de prompt differentes sur la fenetre : chaque changement fait sauter le cache une fois.";
        }

        return $alertes;
    }

    /**
     * Ou part la sortie, le poste qui pese 60 a 80 % du cout d'un tour.
     *
     * @param  Collection<int, AiCall>  $appels
     * @return array<int, string>
     */
    private function sortie(Collection $appels): array
    {
        $mesures = $appels->whereNotNull('recit_signes');

        $this->newLine();
        $this->line('  Sortie (60 a 80 % du cout d\'un tour)');

        if ($mesures->isEmpty()) {
            $this->line('    Pas encore mesuree : appels anterieurs aux compteurs en signes.');

            return [];
        }

        $recit = (int) $mesures->sum('recit_signes');
        $reflexion = (int) $mesures->sum('reflexion_signes');
        $outils = (int) $mesures->sum('outils_signes');
        $total = $recit + $reflexion + $outils;

        if ($total === 0) {
            return ['Compteurs en signes tous a zero sur la fenetre : verifier la mesure.'];
        }

        $this->line(sprintf('    Recit       : %s (%s)', $this->nombre($recit), $this->pourcent($recit / $total)));
        $this->line(sprintf('    Reflexion   : %s (%s)', $this->nombre($reflexion), $this->pourcent($reflexion / $total)));
        $this->line(sprintf('    Formulaires : %s (%s)', $this->nombre($outils), $this->pourcent($outils / $total)));

        $alertes = [];

        // Les seuils designent un LEVIER, ils ne jugent pas : la reflexion
        // sert la qualite voulue par la table, mais au-dela des deux tiers
        // de la sortie, autant le savoir.
        if ($reflexion / $total > 0.66) {
            $alertes[] = sprintf(
                'La reflexion pese %s de la sortie. C\'est le prix de l\'effort eleve, assume ; si la facture devient un probleme, c\'est CE levier.',
                $this->pourcent($reflexion / $total),
            );
        }

        if ($outils / $total > 0.40) {
            $alertes[] = sprintf(
                'Les formulaires d\'outils pesent %s de la sortie : raccourcir les cles du schema de `cloturer_tour` paierait a chaque tour.',
                $this->pourcent($outils / $total),
            );
        }

        return $alertes;
    }

    /**
     * Allers-retours reels contre l'estimation de CostGuard.
     *
     * @param  Collection<int, AiCall>  $appels
     * @return array<int, string>
     */
    private function allersRetours(Collection $appels): array
    {
        $estimes = max(1, (int) config('jdr.prompt.allers_retours_estimes', 4));
        $mesures = $appels->whereNotNull('allers_retours');

        $this->newLine();
        $this->line('  Allers-retours (chacun relit tout le prefixe)');

        if ($mesures->isEmpty()) {
            $this->line('    Pas encore mesures : appels anterieurs au compteur.');

            return [];
        }

        $moyenne = (float) $mesures->avg('allers_retours');
        $maximum = (int) $mesures->max('allers_retours');

        $this->line(sprintf(
            '    Reels : %s par tour en moyenne, %d au pire. CostGuard en estime %d.',
            number_format($moyenne, 1, ',', ' '),
            $maximum,
            $estimes,
        ));

        $alertes = [];

        if ($moyenne > $estimes) {
            $alertes[] = sprintf(
                'Les tours font en moyenne %s allers-retours pour %d estimes : CostGuard sous-evalue, relever AI_ALLERS_RETOURS.',
                number_format($moyenne, 1, ',', ' '),
                $estimes,
            );
        } elseif ($estimes - $moyenne >= 1.5) {
            $alertes[] = sprintf(
                'Les tours font en moyenne %s allers-retours pour %d estimes : la consigne de lectures groupees porte, AI_ALLERS_RETOURS peut descendre.',
                number_format($moyenne, 1, ',', ' '),
                $estimes,
            );
        }

        return $alertes;
    }

    private function dollars(float $montant): string
    {
        return number_format($montant, abs($montant) < 1 ? 4 : 2, ',', ' ').' $';
    }

    private function pourcent(float $part): string
    {
        return number_format($part * 100, 1, ',', ' ').' %';
    }

    private function nombre(int $n): string
    {
        return number_format($n, 0, ',', ' ');
    }
}
