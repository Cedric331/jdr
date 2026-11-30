<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Canaux d'un message.
 *
 * Cet enum porte une regle de cout : `estEnvoyeAIa()` est le SEUL endroit qui
 * decide si un canal atteint l'API. ContextBuilder s'appuie dessus pour ne
 * meme pas charger le hors-jeu depuis la base.
 */
enum MessageChannel: string
{
    /** Vu de tous, envoye a l'IA. */
    case Public = 'public';

    /**
     * Reserve au MJ, envoye a l'IA.
     *
     * Porte deux choses : les actions secretes en jeu (« je vole discretement
     * la bourse ») et les questions de regles. Ces dernieres sont marquees
     * `meta.hors_fiction` : elles sont balisees comme hors-fiction dans le
     * prompt et n'avancent pas le temps de jeu (regles, section 10).
     */
    case PriveMj = 'prive_mj';

    /**
     * Discussion entre joueurs. JAMAIS envoyee a l'IA, jamais chargee.
     */
    case HorsJeu = 'hors_jeu';

    /**
     * Ce canal atteint-il l'API ?
     *
     * Toute la discipline de cout du canal hors-jeu tient dans ce booleen.
     */
    public function estEnvoyeAIa(): bool
    {
        return $this !== self::HorsJeu;
    }

    /**
     * Les canaux a charger pour assembler un prompt.
     *
     * @return array<int, string>
     */
    public static function valeursEnvoyeesAIa(): array
    {
        return array_values(array_map(
            fn (self $canal) => $canal->value,
            array_filter(self::cases(), fn (self $canal) => $canal->estEnvoyeAIa()),
        ));
    }

    public function libelle(): string
    {
        return match ($this) {
            self::Public => 'Public',
            self::PriveMj => 'Privé au MJ',
            self::HorsJeu => 'Hors-jeu',
        };
    }
}
