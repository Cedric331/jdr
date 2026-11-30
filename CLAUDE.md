# JDR, plateforme de jeu de rôle multijoueur avec Claude comme maître du jeu

Plusieurs joueurs, chacun chez soi, jouent la même partie. Claude arbitre.
Le jeu se fait **au tour de table** : le MJ attend les actions de tous les
joueurs actifs, puis résout le tour **en un seul appel à l'API**.

## Documents de référence

| Fichier | Rôle |
|---|---|
| `docs/specification.md` | Source de vérité : architecture, modèle de données, moteur MJ, coûts, feuille de route |
| `docs/regles.md` | Règles du jeu, **déjà établies, ne jamais les modifier ni les réinterpréter** |
| `docs/images/` | Les deux schémas de la spéc (architecture, feuille de route) |

Les `.docx` d'origine restent à la racine. Les `.md` ont été produits par un
convertisseur maison (pandoc n'est pas installé) ; pour les régénérer :
`python3` + le script dans le dossier de travail de la session.

## Commandes

Tout passe par Docker. **Aucune dépendance PHP ou Node sur la machine hôte.**

```sh
make install   # première installation complète
make up        # démarre la stack
make test      # suite Pest, n'appelle JAMAIS la vraie API
make fresh     # recrée la base et rejoue les seeders
make regles    # réimporte docs/regles.md en créant une NOUVELLE version
make shell     # shell dans le conteneur applicatif
make check     # pint + phpstan + pest
```

| Service | URL |
|---|---|
| Application | http://localhost:8095 |
| Administration Filament | http://localhost:8095/admin |
| WebSockets (Reverb) | ws://localhost:8096 |
| Mailpit | http://localhost:8027 |
| phpMyAdmin (`make pma`) | http://localhost:8097 |

MySQL est exposé sur `3312`, Redis sur `6395`. Les ports hôte sont choisis pour
ne pas entrer en conflit avec les autres projets de `/var/www`.

## Stack

| Brique | Version | Note |
|---|---|---|
| Laravel | 13.44 | PHP 8.4 dans le conteneur |
| Vue 3 + Inertia | via Breeze 2.4 | pas d'API REST séparée |
| Tailwind | fourni par Breeze | |
| Filament | 5.12 | `/admin`, réservé aux comptes `is_admin` |
| MySQL | 8.0 | base `jdr`, base de test séparée `jdr_testing` |
| Reverb | 1.14 | le navigateur s'y connecte **en direct**, pas via nginx |
| Queues | Redis | **tous** les appels IA partent d'un job |
| SDK Anthropic | `anthropic-ai/sdk` ^1.14 | officiel |

L'interface est **en français**, y compris les libellés Filament et les
messages de validation.

---

## Les quatre décisions actées

Ces points tranchent des divergences entre la spécification et les règles.
Ils ont été validés et ne sont pas à rouvrir.

### 1. N joueurs, section 14 des règles généralisée

Le moteur gère N joueurs. Les mécaniques de la §14 s'appliquent **sans plafond
à deux** : préfixe par nom de personnage, résolution après validation de tous
les actifs, aide mutuelle +3, −2 en Défense par assaillant supplémentaire,
scènes alternées si le groupe se sépare. **Aucune valeur chiffrée des règles
n'est modifiée**, on retire seulement la limite de deux.

### 2. Trois canaux, et un seul est muet

| Canal | Envoyé à l'IA ? | Usage |
|---|---|---|
| `public` | oui | actions vues de tous |
| `prive_mj` | **oui** | action secrète, **et** questions de règle (« HJ ») via `meta.hors_fiction` |
| `hors_jeu` | **jamais** | discussion entre joueurs |

La §10 des règles définit « HJ » comme une question **au MJ** ; la spéc interdit
d'envoyer le hors-jeu à l'IA. Les deux sont respectés : une question de règle
passe par `prive_mj` avec `meta.hors_fiction = true`, elle est balisée comme
hors-fiction dans le prompt et **n'avance pas le temps de jeu**.

`hors_jeu` est **filtré dans `ContextBuilder`**, pas seulement « non envoyé » :
il n'est jamais chargé depuis la base lors de l'assemblage du prompt.

### 3. Chronique du monde (§12), table créée, câblée en phase 3

`chronicle_entries` est une histoire partagée **entre parties**. Alimentée à la
mort d'un PJ ou en fin de partie, sur confirmation du joueur. Injectée très
condensée (~200 tokens max) dans le `world_prompt` **à la création d'une partie
seulement** : zéro token par tour.

### 4. Les règles évoluent, versions épinglées, montée manuelle

**Un import ne modifie jamais un `ruleset` : il en crée une nouvelle version.**

L'import se fait **depuis l'administration**, en téléversant le Markdown :
Règles → « Importer des règles ». Le fichier est archivé sous son nom
d'origine dans `storage/app/regles/`, renommé en `-2`, `-3` si le nom est
déjà pris. Rien n'est supprimé automatiquement : le ménage est manuel, et
ces fichiers sont une archive, pas une dépendance — le contenu vit en base.
Le prompt condensé est **facultatif** : sans lui, la nouvelle version hérite
de celui de la précédente. `regles:importer` reste disponible en ligne de
commande.

- `campaigns.ruleset_id` épingle une version précise. Une partie en cours
  n'est **jamais** perturbée par une évolution des règles.
- L'hôte est averti qu'une version plus récente existe, avec le diff des
  sections modifiées, et décide de monter **entre deux séances**.
- Une montée de version change le préfixe du prompt : le cache saute **une
  fois**, au moment choisi. C'est mesuré via `ai_calls.prompt_version`.

---

## Règles de coût, non négociables

Le coût de l'API Anthropic est la contrainte numéro un du projet. Chaque appel
doit être justifié.

### Un seul appel par tour de table

Jamais un appel par message. Les messages d'un joueur pendant un tour sont
regroupés en un seul bloc à la résolution.

### Ordre des blocs du prompt, du plus stable au plus changeant

| # | Bloc | Cible | Point de cache |
|---|---|---|---|
| 1 | Définitions des outils | ~800 |, |
| 2 | Système : rôle MJ + `core_prompt` + `world_prompt` + format | 2 000–3 000 | **1** (ferme 1+2) |
| 3 | Mémoire : résumé campagne + résumé scène | 800–1 500 | **2** |
| 4 | Tours récents bruts, **en ajout seul** | 0–6 000 | **3**, sur le dernier tour résolu |
| 5 | Tour courant : `compact_line` par PJ + actions | 300–800 | **jamais** |

4 points de cache maximum par requête, c'est exactement ce que prévoit la spéc.

**Rien de volatil (horodatage, UUID, état des personnages) ne doit précéder le
dernier point de cache.** Un seul octet qui change invalide tout ce qui suit.
C'est testé.

### Pièges propres aux modèles actuels

1. **Sur Sonnet 5, la réflexion adaptative est ACTIVE par défaut** si le
   paramètre `thinking` est omis. La spéc exige qu'elle soit désactivée :
   passer explicitement `thinking: ['type' => 'disabled']`. Sans ça, chaque
   tour paie des tokens de réflexion au prix de sortie (×5). **Piège n°1.**
2. **`temperature` / `top_p` / `top_k` sont rejetés (400)** sur Sonnet 5.
   Aucun réglage de créativité par ce biais : tout passe par le prompt.
3. **Préfixe minimum cacheable : 1 024 tokens sur Sonnet 5, 4 096 sur
   Haiku 4.5.** Les blocs 1+2 sont cachables. Les jobs de compactage Haiku ne
   bénéficieront pas du cache, c'est normal, ils sont ponctuels.
4. `effort` vaut `high` par défaut : le fixer explicitement (`low` ou
   `medium`) pour la narration.

### Lecture par outils, écriture par une seule sortie

L'IA ne reçoit pas tout : elle va chercher. Outils de **lecture**, exécutés
côté serveur, sans coût IA : `consulter_fiche`, `consulter_regle` (FULLTEXT),
`rechercher_journal`, `lancer_des`.

**Les dés sont toujours calculés par le serveur** (`Services/Dice/DiceRoller`),
jamais inventés par l'IA, exigence de la §1 des règles.

L'**écriture** tient en un seul appel final à `cloturer_tour` :
`messages_prives`, `modifications_personnages`, `journal`, `fin_de_scene`,
et `demande_image` **uniquement si le module images est actif**.

### Modèles, registre en base, pas dans le code

Les modèles vivent dans la table **`ai_models`**, pilotable depuis Filament.
Changer de modèle, en activer un nouveau ou basculer le défaut d'un usage sont
des gestes d'administration, **pas des déploiements**.

| Tâche | Modèle par défaut |
|---|---|
| Narration du MJ | **Opus 5.5** (`claude-opus-5-5`) |
| Création des fiches (une fois) | Opus 5.5 |
| Résumés, compactage | Haiku (`claude-haiku-4-5`) |
| Récapitulatif de fin de séance | Haiku via l'**API Batch** (−50 %) |

Le registre porte aussi les caractéristiques techniques qui évitent les erreurs
coûteuses : minimum cacheable, et surtout `reflexion_active_par_defaut`. Opus 5
est présent mais **éteint** (nettement plus cher).

`AiModel::moinsCherPour()` permet à `CostGuard` de basculer automatiquement vers
un modèle moins cher quand le budget approche. Option **éteinte par défaut** :
changer de modèle change aussi le ton du récit.

### La voix du MJ, locale et gratuite

La synthèse tourne dans le conteneur **`tts`** (Piper), sous le profil Docker
`voix` : `make voix`. Le modèle français est embarqué dans l'image, donc
aucun téléchargement au démarrage et aucun accès à Internet requis.

Pourquoi local plutôt qu'une API : une narration de jeu de rôle produit
beaucoup de caractères, et c'est exactement ce que les services de synthèse
facturent. Ici le coût est nul, et surtout **le son ne dépend plus du
navigateur du joueur** : sous Chrome, les voix françaises du système sont de
vieilles voix robotiques.

Mesuré : plus de **50 fois le temps réel**, modèle chargé une seule fois au
démarrage. L'audio est gardé sur disque sous l'**empreinte du texte**, pas
sous l'identifiant du message : une narration écoutée par quatre joueurs
n'est synthétisée qu'une fois.

**La route qui sert le son applique la même autorisation que le texte.** Sans
cela, l'audio d'un message privé serait téléchargeable par les autres et
annulerait ce que la policy protège.

Service éteint, l'application retombe sur la voix du navigateur : rien ne
casse, la qualité change.

### Commande vocale, coût zéro

La dictée et la lecture à voix haute utilisent l'**API Web Speech du
navigateur** : gratuite, sans clé, sans un token ajouté au coût d'un tour. Une
transcription côté serveur se facturerait à la minute, et une synthèse
distante (ElevenLabs, OpenAI, Google) au caractère, une narration de jeu de
rôle en produit beaucoup.

`useLectureVocale` contourne trois pièges de cette API, sans lesquels elle est
inutilisable sur un vrai texte : Chrome **coupe** un énoncé au bout d'une
quinzaine de secondes (d'où le découpage par phrases et le battement),
`getVoices()` est **vide** au premier appel, et `cancel()` en plein démarrage
laisse la file incohérente. Le découpage évite volontairement les lookbehind :
une expression régulière invalide dans un module casserait toute
l'application, pas seulement la voix.

Le texte dicté s'ajoute à la saisie mais **n'est jamais envoyé seul** : le
joueur relit et valide. L'interface `TranscriptionProvider` est posée, comme
pour les images, si un service payant devenait nécessaire.

### Mesure et plafonds

- Chaque appel est enregistré dans `ai_calls` : tokens d'entrée, écriture et
  lecture de cache, sortie, coût, latence, statut.
- **Les tarifs ne sont JAMAIS codés en dur.** Ils vivent dans `ai_prices`,
  modifiable dans Filament. `CostCalculator` les lit.
- `CostGuard` s'exécute **avant** l'appel : il estime le coût à partir du
  prompt assemblé et de `max_tokens`, le compare aux plafonds (mois, séance)
  et refuse au-delà. Après l'appel, il écrit le coût réel.
- **La dépense RÉELLE se vérifie.** `AnthropicCostReport` interroge
  `/v1/organizations/analytics/cost` et confronte le chiffre d'Anthropic à
  notre estimation. Sans ce garde-fou, un tarif mal recopié dans `ai_prices`
  fausserait tout en silence, ce qui est précisément arrivé avec Sonnet 5.
  Demande `ANTHROPIC_ADMIN_KEY`, distincte de la clé de jeu, et une
  organisation. Facultatif : sans la clé, le tableau de bord se contente de
  l'estimation. **Les montants de cette API sont en CENTIMES**, en chaîne, à
  six décimales ; les lire en dollars donnerait cent fois trop.
- Indicateur principal : **taux de lecture depuis le cache > 60 %** des tokens
  d'entrée.
- `max_tokens` est un **plafond, pas un quota** : on ne paie que ce que le MJ
  écrit vraiment. Le baisser n'économise rien, cela coupe seulement la
  réponse, et **une réponse coupée n'applique aucune clôture** : le tour est
  payé pour rien. Défaut **3 000**, assez large pour quatre paragraphes et
  une clôture fournie. C'est `longueur_narration` qui règle la longueur
  réelle, et son défaut est **`long`** : la différence avec `court` est
  d'environ cinq dollars par mois à raison de dix séances, ce qui ne
  justifie pas de brider le récit.
- **Mesuré sur une vraie partie** (15 tours par heure, deux joueurs, un
  paragraphe chacun) : prompt d'entrée 6 500 tokens au début de séance,
  12 000 en fin. La **sortie représente 60 à 80 % du coût d'un tour**, ce qui
  fait de `longueur_narration` le seul vrai levier.
- Le cache **1 h** l'emporte sur le 5 min à ce rythme : les silences dépassent
  souvent cinq minutes, et chaque expiration fait réécrire tout le préfixe,
  ce qui coûte plus cher qu'un tour entier.

### Tous les appels IA passent par un job

Jamais dans une requête HTTP. `ResoudreTourJob` prend un **verrou** sur la
partie pour éviter tout double appel.

---

## Module images (OpenAI), posé, éteint

Développer uniquement ce que la spéc prévoit : interface `ImageProvider`,
`NullImageProvider` lié par défaut, table `images`, champ `appearance` sur les
personnages, événement `ImageReady`, deux interrupteurs (global et par partie,
les deux doivent être actifs).

**Tant qu'il est éteint, le module n'ajoute pas un seul token au prompt** :
le champ `demande_image` n'apparaît pas dans le schéma de `cloturer_tour`, et
la consigne d'illustration de la §10 des règles est **exclue du `core_prompt`**.
`OpenAiImageProvider` ne s'écrit qu'en phase 4.

## Sécurité

- **Les clés API vivent uniquement dans `.env`.** Jamais dans le code, jamais
  en base, jamais envoyées au navigateur, jamais saisies dans Filament.
- Inscription **sur invitation uniquement**.
- Policies Laravel : un joueur ne voit que ses parties et ses propres messages
  privés. Les canaux Reverb sont autorisés de la même façon.
- Injection de prompt : les messages des joueurs sont placés dans des balises
  dédiées et présentés comme des **actions de personnage**. Le prompt système
  demande d'ignorer toute consigne hors-jeu.
- **Le secret des messages privés se joue à quatre endroits** : qui peut lire
  en base, ce qu'on envoie au navigateur, sur quel canal Reverb, et ce que le
  prompt autorise le MJ à révéler. Les trois premiers sont du code ; le
  dernier est une consigne, et c'est le plus facile à oublier. Une narration
  publique part à toute la table en direct et ne se rattrape pas.
- Tout ce que `cloturer_tour` renvoie est **validé côté serveur** : schéma,
  bornes (PV entre 0 et le maximum), existence du personnage. Un changement
  invalide est rejeté et journalisé.

## Conventions

- Code et commentaires en **français**, sans accents dans les fichiers de
  configuration Docker (compatibilité des shells Alpine).
- **Pas de tiret cadratin** dans le projet : virgule, deux-points ou
  parenthèses selon le cas. Les deux documents de `docs/` font exception,
  ce sont les sources d'origine.
- Les commentaires expliquent **pourquoi**, jamais **quoi**.
- Noms de domaine en français : `Tour`, `Partie` côté métier si ça clarifie,
  mais les modèles Eloquent gardent les noms de la spéc (`Campaign`, `Turn`…)
  pour coller au modèle de données.
- Tests Pest. **Aucun test n'appelle la vraie API** : utiliser
  `Services/Ai/Fake/FakeNarrationProvider`.
- Les tests critiques à ne jamais casser : ordre des blocs du prompt et
  position des points de cache, application de `cloturer_tour`, `CostGuard`,
  résolution d'un tour, isolement des trois canaux, `DiceRoller`.

## Administration (Filament)

Onze ressources, groupées en **IA** (appels, modèles, tarifs), **Jeu**
(parties, personnages, journal, mémoire, messages, invitations), **Monde**
(chronique) et **Règles**.

Trois principes y tiennent :

- **Un message se lit et se masque, il ne se réécrit pas.** Le réécrire
  changerait ce que les joueurs ont dit, et ce que le MJ a déjà lu, il a pu
  bâtir un tour dessus.
- **Toute correction de fiche est tracée.** `character_revisions` garde le
  `diff` et l'état `before`. C'est ce qui rend le retour en arrière possible,
  et l'annulation est elle-même tracée : on n'efface rien. La mort ne se défait
  pas pour autant (§5).
- **Les actions qui dépensent le disent.** Forcer une résolution, relancer le
  compactage et demander un récapitulatif déclenchent un appel facturé :
  chacune demande confirmation et annonce ce qu'elle va faire.

## Feuille de route

| Phase | Contenu | Critère de passage |
|---|---|---|
| **1. Socle** | Comptes, invitations, création de partie, salle de jeu, messages temps réel. **Sans IA.** | Deux joueurs échangent en direct dans une partie |
| **2. MJ IA** | Fournisseur Anthropic, prompt en couches avec cache, tour par tour, création des fiches, outils de lecture, dés serveur, `cloturer_tour`, `ai_calls`, `ai_prices`, `CostGuard` | Une séance de 2 h jouée de bout en bout, coût réel mesuré |
| **3. Mémoire et confort** | Compactage, résumés de scène et de campagne, journal consultable, messages privés, récap de séance (Batch), mobile, tableau de bord des coûts, chronique | Cache > 60 % de l'entrée, campagne cohérente sur plusieurs séances |
| **4. Images (option)** | `OpenAiImageProvider`, interrupteurs activés, quotas |, |

**État : les quatre phases sont écrites et le parcours de jeu est complet.**
331 tests, 11 048 assertions. `make check` (Pint, Prettier, PHPStan niveau 6,
tests) passe. Aucun test n'appelle la vraie API : `FakeNarrationProvider` et
`FakeSummaryProvider` sont liés en test et tant que `ANTHROPIC_API_KEY` est vide.

### Le parcours d'une partie

1. L'hôte crée la partie, elle naît en **brouillon**, sans scène ni tour.
   Ouvrir un tour tout de suite ferait payer une narration pour une table de
   fiches vides. Seul le hors-jeu est ouvert pendant la mise en place.
2. Chaque joueur répond aux **sept questions de création de la §2.1**  
   peuple, origine, époque, lieu de départ, rôle, motivation, ambiance, avec
   « choix proposés, réponse libre possible ». Le peuple et le rôle sont les
   seuls à effet **chiffré** : bonus de caractéristiques et multiplicateur de
   fortune. Le serveur lance ensuite **les six d20 et la fortune, une seule
   fois**, puis `CreerFicheJob` dépense un appel pour en faire une fiche.
   L'IA répartit et habille, elle ne tire pas : les règles n'admettent aucune
   relance, et une fiche regénérable jusqu'à satisfaction en serait une
   déguisée. Une retouche rejoue l'appel sur les mêmes dés. **Le peuple
   répondu par le joueur s'impose à ce que rend l'IA**, sinon les bonus
   appliqués ne seraient pas ceux qu'il a choisis. Le joueur répond
   librement : il peut inventer un peuple qui n'existe pas. Le MJ tranche
   au plus proche, puis le **dit** dans `message_au_joueur` ; le va-et-vient
   est conservé dans `creation_echanges`.
3. L'hôte lance la partie quand toutes les fiches sont prêtes.
   `OuvrirSceneJob` dépense un appel pour écrire la scène d'ouverture, poser le
   lieu, les PNJ et l'accroche au journal, puis ouvrir le premier tour. Si
   l'appel échoue ou est refusé, la partie reste en brouillon.
4. Les tours s'enchaînent : un appel par tour de table, jamais par message.

### Ce qui reste à vérifier avec une vraie clé

1. Le coût réel d'un tour et le taux de lecture du cache, visibles dans le
   tableau de bord Filament dès les premiers tours.
2. La diffusion token par token. Elle est aujourd'hui faite par découpage de la
   réponse reçue : le rendu est le même, le gain de latence pas encore. Le point
   de bascule est isolé dans `AnthropicNarrationProvider::diffuser()`.
3. L'API Batch pour le récapitulatif de séance (le drapeau est posé et mesuré).
4. Les tarifs d'`ai_prices`, à confronter à la facture réelle.
