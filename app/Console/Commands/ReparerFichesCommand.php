<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Character;
use App\Services\Ai\ReparationDesChamps;
use App\Systemes\Registre;
use Illuminate\Console\Command;

/**
 * Repare les fiches deja ecrites avec des debris de syntaxe d'outil.
 *
 * La reparation vit desormais au depouillement des reponses, mais les
 * fiches creees avant elle portent toujours leurs balises, et un joueur les
 * lit au milieu de son propre resume. Relancer la creation les corrigerait
 * aussi, en payant un appel : ici, on ne paie rien, on recoupe ce qui est
 * deja en base.
 *
 * Dans les echanges de creation, seuls les mots du MJ sont nettoyes : un
 * joueur ecrit ce qu'il veut, et son texte n'est pas a nous.
 */
class ReparerFichesCommand extends Command
{
    protected $signature = 'jdr:reparer-fiches';

    protected $description = 'Retire des fiches les debris de syntaxe d\'outil laisses par le modele';

    public function handle(Registre $registre): int
    {
        $reparees = 0;

        foreach (Character::query()->whereNotNull('sheet')->with('campaign.ruleset')->get() as $personnage) {
            $fiche = ReparationDesChamps::reparer((array) $personnage->sheet);

            $echanges = array_map(
                static fn (array $echange): array => $echange['de'] === 'mj'
                    ? [...$echange, 'texte' => ReparationDesChamps::nettoyer($echange['texte'])]
                    : $echange,
                $personnage->echangesDeCreation(),
            );

            if ($fiche === (array) $personnage->sheet
                && $echanges === $personnage->echangesDeCreation()) {
                continue;
            }

            $personnage->forceFill([
                'sheet' => $fiche,
                'creation_echanges' => $echanges,
                // La ligne d'etat resume la fiche : elle se recalcule, sinon
                // elle porterait encore ce que la fiche vient de perdre.
                'compact_line' => $registre->pourLaPartie($personnage->campaign)
                    ->ligneDEtat($personnage->name, $fiche),
            ])->save();

            $reparees++;

            $this->line(sprintf(
                '<fg=cyan>%s</> (#%d) : fiche reparee',
                $personnage->name,
                $personnage->id,
            ));
        }

        $this->info($reparees === 0
            ? 'Aucune fiche ne portait de debris.'
            : $reparees.' fiche(s) reparee(s).');

        return self::SUCCESS;
    }
}
