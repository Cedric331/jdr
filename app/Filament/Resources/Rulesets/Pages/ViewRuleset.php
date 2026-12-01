<?php

declare(strict_types=1);

namespace App\Filament\Resources\Rulesets\Pages;

use App\Filament\Resources\Rulesets\RulesetResource;
use Filament\Resources\Pages\ViewRecord;

/**
 * Lire une version, et rien d'autre.
 *
 * Il n'y a ni page de creation ni page d'edition : une version de regles
 * naît d'un import, et un import n'en modifie jamais une existante. Cette
 * page sert a relire le prompt condense d'une version, notamment avant de
 * la publier.
 */
class ViewRuleset extends ViewRecord
{
    protected static string $resource = RulesetResource::class;
}
