<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Un bloc du prompt, avec sa place et son point de cache.
 *
 * L'ordre des blocs va du PLUS STABLE au PLUS CHANGEANT. C'est tout
 * l'interet : le cache d'Anthropic fonctionne par prefixe, donc un seul
 * octet qui change invalide tout ce qui suit. Mettre l'etat des personnages
 * en tete ferait sauter le cache a chaque tour.
 *
 * `cachable` marque la fin d'un prefixe stable. Au plus quatre blocs peuvent
 * le porter : l'API n'accepte pas davantage de points de cache.
 */
final readonly class PromptBlock
{
    public function __construct(
        public string $nom,
        public string $contenu,
        public string $role = 'system',
        public bool $cachable = false,
        public ?string $ttl = null,
    ) {}

    public static function systeme(string $nom, string $contenu, bool $cachable = false, ?string $ttl = null): self
    {
        return new self($nom, $contenu, 'system', $cachable, $ttl);
    }

    public static function utilisateur(string $nom, string $contenu, bool $cachable = false, ?string $ttl = null): self
    {
        return new self($nom, $contenu, 'user', $cachable, $ttl);
    }

    public static function assistant(string $nom, string $contenu): self
    {
        return new self($nom, $contenu, 'assistant');
    }

    public function estVide(): bool
    {
        return trim($this->contenu) === '';
    }
}
