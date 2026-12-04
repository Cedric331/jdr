# Paiement : qui paie, comment, et ce qui a été écarté

Préparé le 5 décembre 2026, sur la branche `preparation-commerciale`.
Le site se destine à devenir commercial : abonnement, boutique de crédits,
et vraisemblablement une clé API apportée par le client. Ce document pose
ce qui est construit, ce qui est décidé, et ce qui reste ouvert.

## La décision de fond : une clé appelle, un registre répartit

L'idée d'interroger la clé de chaque joueur à tour de rôle a été chiffrée
et **écartée**, pour trois raisons dont chacune suffirait :

1. **Le cache d'Anthropic est par clé API.** Mesuré en production :
   **78,3 %** de l'entrée d'une narration vient du cache (2,39 M tokens
   lus sur 3,05 M). Quatre clés, c'est quatre copies du préfixe à
   entretenir, chacune payée au tarif d'écriture — le **double** du tarif
   d'entrée en TTL 1 h. La rotation ne partage pas la facture : elle la
   **gonfle** pour la partager.
2. **La table serait bloquée par le portefeuille d'un seul.** Le tour
   échoue quand la clé du joueur dont c'est le tour n'a plus de crédit,
   en pleine scène, et personne d'autre ne peut payer à sa place.
3. **Le MJ perdrait sa facture.** `ai_calls`, `CostGuard`,
   `AnthropicCostReport` supposent un compte : quatre organisations,
   c'est quatre rapports de coûts à réconcilier pour une seule table.

Donc : **une seule clé appelle** (celle de l'hôte, ou de la plateforme),
et un **registre comptable** (`cost_allocations`) écrit la part de chacun
au moment où le coût réel est connu. La boutique de crédits viendra
solder ces parts ; le jeu, lui, n'y touche jamais.

## Ce qui est construit sur cette branche

- **`cost_allocations`** : une ligne par joueur et par appel facturé,
  montant à six décimales, mode figé au moment de l'appel. Écriture
  comptable : on n'en modifie jamais une, on en ajoute.
- **Le réglage `paiement`** sur la partie : `hote` (défaut, comportement
  historique rendu explicite) ou `partage` (parts égales entre joueurs
  actifs, le reste de la division à l'hôte pour que la somme tombe juste).
- **Le branchement** aux trois endroits où un coût réel s'écrit :
  `CostGuard::enregistrer`, `CostGuard::enregistrerErreur` (un échec
  facturé reste une facture), `GenererImageJob`.
- Idempotent : re-solder un appel remplace ses parts, jamais ne les
  additionne.

Rien de tout cela ne change le jeu : en mode `hote`, le registre écrit ce
qui était déjà vrai sans être écrit.

## Les chiffres qui cadrent le modèle (production, 4 décembre 2026)

| | |
|---|---|
| Un tour de narration | **0,182 $** |
| Une séance de 3 h (29 tours) | ~5,30 $ |
| Une table hebdomadaire | ~21 $/mois |

**Le coût suit les tables, pas les joueurs** : un tour est un seul appel
pour toute la table. La marge d'un abonnement par joueur se fait sur les
tables pleines et se perd sur les joueurs solo.

## Ce qui reste ouvert, dans l'ordre où l'attaquer

1. **Fournisseur par partie** (sans clés clients). `NarrationProvider`,
   `SpeechProvider`, `ImageProvider` sont liés en un seul endroit
   (`AppServiceProvider`), mais en **singletons à clé globale** : il faut
   une résolution par partie. C'est aussi la porte pour « ChatGPT comme
   MJ », dont l'argument réel est qu'**une clé OpenAI couvrirait
   narration, voix et images** — la voix cesserait d'être un poste à la
   charge de la plateforme. À peser contre la qualité de narration,
   l'argument de Claude.
2. **Clés apportées par les clients.** Heurte la règle actée « les clés
   vivent uniquement dans `.env`, jamais en base » : à rouvrir
   explicitement, avec chiffrement applicatif (`Crypt`, clé dédiée hors
   `APP_KEY`), jamais d'affichage en clair après saisie, et révocation.
3. **La boutique** : crédits, soldes par joueur (somme des
   `cost_allocations` moins les recharges), abonnements. Dépend de 1 et 2.

## Ce que ce document interdit de refaire

- Re-proposer la rotation des clés par joueur : chiffrée, écartée.
- Faire payer la voix ou les images par la plateforme dans le modèle
  final : tout poste facturé à l'usage doit pouvoir suivre la clé du
  client.
- Toucher aux parts écrites : une erreur se compense par une écriture
  inverse, elle ne se corrige pas.
