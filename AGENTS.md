# Instructions pour les agents

Tout est dans [`CLAUDE.md`](./CLAUDE.md) : stack, commandes Docker, décisions
actées, règles de coût de l'API Anthropic, conventions et feuille de route.

Deux points à ne jamais perdre de vue avant de toucher au code :

1. **Le coût de l'API est la contrainte numéro un.** Un seul appel par tour de
   table, prompt rangé du plus stable au plus changeant, points de cache, et
   `CostGuard` consulté avant chaque appel. Les tarifs vivent dans `ai_prices`,
   jamais dans le code.
2. **Les règles du jeu (`docs/regles.md`) ne se modifient pas et ne se
   réinterprètent pas.** Elles sont établies. En cas de divergence avec la
   spécification, voir « Les quatre décisions actées » dans `CLAUDE.md`.
