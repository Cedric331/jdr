<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use App\Enums\CharacterKind;
use App\Models\AiCall;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\User;
use App\Services\Jeu\CharacterService;

/**
 * Le moteur commun des bancs d'essai contre la vraie API.
 *
 * `jdr:banc` (huit tours pieges) et `jdr:marathon` (une seance entiere)
 * posent les memes questions au meme endroit : une verification est une
 * assertion SERVEUR, jamais une lecture de prose, et un verdict est `ok`,
 * `attendu` (souple, non tenu) ou `echec` (dur). Le code de sortie ne
 * rougit que sur un echec dur.
 */
trait VerificationsDeBanc
{
    /** @var list<array{tour: int, label: string, etat: string, detail: string}> */
    private array $verdicts = [];

    private bool $echecDur = false;

    private function verif(int $tour, string $label, bool $ok, string $gravite, string $detail = ''): void
    {
        $etat = $ok ? 'ok' : ($gravite === 'dur' ? 'echec' : 'attendu');

        if (! $ok && $gravite === 'dur') {
            $this->echecDur = true;
        }

        $this->verdicts[] = compact('tour', 'label', 'etat', 'detail');

        $this->line(match ($etat) {
            'ok' => "  <info>✓</info> {$label}",
            'attendu' => "  <comment>△</comment> {$label}".($detail !== '' ? " <comment>({$detail})</comment>" : ''),
            default => "  <error>✗</error> {$label}".($detail !== '' ? " <error>({$detail})</error>" : ''),
        });
    }

    private function section(string $titre): void
    {
        $this->newLine();
        $this->line("<options=bold>— {$titre}</>");
    }

    /**
     * Cree une fiche par le VRAI pipeline : tirage serveur, appel au MJ,
     * normaliseur, avec la repartition deleguee, le chemin le plus
     * exigeant pour lui.
     *
     * @param  array<string, mixed>  $reponses
     */
    private function creerLaFiche(
        CharacterService $personnages,
        Campaign $campagne,
        User $joueur,
        array $reponses,
    ): ?Character {
        $nom = (string) $reponses['nom'];

        $personnage = $personnages->demander($campagne, $joueur, $reponses);
        $personnage = $personnages->repartir($personnage, null);
        $personnage->refresh();

        if (! $personnage->estPrete()) {
            $this->verif(0, "La fiche de {$nom} s'ecrit", false, 'dur',
                'statut '.$personnage->sheet_status->value);

            return null;
        }

        $this->verif(0, "La fiche de {$nom} s'ecrit", true, 'dur');

        return $personnage;
    }

    private function tableauDesCouts(Campaign $campagne): void
    {
        $appels = AiCall::query()->where('campaign_id', $campagne->id)->get();

        $this->newLine();
        $this->line('<options=bold>— Bilan</>');
        $this->table(
            ['Usage', 'Appels', 'Sortie moy.', 'AR moy.', 'Coût total'],
            $appels->groupBy('purpose')->map(fn ($g, $p) => [
                $p,
                $g->count(),
                (int) $g->avg('output_tokens'),
                round((float) $g->avg('allers_retours'), 1) ?: '—',
                number_format((float) $g->sum('cost_usd'), 4).' $',
            ])->values()->all(),
        );
    }

    private function syntheseEtCode(Campaign $campagne): int
    {
        $durs = collect($this->verdicts)->where('etat', 'echec')->count();
        $attendus = collect($this->verdicts)->where('etat', 'attendu')->count();
        $oks = collect($this->verdicts)->where('etat', 'ok')->count();

        $cout = (float) AiCall::query()->where('campaign_id', $campagne->id)->sum('cost_usd');

        $this->line(sprintf(
            'Verifications : <info>%d ok</info>, <comment>%d attendues non tenues</comment>, <error>%d echecs durs</error>. Cout total : %s $.',
            $oks,
            $attendus,
            $durs,
            number_format($cout, 4),
        ));
        $this->line("La partie du banc reste en base : {$campagne->slug} (make fresh pour nettoyer).");

        return $this->echecDur ? 1 : 0;
    }

    /** @return list<string> */
    private function nomsDInventaire(Character $p): array
    {
        return collect((array) ($p->sheet['inventaire'] ?? []))
            ->map(fn ($o) => mb_strtolower(trim(is_array($o) ? (string) ($o['nom'] ?? '') : (string) $o)))
            ->filter()
            ->values()
            ->all();
    }

    private function inventaireDe(Character $p): string
    {
        return implode(', ', $this->nomsDInventaire($p));
    }

    private function argentDe(Character $p): int
    {
        return (int) ($p->sheet['argent_po'] ?? $p->sheet['argent_pa'] ?? 0);
    }

    private function pvDe(Character $p): int
    {
        return (int) data_get($p->sheet, 'pv.actuels', 0);
    }

    private function pvAdverses(Campaign $c): string
    {
        return collect((array) ($c->combatEnCours()['adversaires'] ?? []))
            ->map(fn ($a) => ($a['nom'] ?? '?').':'.($a['pv'] ?? '?'))
            ->implode(' ');
    }

    private function positionsDe(Campaign $c): string
    {
        return $c->characters()
            ->where('kind', CharacterKind::Pj)
            ->orderBy('name')
            ->pluck('map_place_id', 'name')
            ->map(fn ($v, $k) => "{$k}:{$v}")
            ->implode(' ');
    }

    /**
     * Un texte aplati pour chercher une ancre memoire : minuscules, sans
     * accents. On ne juge pas la prose, on y cherche UN mot convenu.
     */
    private function aplatir(string $texte): string
    {
        $plat = mb_strtolower($texte);

        return strtr($plat, [
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'à' => 'a', 'â' => 'a', 'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'œ' => 'oe',
        ]);
    }
}
