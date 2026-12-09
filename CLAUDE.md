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

Les `.docx` d'origine restent à la racine. Les `.md` en sont tirés par
`docs/docx-vers-md.py`, versionné cette fois : pandoc n'est pas installé et
ne doit pas le devenir, le projet n'a aucune dépendance hors Docker. Une
seule commande, et elle doit rendre le fichier à l'identique :

```sh
python3 docs/docx-vers-md.py regles.docx > docs/regles.md
```

Il préserve ce qui compte dans ces documents : les titres, le gras et
surtout les **tableaux**, qui portent les âges, les talents et les langues.
Il remonte aussi les titres d'un cran, parce que l'importeur découpe les
sections sur le niveau 2.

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

### 0. Les règles ont une version 2, et elle est en vigueur

Le document de référence est passé de 15 à 23 sections le 2 décembre 2026.
Sept sections sont neuves : règles d'or du MJ, **§16 secret et surprise**,
**§17 magie et personnages interdits**, **§18 talents**, **§19 langues**,
**§20 Ombre et Lumière**, **§21 compagnons**, **§22 modèle de sauvegarde**.
La création de personnage a triplé de volume.

Ce qui en découle côté code est décrit plus bas. Ce qui n'en découle pas
mérite d'être dit : **beaucoup de ces règles n'ont besoin d'aucun code**.
Elles vivent en base, importées depuis `docs/regles.md`, et atteignent le MJ
par `consulter_regle` et le prompt condensé. C'est le cas de §16 et §17 en
entier, hors des deux outils qu'elles réclament.

La **§22 est largement caduque chez nous**, et c'est voulu : elle décrit le
format d'une sauvegarde écrite à la main, parce que le jeu d'origine se
jouait dans une fenêtre de discussion. Ici la base de données EST la
sauvegarde, et chacune de ses rubriques a déjà son porteur : la fiche, le
journal, `character_revisions` pour les raisons, `companions`, les jets
cachés et les jauges de menaces. Rien n'a été construit pour elle, et ce
n'est pas un oubli.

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

Le **carnet personnel** d'un joueur (`player_notes`) obéit à la même règle,
et n'est même pas un canal : il n'est chargé nulle part dans `ContextBuilder`.

### 3. Chronique du monde (§12), bouclée de bout en bout

`chronicle_entries` est une histoire partagée **entre parties**. Alimentée à la
mort d'un PJ ou en fin de partie, sur confirmation du joueur. Injectée très
condensée (~200 tokens max) dans le `world_prompt` **à la création d'une partie
seulement** : zéro token par tour.

La boucle tient en quatre temps, et chacun avait une raison d'exister :
l'épilogue écrit les entrées **en brouillon**, le joueur confirme la sienne
depuis la salle, `ChroniqueService` recopie les entrées publiées dans le
`world_prompt` de la partie suivante, et c'est tout.

**Refuser EFFACE l'entrée**, et ne la laisse pas dépubliée : la réponse du
joueur était non, laisser le texte en base ferait peser la décision sur le
prochain qui ouvrirait l'administration.

Elle est **recopiée en base**, pas assemblée à chaque prompt, pour la même
raison qui fait épingler une version de règles : une partie commencée ne doit
pas voir son passé changer parce qu'une autre table a fini la sienne entre
deux séances.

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
4. `effort` reste à **`high` pour la narration, décision actée (5 décembre
   2026)** : `low` a été essayé en vraie partie et la table a rejeté le
   résultat. On l'envoie quand même explicitement (`AI_EFFORT`), pour ne
   pas dépendre d'un défaut d'API qui peut changer d'un modèle à l'autre.
   La réflexion qui en découle pèse dans la sortie, c'est le prix assumé de
   la qualité : les économies se cherchent ailleurs (lectures groupées,
   cache, formulaires de clôture), jamais sur ce réglage.

### Lecture par outils, écriture par une seule sortie

L'IA ne reçoit pas tout : elle va chercher. Outils de **lecture**, exécutés
côté serveur, sans coût IA : `consulter_fiche`, `consulter_regle` (FULLTEXT),
`rechercher_journal`, `lancer_des`.

**Les dés sont toujours calculés par le serveur** (`Services/Dice/DiceRoller`),
jamais inventés par l'IA, exigence de la §1 des règles.

Même principe pour la **charge portée** (§7) : `SheetSchema::charge()` déduit
les emplacements de la Force et de l'inventaire, et la fiche l'affiche. Elle
n'est jamais écrite en base, sinon le compte deviendrait faux au premier objet
ramassé. La ligne d'état ne dit **que** la surcharge, et seulement quand elle
survient : elle vaut un −3 que le MJ doit appliquer, alors qu'un « 4/13 »
envoyé à chaque tour serait payé pour rien.

L'**écriture** tient en un seul appel final à `cloturer_tour` :
`messages_prives`, `modifications_personnages`, `journal`, `fin_de_scene`,
`combat`, `temps`, `compagnons`, `menaces`, `jets_reveles`, et
`demande_image` **uniquement si le module images est actif**.

`combat` et `temps` sont ce que le **serveur tient à la place du MJ** : l'ordre
d'initiative, les PV connus des ennemis, la date du jour. Le MJ les posait dans
sa prose, parfois différemment d'un tour à l'autre, et la table n'avait aucun
moyen de trancher. Ils sont validés comme le reste, affichés au-dessus du fil,
et **rendus au MJ au tour suivant** dans le bloc du tour courant, jamais dans
le préfixe mis en cache. Vides, ils ne coûtent pas un token, et c'est le cas le
plus fréquent : on se bat quelques tours par séance. Le combat s'efface quand
il se termine, et quand la scène change.

### Le prompt résident ne se rogne pas

**Sortir une règle du prompt condensé pour la laisser derrière
`consulter_regle` n'est PAS une économie.** C'est un aller-retour de plus,
et un aller-retour relit tout le préfixe en cache : c'est exactement ce que
mesure `jdr.prompt.allers_retours_estimes`, quatre par tour. Porter trois
cents tokens de plus en permanence coûte donc moins cher qu'une consultation
occasionnelle.

Et le vrai risque n'est pas le prix : c'est que le MJ **n'y pense pas**. Une
règle qu'il ne voit plus est une règle qu'il applique de travers.

Le plafond du test sur `core_prompt_tokens` est donc un **garde-fou contre
l'emballement, pas un budget** : il repère un prompt qui doublerait sans
qu'on l'ait voulu, rien de plus. Mesure aux tarifs d'Opus 5.5 : 4 400 tokens
résidents relus quatre fois par tour font moins de quatre dixièmes de
centime, quand la sortie d'un seul tour en coûte cinq à dix. Le seul vrai
levier reste `longueur_narration`.

Ce qui vaut la peine de rester derrière l'outil, ce sont les **tableaux** :
le détail des prix, les distances entre lieux, les tables d'événements. Pas
les règles qu'on applique à chaque tour.

### Ce que le serveur compte à la place du MJ

La règle est la même partout, et elle a une raison de coût : **le MJ
raconte, le serveur compte**. Lui laisser l'arithmétique l'obligerait à
retenir un total d'un tour sur l'autre et à le renvoyer, ce qui se paie en
tokens de **sortie**, les plus chers, pour un calcul qu'il fait mal.

| Il déclare | Le serveur tient |
|---|---|
| un déplacement d'âme de −3 à +3 | la barre Ombre et Lumière, bornée à ±10 |
| une méthode et des semaines d'étude | les points de langue, et le palier franchi |
| de combien une menace avance | la jauge, et le moment où elle est pleine |
| ce qui change chez un compagnon | le reste de sa fiche simplifiée |
| les talents **ajoutés** | la liste complète |

Ces règles s'appliquent **sans dépendre de sa vigilance**, comme la mort à
0 PV : un personnage à −10 sur la barre est perdu et passe à l'Ennemi, une
troupe à zéro combattant cesse d'exister, et un compagnon mort ne revient
jamais, quoi qu'en dise une clôture. **Les PJ non plus** : un `statut: vivant`
sur un mort ou un perdu est refusé, des PV négatifs (« 2 PV moins 5 dégâts »)
sont bornés à 0, donc tuent, au lieu d'être rejetés, ce qui faisait survivre
le personnage à sa propre mort, et même l'annulation d'une révision depuis
l'administration rétablit des chiffres, jamais un destin. Une résurrection ne
pourra venir un jour que d'une mécanique de jeu explicite, pas d'une clôture.

### Ce que le MJ n'a pas le droit de faire

Deux dérives constatées sur une séance de trois heures, et elles se
ressemblent : dans les deux cas, le MJ joue à la place de la table en
croyant bien faire.

**Il ne décide aucun acte à la place d'un joueur.** La consigne existait et
elle a cédé : un panier de vivres que personne n'avait dit ramasser s'est
retrouvé dans un inventaire. Elle était trop large, elle interdisait aussi
de faire parler ou se déplacer un personnage, c'est-à-dire le liant
ordinaire du récit, donc elle se faisait enfreindre partout et ne tenait
plus là où elle comptait.

La ligne passe désormais entre deux choses. **Le liant appartient au MJ** :
faire avancer un personnage sur le chemin qu'il vient de prendre, lui faire
répondre un mot, lui faire remarquer ce qui est sous ses yeux. **L'acte
appartient au joueur** : ramasser, prendre, utiliser, donner, ouvrir,
fouiller, boire, frapper, lancer un sort, tendre la main pour aider. Le
critère, pour tout ce que la liste n'a pas prévu : *ce geste changerait-il
sa fiche, son inventaire, son argent, sa place dans un combat, ou l'état de
quelqu'un d'autre ?* Alors c'est un acte.

Le bloc des **joueurs silencieux** nomme les mêmes actes un par un plutôt
que de dire « ils ne font rien » : c'est sur un objet ramassé que la formule
générale avait cédé.

**Il ne souffle pas la solution**, et c'est le réglage **« Indices du MJ »**,
*éteint par défaut*. Le MJ terminait ses tours par « pour passer, vous
pouvez utiliser tel objet ». Chercher quoi faire est le jeu que la table est
venue jouer ; le lui donner, c'est le lui prendre, par un autre chemin que
de décider ses actions. Éteint, il décrit tout ce qui est là, sans rien
dissimuler, et s'arrête avant la conclusion. Allumé, il glisse **une** piste
dans la fiction quand la table piétine, jamais un menu d'options, et
montrer la corde ne reste pas nouer la corde.

Ces deux consignes vivent dans le **bloc système**, donc dans le préfixe mis
en cache : elles ne coûtent leur plein tarif qu'une fois. Basculer le
réglage en pleine séance fait sauter le cache **une** fois, au tour suivant,
et c'est le prix d'une montée de version de règles.

### Les deux jeux ne décrivent pas l'équipement de la même façon

C'est une différence de fond, et elle décide de qui tient les chiffres.

**D&D a un vrai catalogue** : 37 armes, 13 armures, 116 pièces
d'équipement, 31 outils, 40 montures et 362 objets magiques, chacun avec
son entrée. La fiche s'y rattache **par le nom**, et c'est l'infobulle qui
va chercher les chiffres plutôt que de les recopier. Le MJ n'a donc rien à
retenir, et rien à inventer pour l'équipement ordinaire.

**La Terre du Milieu donne des CLASSES, pas un catalogue.** La §7 tient en
deux tableaux : un dé de dégâts et une solidité par classe d'arme, une
protection et une solidité par armure. Le MJ compose librement le nom et
choisit la classe, ce que les règles prévoient explicitement (« 2 ou 3
objets utiles choisis par le MJ »). Mais une fois la classe choisie, **les
deux chiffres sont dans le tableau et ne se négocient pas**.

Il les inventait, et toujours vers le bas : sur les deux premières fiches
réelles, **six objets sur six** portaient une solidité fausse, une hache
1d8 à 8 au lieu de 12, un gilet de cuir à 5 au lieu de 10. Ce n'est pas un
détail d'affichage : la solidité perd 1 point par échec critique, par coup
critique reçu et par coup de 10 dégâts, et **à 0 l'objet est brisé**. Une
armure à 5 au lieu de 10 se brise deux fois plus vite, et personne à la
table n'a de quoi s'en apercevoir.

Le serveur impose donc la valeur du tableau, à la création **et sur tout
objet ramassé en jeu** : une épée trouvée dans un coffre obéit aux mêmes
règles que celle du départ. La correction ne joue que **vers le haut** :
les deux dernières lignes du tableau (bâton de mage à 20 pour un dé de
1d6, légendaires à 30 ou plus) dépassent leur classe, et les écraser
rendrait un objet exceptionnel ordinaire, faute symétrique.

Un test relit `docs/regles.md` et compare le tableau du code à celui du
document, ligne par ligne : les deux ne peuvent plus diverger en silence.

### Le secret a deux régimes, et un seul a une échéance

Un **jet caché** (`lancer_des` avec `cache`) ne part pas au navigateur : le
filtre est sur la requête, pas sur l'affichage, parce qu'un jet diffusé puis
masqué à l'écran serait déjà lisible dans la console. Le MJ le révèle par
`jets_reveles` **au moment où il produit un effet**, même des scènes ou des
jours plus tard.

La §16 a été amendée le 2 décembre 2026 : la fin de scène ne solde plus
rien, et **un jet sans effet visible peut rester secret**. Le solde forcé
désamorçait la menace qu'il devait servir — un suiveur repéré au tour trois
était dévoilé parce que la scène s'achevait, alors qu'il devait frapper la
semaine suivante. Ce que la table ne perd pas : tout jet qui **compte** finit
montré, avec son dé et sa difficulté. Seuls restent dans l'ombre ceux qui
n'ont rien changé, et qui n'avaient donc rien à vérifier.

Conséquence à surveiller : les jets en attente s'accumulent désormais sans
limite. Le rappel au MJ est borné aux **40 plus récents**, et annonce combien
dorment plus loin ; sans cette borne, une vieille campagne traînerait cent
lignes dans chaque prompt.

Une **jauge de menace** (`menaces`) ne se révèle jamais. Elle n'existe que
pour le MJ, ne quitte pas le serveur, et quand elle est pleine, elle frappe.
C'est le seul secret du jeu sans échéance.

Dans les deux cas, le MJ se les voit **rappeler à chaque tour** dans le bloc
du tour courant : un résultat de jet n'existe que dans le tour où il a été
demandé, et sans ce rappel il ne pourrait ni révéler ses propres secrets ni
savoir où en sont les plans qu'il a posés. Vides, ces blocs ne coûtent pas un
token, et c'est le cas le plus fréquent.

### Modèles, registre en base, pas dans le code

Les modèles vivent dans la table **`ai_models`**, pilotable depuis Filament.
Changer de modèle, en activer un nouveau ou basculer le défaut d'un usage sont
des gestes d'administration, **pas des déploiements**.

| Tâche | Modèle par défaut |
|---|---|
| Narration du MJ | **Opus 5.5** (`claude-opus-5-5`) |
| Création des fiches (une fois) | Opus 5.5 |
| Résumés, compactage | Haiku (`claude-haiku-4-5`) |
| Récapitulatif de fin de séance | Haiku, **demandé** en lot (voir ci-dessous) |

**La remise de lot se CONSTATE, elle ne se suppose pas.** Le récap est demandé
en lot, mais aucun fournisseur ne sait encore déposer un lot : l'appel part en
synchrone, et c'est le résultat qui le dit (`NarrationResult::$enLot`).
`CostGuard` n'inscrit `batched` qu'au vu de ce drapeau, et n'escompte jamais la
remise dans son estimation. Enregistrer −50 % sur une facture entière ferait
mentir `ai_calls`, qui existe précisément pour empêcher cela. Le point de
bascule est documenté dans `AnthropicSummaryProvider`.

Le registre porte aussi les caractéristiques techniques qui évitent les erreurs
coûteuses : minimum cacheable, et surtout `reflexion_active_par_defaut`. Opus 5
est présent mais **éteint** (nettement plus cher).

Le **mot** pour éteindre la réflexion vit lui aussi dans le registre
(`mode_reflexion`) : les modèles récents refusent `disabled` par une 400 et
veulent `adaptive`. L'écrire en dur a déjà coûté un appel perdu, et les deux
chemins qui parlent à l'API, `PayloadBuilder` et `AnthropicSummaryProvider`,
lisent donc le registre.

Même leçon pour **`supporte_effort`** : Haiku 4.5 rejette
`output_config.effort` par une 400 (constaté contre l'API vivante le
5 décembre 2026), et l'envoyer sans condition rendait tout modèle sans
effort incapable de narrer, alors que le registre lui donnait l'usage.
`PayloadBuilder` tait le paramètre quand le modèle ne le comprend pas.

L'**effort est aussi un réglage PAR MODÈLE** (`ai_models.effort`, nul =
réglage global `AI_EFFORT`, high) : high est le bon niveau pour la
narration d'Opus et de Sonnet, mais il faisait mettre 36 s par tour à
Haiku 5.5, choisi précisément pour sa vitesse ; à medium il tombe à
10-14 s. Le résumeur applique la même résolution : en réflexion adaptative
sans consigne d'effort, un simple résumé réfléchissait au défaut du
serveur, high, payé au prix de sortie.

Le banc d'essai du 5 décembre (six tours pièges puis quarante tours par
modèle, contre la vraie API) a montré que **les fautes des modèles sous
Opus sont des fautes de discipline, pas de style**, et que la consigne ne
suffit pas : il a fallu des verrous. Le registre porte donc aussi :

- **`prompt_prescriptif`** : le bloc système ajoute des règles impératives
  (appliquer à la fiche ce que la narration inflige, ne jamais agir à la
  place d'un joueur, toujours clôturer, aucune coulisse dans la narration,
  tous les accents). Opus n'en reçoit pas : les principes lui suffisent,
  et le sur-script le dégrade.
- **`cloture_allegee`** : le schéma de `cloturer_tour` n'ampute plus le
  jeu, il **aplatit ses formulaires** (audit Haiku du 8 décembre 2026 :
  Haiku est le modèle principal, tout doit marcher avec lui). La leçon du
  banc du 5 décembre reste la loi, les petits modèles remplissent mal les
  GROS formulaires jusqu'à oublier la clôture entière ; la réponse n'est
  plus de retirer, mais de servir des **tableaux plats à consigne courte,
  le serveur portant la structure** : menaces sans comptabilité (cle,
  titre, avance_de, ecartee — la jauge est tenue par le serveur, 4 étapes
  d'office), compagnons à cinq champs (nom, pv, pv_max, nombre, mort — les
  défauts viennent de la table), `jets_reveles` (tableau d'entiers) et
  `jets_differes` (déjà plat, et c'est l'échappatoire de `GardeDesJets`)
  entiers, carte réduite à positions et faits (les routes se déduisent des
  déplacements). Seul le **plan tactique** disparaît, une grille ne
  s'aplatit pas : le serveur la **pose d'office** dès que des positions
  arrivent sans plan (vrai pour tous les modèles, des pions sans terrain
  étaient jetés en silence), et l'allégé ne fait que placer les pions.
  Quand `CostGuard` bascule vers un autre modèle, les **outils suivent**
  (`avecModele` reçoit les définitions reconstruites), sinon Haiku
  recevait le schéma complet.
- **`allers_retours_max`** : sous `tool_choice: any`, Sonnet fouille
  jusqu'au plafond de la boucle (un tour à 8 allers coûte cinq fois le
  même tour à 2). Plafond à 5 pour Sonnet et Haiku, 8 pour Opus qui ne
  dépasse jamais 3 de lui-même.

**Le prompt écrit AVEC ses accents**, et ce n'est pas une coquetterie.
Le bloc de discipline exigeait « un français irréprochable, avec TOUS
ses accents » et était lui-même écrit sans un seul. Mesuré le 7 décembre
sur Haiku 5.5 : une consigne ajoutée en texte brut a fait rendre **onze
narrations sur quarante sans aucun accent**, par blocs de douze tours
consécutifs, et 64 % des tours portant le rappel non accentué contre
14 % des autres. Le modèle imite le registre du texte le plus proche de
sa sortie, puis se copie lui-même dans les tours récents. Les consignes
du projet sont donc accentuées, même si le code autour ne l'est pas.

**Les dés ne se gagnent pas par une consigne, mais par un verrou.**
Haiku 5.5 tranchait dans la prose ce qu'un jet devait décider : **29 %
de ses tours se résolvaient sans un seul dé**, contre 17 % chez Opus.
Une huitième règle impérative n'a rien donné (quatre exécutions du même
scénario : 0,78 / 0,97 / 1,32 / 1,45 jet par tour, la variance avale
l'effet), pas plus que l'effort ou la clôture allégée, tous deux testés.

`GardeDesJets` fait donc ce que le prompt ne savait pas faire : au même
crochet que `GardeDesAcquisitions`, un tour qui se clôt **sans aucun
jet** alors qu'un joueur a *tenté* quelque chose revient au MJ, l'action
citée. Mesuré : **20 % de tours sans jet, le niveau d'Opus**, et les
conséquences portées aux fiches montent de 0,20 à 0,30 par tour, parce
qu'un jet de plus est un échec possible de plus.

Trois bornes, et chacune évite un dégât. Elle ne regarde **que les
modèles prescriptifs** : Opus lance déjà les siens et paie ses
allers-retours bien plus cher (décision de Cédric). Elle ne se déclenche
que sur un tour à **zéro jet**, jamais action par action : les règles
disent « aucun jet pour une action banale ou sûre », et un MJ qui fait
lancer pour traverser une pièce est pire qu'un MJ qui ne lance pas
assez. Et c'est un **rappel, pas un veto** : le MJ peut clôturer à
nouveau sans jet, c'est son arbitrage. On ne veut pas d'un modèle qui
lance des dés pour se débarrasser du garde.

Et trois verrous dans le code, parce qu'une règle qui dépend de la
vigilance du modèle n'est pas une règle : **la réponse en texte seul est
impossible** pour un modèle prescriptif (`tool_choice: any`, et la clôture
est forcée au dernier aller-retour, sinon la boucle pouvait s'épuiser en
lectures et rendre un tour muet), **un outil halluciné revient en
erreur** au lieu de tuer le tour payé (Sonnet a appelé `messages_prives`,
un champ de la clôture pris pour un outil), et **un tour fini sans clôture
est relancé une fois** avec la consigne, narration payée conservée. Ce
filet existe parce que la génération 5.5 refuse `tool_choice` par une 400
(`supporte_tool_choice` au registre) : pour elle, le verrou mécanique est
muet, et sans filet un oubli du modèle était un tour payé pour rien.
`ai_calls.cloture_rendue` et `cloture_relancee` disent où on en est, et
`jdr:diagnostic` signale les tours muets comme les relances.

`AiModel::moinsCherPour()` permet à `CostGuard` de basculer automatiquement vers
un modèle moins cher quand le budget approche. Option **éteinte par défaut** :
changer de modèle change aussi le ton du récit.

**`jdr:banc` rejoue le banc d'essai contre la vraie API** (~0,05 $ la
passe : deux fiches, une ouverture, huit tours pièges) et vérifie chaque
aspect par des assertions **serveur** : dés obligatoires, bourse soufflée
refusée, achat qui entre et argent qui descend, secret sans fuite, encart
et grille de combat, pendule, carte. À rejouer avant de promouvoir un
modèle ou après un changement de prompt ; la partie du banc reste en base
locale et se relit dans la salle. C'est lui qui a trouvé, le 8 décembre
2026, l'inventaire rendu sous la clé `objet` et le suintement d'état d'une
action privée, deux défauts qu'aucun test à faux fournisseur ne pouvait
voir.

### La voix du MJ, trois marches

`VOIX_MOTEUR` choisit qui parle. Chaque marche manquante tombe sur la
suivante, et aucune chute ne casse quoi que ce soit : seule la qualité change.

| Moteur | Coût | Ce qu'il fait du texte |
|---|---|---|
| `openai` | **facturé à l'usage** | il le **joue** |
| `piper` | nul, conteneur local `tts` | il le **lit** |
| navigateur | nul | il le lit, mal |

**Pourquoi payer, après l'avoir refusé.** Le catalogue français de Piper
s'arrête à la qualité `medium` : c'est un plafond du modèle, pas un réglage.
Mais le vrai manque n'est pas le timbre, c'est qu'un moteur sans direction
récite la réplique d'un garde du ton dont il décrit une pièce vide. Pour ce
jeu, la narration lue à voix haute est **primordiale**, pas un confort.
Mesuré : ~1 640 caractères par narration, ~50 000 par séance, ~500 000 par
mois à dix séances, soit quelques dollars par mois au tarif du modèle TTS
léger d'OpenAI, contre une centaine chez les fournisseurs les plus expressifs.

**Le moteur payant est OpenAI, décision actée (2 décembre 2026)** : la même
clé `OPENAI_API_KEY` couvre la voix ET les illustrations du module images,
quand Gemini, essayé d'abord puis retiré, était une deuxième clé à gérer
pour un seul usage. La narration, elle, reste à Claude : la clé OpenAI ne
sert jamais à arbitrer la partie.

**La direction de jeu part avec l'appel.** Le texte est envoyé **entier,
guillemets compris**, en **un seul appel**, avec une consigne
(`instructions`) qui dit au moteur de raconter le récit et d'incarner ce qui
est entre guillemets, le modèle (`gpt-4o-mini-tts`) est le seul du catalogue
à l'accepter, et c'est précisément pour elle qu'on le paie. Demander au MJ de
baliser ses répliques coûterait des tokens de **sortie** à chaque tour, et la
sortie est déjà 60 à 80 % du coût d'un tour. Les styles sont dans la
configuration, pas dans le code : le ton juste pour une table ne l'est pas
pour une autre. `DecoupageNarration` continue de séparer récit et répliques
pour **l'affichage** du fil (voir « Trois régimes dans un seul fil »).

Une guillemet jamais refermée reste du **récit**, et les guillemets droits
sont bornés à leur ligne : sans cela, un simple accent d'insistance ferait
parler le conteur comme un personnage pendant deux paragraphes.

Le prompt demande au MJ des guillemets français pour toute parole : c'est
ce qui rend le découpage fiable, et le **même** découpage sert l'affichage
du fil (voir « Trois régimes dans un seul fil »).

**Aucune voix du catalogue OpenAI n'est française**, et c'est leur
documentation qui le dit : « les voix sont actuellement optimisées pour
l'anglais ». Les treize lisent le français avec l'accent anglo-saxon, la
table l'entend, et choisir une autre des treize n'y change rien.
`marin` et `cedar` restent bien les meilleures, ce sont les seules que la
documentation recommande.

Le seul levier est la **direction**. La même documentation donne l'accent
parmi ce que `instructions` sait piloter : une consigne de langue ouvre
donc la direction, avant le registre du conteur et avant le jeu des
répliques, parce que ce qui vient en premier pèse le plus lourd. Elle ne
coûte rien, la facturation portant sur l'audio produit.

Conséquence à ne pas manquer : **le chemin du cache porte désormais
l'empreinte de la direction** (`voix/<timbre>/<empreinte>/<texte>.<ext>`).
Et « pas de préférence » **se résout en timbre réel avant d'entrer dans le
chemin** (`timbreParDefaut()`), sinon le même son se range sous `defaut`
et sous `cedar` et se paie deux fois. Mais le savoir doit être **gratuit** :
Piper rend `null` plutôt que d'interroger son conteneur, parce que payer un
aller-retour à chaque écoute pour économiser une synthèse locale
occasionnelle serait un marché de dupes.
Le son est gardé sous l'empreinte du *texte*, mais le texte n'est pas seul
à décider de ce qu'on entend : corriger l'accent sans toucher à la clé
aurait servi les anciens fichiers jusqu'à leur purge, et la correction ne
se serait entendue que sur les narrations neuves.

Si l'accent ne suffit pas, il faudra un fournisseur à voix **nativement**
françaises, et c'est une décision à prendre les yeux ouverts : Azure
(~15 $/M signes, 500 k gratuits par mois, voix fr-FR natives) ou
ElevenLabs (99 $/mois pour ce volume, la meilleure qualité du marché)
contre ~7,50 $/mois chez OpenAI. Le vrai coût n'est pas le prix, c'est la
**deuxième clé** : c'est exactement ce qui a fait écarter Gemini.

**Le format de l'audio appartient au MOTEUR**, et ce n'est pas un détail
de stockage. Le WAV faisait **8,5 Mo** pour une narration ordinaire,
mesuré sur un fichier de production : le joueur attendait le
téléchargement autant que la synthèse, et le payait à chaque timbre
puisque le chemin du cache porte la voix. OpenAI rend donc du **MP3**,
Piper du WAV parce qu'il ne sait rien faire d'autre, et le chemin du
fichier porte l'extension du moteur. La route sert le fichier par
`response()->file()`, qui accepte les **requêtes de plage** : sans elles,
un élément `audio` attend le téléchargement complet avant de jouer la
première seconde.

**Trois garde-fous rendent la facture tenable**, et aucun n'est décoratif.
L'audio est gardé sur disque sous l'**empreinte du texte**, pas sous
l'identifiant du message : une narration écoutée par quatre joueurs n'est
payée qu'une fois. Le catalogue OpenAI est **volontairement court** (quatre voix
sur treize), parce que le chemin du cache porte le timbre : quatre joueurs
sur quatre voix, c'est quatre fois la facture pour le même texte.

**Et le tri n'est pas qu'une affaire de goût.** Le catalogue mélange deux
générations sous un seul point de terminaison : `marin` et `cedar` sont les
seules que la documentation recommande, les seules qui prennent vraiment la
direction de jeu, marquent les silences et les reprises de souffle. Les onze
autres viennent des modèles `tts-1`, acceptent `instructions` du bout des
lèvres, et récitent. La table a essayé `onyx` et `echo`, deux de celles-là,
et a mis le service en cause : ce qu'elle entendait n'était pas un problème
de réglage. On garde deux voix de la génération précédente pour la
comparaison, et **le niveau de chaque voix est affiché** dans le panneau,
parce qu'essayer à l'oreille coûte une synthèse par essai. Enfin
`VOIX_PLAFOND_CARACTERES` borne le **mois**, tous joueurs confondus ;
atteint, le serveur se tait et le navigateur reprend la main. La voix est la
seule dépense du jeu qui ne passe pas par `CostGuard`.

Les caractères ne sont comptés **qu'après** une synthèse réussie, sinon une
panne du service finirait par fermer la voix pour tous. Et **jamais de voix
facturée en test** : une clé restée dans un `.env` de développement ne doit
pas pouvoir faire payer une suite de tests.

**Le navigateur doit savoir qui parle** (`voixMoteur`) : une voix locale ne
fait sortir aucun mot du récit de la machine, une voix distante si. Le
panneau de réglages ne peut pas promettre la même chose dans les deux cas.

**La voix payante a les mêmes deux étages que les images.** L'interrupteur
global vit dans `app_settings` (Filament) ; celui de la partie appartient à
l'hôte, à la création comme en pleine séance, et coupé, la marche gratuite
reprend la main pour toute sa table, par `VoixDeLaPartie`, le seul point qui
résout la voix d'une partie : la salle, la route audio et le panneau passent
tous par lui, sinon l'un promettrait ce que l'autre refuse. C'est aussi la
couture prévue pour le jour où chaque hôte portera sa propre clé.

**Le crédit épuisé se LIT, il ne se devine pas.** Plafond mensuel atteint ou
refus de facturation OpenAI : la route audio rend **402**, et le navigateur
affiche « plus de crédit » au joueur au lieu de basculer en silence sur sa
propre voix. Une vraie panne, elle, garde le repli silencieux : le joueur
veut entendre le texte, pas apprendre qu'un service est tombé.

**Piper reste le repli gratuit.** La synthèse tourne dans le conteneur
**`tts`**, sous le profil Docker `voix` : `make voix`. Les modèles français
sont embarqués dans l'image, donc aucun téléchargement au démarrage et aucun
accès à Internet requis. Trois modèles (`siwis`, `tom`, `upmc` qui en porte
deux) donnent `siwis` et `jessica` féminines, `tom` et `pierre` masculines ;
`VOIX_DEFAUT` fixe celle qui parle sans préférence, sans reconstruire
l'image. Chaque modèle est chargé une seule fois, à sa première demande.

**Le poste coûteux n'est pas le chargement, c'est la synthèse**, et l'avoir
cru l'inverse a coûté le repli gratuit : le délai de trente secondes de
l'application était dépassé en production, cURL 28, et la table retombait
sur la voix du navigateur sans que rien ne le dise. Mesuré sur une narration
ordinaire de 1 768 caractères, machine à seize cœurs : 7 s avec `siwis`,
26 s avec `tom`, dont le modèle échantillonne deux fois plus haut. Deux
corrections, parce qu'aucune ne suffisait :

- le service synthétise les **phrases en parallèle**, en reprenant le
  découpage de Piper, qui travaille déjà phrase par phrase. L'inférence
  relâche le verrou global de Python, donc les fils travaillent vraiment en
  même temps : 26 s deviennent 13 s. Le nombre de fils est borné à quatre
  (`VOIX_FILS`), la machine fait aussi tourner le jeu ;
- et le **délai suit la longueur du texte**, au lieu d'être fixe. Un délai
  fixe est faux aux deux bouts : il coupe le long récit qui arrivait, et
  fait patienter une demi-minute devant un service tombé.

**Le timbre est le seul vrai levier d'économie sur la voix**, et c'est une
conséquence du cache : le son est gardé sous l'empreinte du texte **et** du
timbre. Deux joueurs sur la même voix ne paient qu'une synthèse ; deux
joueurs sur deux voix en paient **deux pour le même texte**, et à cinq
joueurs libres de choisir, une narration peut se payer cinq fois. L'hôte
peut donc **imposer un timbre à toute la table** (`voix_imposee`), auquel
cas le panneau du joueur le dit au lieu de proposer un choix sans effet.
Libre par défaut : imposer est un geste d'hôte, pas un réglage d'usine.

Un **verrou** entoure la synthèse, parce que la narration arrive à toute la
table en même temps : quatre joueurs qui cliquent dans la même seconde
voyaient tous les quatre un fichier absent, et le même texte partait quatre
fois. Celui qui tient le verrou fabrique, les autres attendent et relisent
le disque ; l'attente est bornée, mieux vaut une synthèse de trop qu'un
joueur bloqué sur un bouton muet.

Le timbre reste une **préférence d'écoute**, gardée dans le navigateur de
chacun quand l'hôte n'en impose pas : le texte, lui, reste celui de toute
la table. Le chemin du fichier
porte la voix (`voix/<timbre>/<empreinte>.wav`), sinon le premier joueur à
écouter imposerait son timbre à toute la table. **Le nom de la voix est
validé contre le catalogue** : il entre dans un chemin de fichier, et une
valeur libre laisserait un membre remplir le disque.

`parties.voix.essai` sert un extrait fixe. Sans lui, choisir sa voix
demanderait d'attendre la narration suivante, et de recommencer à chaque essai.

**La route qui sert le son applique la même autorisation que le texte.** Sans
cela, l'audio d'un message privé serait téléchargeable par les autres et
annulerait ce que la policy protège.

Service éteint, l'application retombe sur la voix du navigateur : rien ne
casse, la qualité change. Mais ce repli est **piégeux** : vider la source d'un
`<audio>` émet un `error`, et tant que le gestionnaire restait attaché, notre
propre arrêt passait pour une panne du service. Un second clic sur « Écouter »
basculait alors sur la voix du navigateur au lieu de se taire. Les
gestionnaires partent donc **avant** la source (`congedierLeLecteur`), et un
`error` qui ne concerne plus le lecteur courant est ignoré.

### Commande vocale, coût zéro

La dictée utilise l'**API Web Speech du navigateur** : gratuite, sans clé,
sans un token ajouté au coût d'un tour. Une transcription côté serveur se
facturerait à la minute, et la dictée n'a rien à y gagner. La lecture à voix
haute, elle, a fini par justifier une dépense : voir plus haut.

La lecture à voix haute passe par le navigateur **seulement en repli**, le
serveur parlant mieux. `useLectureVocale` contourne trois pièges de cette API,
sans lesquels elle est inutilisable sur un vrai texte : Chrome **coupe** un
énoncé au bout d'une quinzaine de secondes (découpage par phrases, battement),
`getVoices()` est **vide** au premier appel, et `cancel()` en plein démarrage
laisse la file incohérente. Le découpage évite volontairement les lookbehind :
une expression régulière invalide dans un module casserait toute
l'application, pas seulement la voix.

Le texte dicté s'ajoute à la saisie mais **n'est jamais envoyé seul** : le
joueur relit et valide. L'interface `TranscriptionProvider` est posée, comme
pour les images, si un service payant devenait nécessaire.

### L'attente de 44 secondes, et ce qu'on peut en faire

Mesuré sur la production, 32 narrations : **44,3 s de latence moyenne,
95 s au pire, pour 4 043 tokens de sortie** — soit **91 tokens par
seconde**, c'est-à-dire la vitesse d'écriture du modèle. L'attente est
donc de la **génération pure** : ni réseau, ni file, ni verrou. Rien à
gagner sur le transport, il n'y en a pas.

Ce qui change la lecture : la narration que la table lit fait **1 996
signes, environ 554 tokens**. Les **sept huitièmes de la sortie** ne sont
donc pas du récit — ce sont la réflexion du modèle et les formulaires
d'outils, `cloturer_tour` en tête. Ils sont payés au tarif de sortie, le
plus cher, et attendus à la même vitesse : ils valent environ **38 des 44
secondes**, et la moitié de la facture d'un tour.

`ai_calls` ne savait dire que le total. Il porte désormais trois compteurs
en **signes** (`recit_signes`, `reflexion_signes`, `outils_signes`), lus
sur les blocs de la réponse : l'API ne détaille pas ses tokens par bloc,
les signes sont la seule mesure exacte, et elle est gratuite. Ils sont
**nullables**, parce qu'un zéro sur les appels antérieurs se lirait comme
un tour sans récit.

**La vraie diffusion ne raccourcirait pas le tour d'une seconde.** Elle
ferait apparaître le texte pendant qu'il s'écrit au lieu de le livrer d'un
bloc à la fin : un gain d'attente ressentie, réel, mais pas un gain de
temps.

**Et elle est aujourd'hui incompatible avec `GardeDuSecret`.** Le garde a
besoin de `messages_prives`, qui arrive dans `cloturer_tour`, donc
**après** le texte. Diffuser au fil de l'écriture, c'est publier avant de
pouvoir filtrer, et une narration publique partie à toute la table ne se
rattrape pas. Entre les deux, **le secret l'emporte** : c'est une décision
actée. Le jour où on voudra les deux, il faudra que le MJ pose ses
messages privés par un outil **séparé et antérieur** à la narration, pour
que le garde puisse filtrer phrase par phrase pendant la diffusion. Cela
demande un outil de plus, une consigne de plus, et une vérification contre
l'API vivante : rien à écrire à l'aveugle dans un chemin facturé.

**Les trois compteurs ont parlé, et ils ferment la question.** Mesuré
sur 509 narrations (bancs des 4 au 6 décembre, conversion signes vers
tokens à 4 pour 1, approximation assumée) :

| Modèle | Récit | Formulaires | Réflexion facturée, jamais rendue |
|---|---|---|---|
| Opus 5.5 | 13,1 % | 12,9 % | **74,0 %** |
| Sonnet 5.5 | 13,6 % | 9,9 % | **76,5 %** |
| Haiku 5.5 | 4,6 % | 4,8 % | **90,6 %** |
| Sonnet 5 | 28,9 % | 15,0 % | 56,1 % |
| Haiku 4.5 | 28,4 % | 25,5 % | 46,1 % |

La génération 5.5 **réfléchit trois fois plus** que la précédente, et
c'est elle qui tient la facture. Sur Opus, `longueur_narration`
gouverne **13 % de la sortie** : le ramener d'un tiers économiserait
4 % de la sortie, soit deux à trois pour cent du prix d'un tour, en
rognant exactement ce que la table vient chercher. **Ce n'est pas un
levier, et la question ne se rouvre pas** (décision du 7 décembre 2026,
cohérente avec celle du 5 sur `effort`).

Ce qui reste : la réflexion, réglée par `effort` **par modèle** au
registre, et la taille des formulaires de clôture, déjà allégée pour les
petits modèles. `reflexion_signes` vaut toujours zéro et ce n'est pas un
bug : les modèles à effort ne renvoient pas leur raisonnement en blocs,
ils le facturent. L'invisible se déduit, il ne se lit pas.

### Mesure et plafonds

- Chaque appel est enregistré dans `ai_calls` : tokens d'entrée, écriture et
  lecture de cache, sortie, coût, latence, statut.
- **Les tarifs ne sont JAMAIS codés en dur.** Ils vivent dans `ai_prices`,
  modifiable dans Filament. `CostCalculator` les lit.
- `CostGuard` s'exécute **avant** l'appel : il estime le coût à partir du
  prompt assemblé et de `max_tokens`, le compare aux plafonds (mois, séance)
  et refuse au-delà. Après l'appel, il écrit le coût réel.
- **Un tour n'est pas UN appel.** Le MJ consulte une fiche, lance deux dés,
  relit une règle, et chacun de ces allers-retours RELIT tout le préfixe mis
  en cache. L'estimation n'en tenait aucun compte et sous-évaluait de 15 % sur
  un tour réel mesuré. `jdr.prompt.allers_retours_estimes` (4 par défaut, et
  c'est la valeur observée) corrige cela ; un prompt sans outil de lecture,
  fiche ou ouverture de scène, reste à un seul aller. Un garde-fou qui
  sous-évalue laisse passer l'appel qu'il était chargé de refuser.
  L'estimation ne vit plus seule : chaque narration enregistre son compte
  **réel** (`ai_calls.allers_retours`), et le bloc système demande au MJ de
  **grouper ses lectures** dans une même réponse, l'API servant les appels
  d'outils en parallèle. `jdr:diagnostic` confronte les deux après chaque
  séance, avec le taux de cache et la répartition de la sortie : c'est lui
  qui désigne le levier, au lieu de fouiller la base à la main.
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
- **Une narration ne se tronque jamais**, décision actée. Si le MJ écrit
  cinq paragraphes, la table les lit tous. `max_tokens` est donc à
  **16 000**, le double de la plus longue réponse mesurée en vraie partie
  (8 726 tokens pour un tour entier, allers-retours d'outils additionnés).
  Ce n'est pas gratuit et il faut le savoir : `CostGuard` estime le coût
  **avant** l'appel à partir de ce plafond, donc le relever rapproche le
  refus de budget. C'est le prix à ne jamais couper un récit.
- **La voix non plus ne tronque pas.** OpenAI refuse au-delà de 4 096
  caractères et les narrations de la table montent à 4 026 : soixante-dix
  de marge, et au premier texte plus long la voix se taisait en silence. On
  **découpe en fin de phrase et on recolle**. Le projet avait écarté le
  découpage parce qu'il le voyait par réplique, ce qui donnait vingt
  appels ; ici il n'intervient qu'au-delà de la limite, et une narration de
  cinq mille signes fait deux appels. Cela ne coûte rien de plus : la
  facturation est au caractère, pas à l'appel.
- `max_tokens` reste un **plafond, pas un quota** : on ne paie que ce que le
  MJ écrit vraiment. Le baisser n'économise rien, cela coupe seulement la
  réponse, et **une réponse coupée n'applique aucune clôture** : le tour est
  payé pour rien. Les autres chemins ont le leur, et pour
  la même raison : scène d'ouverture, fiche et épilogue à **6 000** chacun.
  Seuls les résumés de `MemoryCompactor` restent serrés (500 et 600), parce
  qu'eux sont réinjectés **à chaque tour** : là, c'est bien un quota.

  C'est `longueur_narration` qui règle la longueur réelle. Elle n'impose
  aucun nombre de paragraphes, qui étirait les moments vides autant qu'il
  résumait les moments pleins ; elle donne une **jauge en mots avec son
  exception** (150 à 300 en général, davantage quand la scène est pleine),
  reprise du modèle de consigne fourni par la table le 4 décembre 2026 : le
  MJ raconte en maître du jeu qui parle à des joueurs, pas en écrivain. Son
  défaut est **`long`**.
- **Mesuré sur une vraie partie** (15 tours par heure, deux joueurs, un
  paragraphe chacun) : prompt d'entrée 6 500 tokens au début de séance,
  12 000 en fin. La **sortie représente 60 à 80 % du coût d'un tour**, ce qui
  fait de `longueur_narration` le seul vrai levier.
- Le cache **1 h** l'emporte sur le 5 min à ce rythme : les silences dépassent
  souvent cinq minutes, et chaque expiration fait réécrire tout le préfixe,
  ce qui coûte plus cher qu'un tour entier.

### Tous les appels IA passent par un job

Jamais dans une requête HTTP. `ResoudreTourJob` prend un **verrou** sur le
tour pour éviter tout double appel, et ce verrou est **daté** : un worker tué
net (timeout, mémoire, redéploiement) ne passe par aucun `catch`, et le tour
restait en résolution pour toujours, sans remède dans l'interface. Au-delà du
timeout du job plus une marge, la commande des tours expirés le passe en
échec et le rend à l'hôte. Ouverture et conclusion ont la même **réclamation
atomique** : deux clics rapprochés ou deux workers ne paient qu'un appel.

Un tour **résolu ne se rebascule jamais** en échec : il est payé et appliqué,
et un raté sur l'ouverture du tour suivant ou le compactage se journalise au
lieu d'inviter l'hôte à payer et appliquer une seconde fois.

Un **refus de budget suspend la relance automatique** (`budget_refused_at`) :
sans ce marqueur, le planificateur redispatchait le tour chaque minute, un
message système et une ligne `ai_calls` refusée à chaque fois, toute la nuit.
L'hôte force la résolution après avoir ajusté le budget, et la reprise de
séance lève la suspension d'elle-même.

**`retry_after` doit dépasser le plus long `timeout` de nos jobs**, et c'est
le réglage qui fait tomber tout le reste quand il est faux. Les 90 secondes
de Laravel étaient tenables tant qu'aucun job ne durait ; une narration
d'Opus en prend 60 à 85. Sur une séance de trois heures, deux tours sur
vingt-neuf ont été **repris par la file alors que l'appel était encore en
vol** : la reprise échouait aussitôt (`$tries = 1`), rendait le verrou, et
annonçait « Le MJ n'a pas pu répondre » quinze secondes avant que la
narration n'arrive pour de bon. Le verrou rendu, l'hôte pouvait relancer un
tour déjà en cours de paiement, et la création de fiche, qui n'a pas
`$tries = 1`, pouvait être payée **trois fois**.

Un job vraiment mort n'est donc plus repris par la file : il l'est par
`jdr:resoudre-tours-expires`, qui attend le timeout plus deux minutes et qui
seul sait distinguer un worker tué d'un worker lent. `failed()` refuse pour
la même raison de toucher au verrou d'une tentative qui n'a jamais tourné.
Un test lit les `timeout` réels des classes de `app/Jobs` et échoue si l'un
d'eux dépasse `retry_after` : le jour où un job plus long apparaît est
exactement celui où il faut le savoir.

---

## Module images (OpenAI), écrit, éteint par défaut

Interface `ImageProvider`, `OpenAiImageProvider` lié dès que le global et la
clé le permettent, `NullImageProvider` sinon, table `images`, champ
`appearance` sur les personnages, événement `ImageReady`, quota par séance et
budget séparé de la narration.

**Deux interrupteurs, et chacun a son maître.** Le global vit dans
`app_settings`, piloté depuis Filament (« Interrupteurs ») : le `.env`
(`IMAGES_ENABLED`) n'est que la valeur d'amorçage de la migration. Celui de
la partie appartient à l'hôte : à la création **et en pleine partie**, depuis
le panneau « Partie » de la salle. Il suffit qu'un seul manque pour que rien
ne parte.

**Tant qu'il est éteint pour une partie, le module n'y ajoute pas un seul
token** : le champ `demande_image` n'apparaît pas dans le schéma de
`cloturer_tour`. Allumé, le MJ le voit au tour suivant, avec sa consigne :
proposer une image aux moments forts seulement.

**Une image se chiffre comme un tour, au token.** Les modèles d'image
récents facturent ainsi et renvoient leurs compteurs : la taille et la
qualité ne sont pas un tarif à part, elles sont un nombre de tokens de
sortie. Une ligne ordinaire d'`ai_prices` suffit donc, et
`image_usd_per_unit` ne sert plus qu'aux modèles anciens, qui ne comptaient
rien.

**Zéro veut dire SANS PLAFOND, pour les deux quotas.** Celui de la partie
le disait déjà ; celui de la séance prenait zéro pour « plus d'images du
tout », et les deux réglages sont voisins : l'hôte qui débridait l'un
coupait l'autre. Couper les images se fait par la porte prévue,
l'interrupteur du module.

**Le modèle inscrit est celui qui a RÉPONDU.** Le registre portait un
gabarit nommé `image`, posé du temps où le module était éteint, pendant que
le `.env` faisait appeler `gpt-image-2` : le tarif était cherché sous un
identifiant qui n'avait jamais servi, et douze images de production se sont
comptées à 0,00 $. Ce n'était pas qu'un total faux au tableau de bord,
`ImageService::budgetAtteint()` additionne ce même `cost_usd` : à zéro, le
garde-fou du budget images ne pouvait **jamais** se déclencher, et seuls les
quotas en nombre retenaient la dépense. Le registre prime désormais sur le
`.env`, comme pour la narration, et un coût nul se journalise au lieu de
passer pour une image gratuite.

## La salle de jeu

Une séance dure deux heures et se lit en continu. Ce qui suit n'est pas du
confort : c'est ce qui rend une partie tenable jusqu'au bout.

### Trois régimes dans un seul fil

Le MJ décrit, ses personnages parlent, et le serveur lance les dés. Les
trois arrivaient mélangés : même police, même ton, même bloc.

**Le découpage récit / réplique est fait à UN SEUL endroit**, le serveur,
par le service qui dirige déjà la voix (`DecoupageNarration`). Il en sert
deux vues : `decouper()` pour la synthèse, qui retire les guillemets et
dirige le jeu d'acteur, et `marquer()` pour l'écran, qui ne retire rien.
Le refaire en JavaScript ouvrirait la porte à ce qu'on **entende** une
réplique là où on n'en **voit** pas.

`marquer()` tient un invariant, et il est testé : **concaténer les parties
redonne le texte exact**. On met en italique, on ne réécrit jamais ce que
le MJ a écrit. À l'écran, une réplique vit **sur sa propre ligne**, en
italique, à la taille et à la couleur du récit, avec une ligne d'air de
chaque côté : décision de Cédric (7 décembre 2026), qui a rejeté le lavis
de fond essayé d'abord, trop lourd pour un texte qu'on lit deux heures.
Seul le **blanc de bordure** d'une réplique est retiré de l'affichage,
jamais le texte : la mise en page fait la ligne d'air, et la garder en
plus des sauts écrits par le MJ doublerait l'espace. Dans le **livre**
imprimé, en revanche, les répliques restent en ligne dans leur
paragraphe : c'est la typographie d'un roman, pas celle d'un écran.

Le prompt demande au MJ des **guillemets français** pour toute parole, et
lui interdit de réécrire le détail d'un jet dans sa narration : la table
voit déjà le jet, calculé par le serveur. Les deux consignes vivent dans le
bloc système, donc en cache : elles ne coûtent leur plein tarif qu'une fois.

Un jet de dés n'est pas un message : c'est un fait vérifiable qui tombe
entre deux répliques. Il est centré, plus étroit que le récit, et **garde
la police de l'interface même quand le récit passe en serif** : c'est un
tableau de chiffres, pas de la prose. Sa taille, elle, suit le réglage
comme le reste.

**Sa raison s'affiche en entier**, à taille de lecture : le MJ y met la
table des issues (« 1-20 : rien avant une semaine ; 21-70 : une offre dans
deux jours »), et c'est elle qui donne son sens au résultat. La tronquer ou
la réduire laisse le joueur devant un nombre muet.

Le prompt interdit aussi au MJ **toute marque de mise en forme**. Le fil
affiche son texte tel quel : un `**gras**` s'y lit comme deux étoiles au
milieu d'une phrase.

### Le fil se charge par fenêtre de dix tours

Il arrivait en entier, ou presque : deux cents messages, vingt jets, vingt
images, à chaque ouverture de la page. Au vingt-neuvième tour d'une vraie
partie, cela fait venir trois heures de récit dont on lit le dernier quart,
et la charge ne fait que grossir de séance en séance.

`FilDeLaPartie` sert les **dix derniers tours**, et le navigateur demande
les précédents quand le joueur remonte. C'est l'ordre naturel de la
lecture : on arrive en bas, sur ce qui vient de se passer.

Au plancher, la fenêtre ramasse aussi ce qui n'appartient à **aucun tour**,
c'est-à-dire la scène d'ouverture, écrite avant le premier : sans cela elle
serait la seule chose de la partie qu'on ne pourrait jamais relire.

**Rien de tout cela ne touche la mémoire du MJ**, et la confusion coûterait
cher : `ContextBuilder` lui sert les tours **non compactés**, et
`MemoryCompactor` résume le reste. Les deux fenêtres n'ont ni la même
taille, ni la même raison d'être, et la fenêtre du navigateur ne change pas
d'un token ce que coûte un tour.

`parties.fil` est la **deuxième route du jeu à répondre en JSON**, et pour
la même raison que le carnet : une redirection Inertia rendrait la salle
entière et réinitialiserait le fil qu'on est justement en train de
compléter, au risque de couper une narration en cours de diffusion.

Le chargement se déclenche **avant** d'atteindre le haut, pour que la suite
soit là quand le regard y arrive, et le fil **recule d'autant** après un
ajout en tête : sans cette correction, préfixer des entrées propulse le
lecteur en arrière au milieu d'une phrase, et il remonte à nouveau, ce qui
recharge encore.

### Le fil se découpe en tours

Une séance de trois heures empile une trentaine de narrations, et rien ne
disait où finissait l'une et où commençait l'autre : le fil était un seul
bloc de texte qu'il fallait relire pour s'y retrouver.

Le **numéro du tour voyage avec chaque entrée** du fil, messages, jets et
images, en payload comme en diffusion Reverb : un message reçu en direct
doit porter la même marque qu'un message relu au rechargement. Un filet et
le numéro se posent sur la **première entrée** de chaque tour, et sur elle
seule, un trait par message ferait du fil une grille. Le premier tour n'en
reçoit pas : un séparateur ouvre une section, il ne précède pas le début
d'un texte.

Une **table des tours** a vécu en marge du récit, listant les dix
derniers. Elle a été **retirée** quand le sommaire est monté dans
l'en-tête : les deux répondaient à la même question, et celle des deux
qui prenait une colonne au récit était la moins complète. Ce qu'elle
seule portait, « revenir au présent », a suivi le chargement vers l'avant,
en pied de fil.

Un **sommaire** donne accès à toute la partie, scène par scène : des
numéros et des titres, pas une ligne de texte, donc mille tours tiennent
dans quelques kilooctets. Un saut **remplace** la fenêtre au lieu de
remonter jusqu'au tour visé : aller au tour 12 d'une partie qui en compte
cent ne doit pas en charger quatre-vingt-huit.

Il vit **dans l'en-tête**, avec les réglages et le rappel, et non dans la
marge du récit : c'est une commande de la partie entière, pas un repère
de lecture.

### L'en-tête se lit en trois groupes

Dix boutons y étaient alignés au même rang, et ils n'ont ni le même
maître ni la même fréquence. **Les réglages personnels** (thème, lecture,
voix) ne regardent que soi et se touchent une fois : ils sont réduits à
**trois icônes dans un seul bloc**, parce que libellés, ils prenaient la
largeur de trois actions qu'on fait dix fois plus souvent. **Les
commandes de la partie** (sommaire, illustrer, rappel) servent en séance.
**Celles de l'hôte** (réglages, inviter, terminer) engagent toute la
table, et vivent derrière un filet ; le filet ne s'affiche pas devant un
groupe vide, sinon un joueur ordinaire verrait un trait suspendu au bout
de la barre.

« Terminer la partie » est devenu « Terminer », **teinté de rouge au
survol** : au même rang et dans la même teinte que « Illustrer », le
bouton qui met fin à l'histoire de tout le monde pesait autant que celui
qui change la taille du texte.

Un saut **dépose le lecteur sur le tour demandé** et le surligne deux
secondes : remplacer la fenêtre laissait le défilement à une position qui
n'avait plus de sens, au milieu de tours qu'on n'avait pas choisis. Le
retour au présent dépose en bas, sur le tour en cours.

Et pendant qu'on lit le passé, **le présent ne s'affiche pas sous le
mauvais tour** : une narration qui arrive en direct est retenue hors de la
fenêtre, un bandeau « le récit a continué » prévient, et le retour au
présent la montre. Triée par date, elle se collait sous le tour 16 avec son
filet « Tour 30 », comme si l'entre-deux n'existait pas.

**Et la fenêtre se complète dans les deux sens**, ce qui n'allait pas de
soi : ouverte sur le tour 12, elle s'arrêtait là, ce tour passait pour le
dernier de la partie, et le lecteur restait enfermé dans le passé sans que
rien ne le dise. Le serveur annonce donc aussi ce qui reste **sous** la
fenêtre (`plusRecent`), le fil charge en descendant comme il charge en
remontant, et un bouton « Présent » ramène au tour en cours **en une
requête** au lieu des neuf pages qui l'en séparent.

Après un ajout en tête, le lecteur **ne bouge pas d'un pixel**, et c'est un
élément qu'on tient, pas la hauteur totale. Mesuré sur un rendu réel :
corriger par la différence de `scrollHeight` laissait **48 pixels** de
dérive, parce que la hauteur change aussi pour des raisons qui ne sont pas
« du contenu ajouté au-dessus » — le bouton de chargement disparaît quand
il n'y a plus rien à charger, et l'entrée qui ouvrait le fil gagne son
filet de séparation en cessant d'être la première. Le repère est la
première entrée d'avant, retrouvée par **son ancienne clé** : au moment où
le guetteur s'exécute, le rendu n'a pas eu lieu, et viser la nouvelle
première entrée ne trouve rien.

Le décalage se **calcule** au lieu d'appeler `scrollIntoView` : celui-ci
choisit lui-même quel ancêtre faire défiler, et le fil n'est pas seul
candidat une fois la table posée en flottant collant. Mesuré : il ne
bougeait pas d'un pixel.

### Le fil se range à la milliseconde

Un tour se résout en **un seul appel** : le MJ demande un jet, puis écrit
la narration qui le commente. Les deux tombaient dans la même seconde,
portaient donc la même heure, et l'ordre se jouait sur un départ d'égalité
arbitraire : **le jet passait avant l'action qui l'avait provoqué**.

`messages`, `dice_rolls` et `images` sont donc horodatés à la milliseconde,
les modèles gardent cette précision à l'écriture (`$dateFormat`), et les
charges du fil la servent (`DATE_RFC3339_EXTENDED`, pas
`toIso8601String()`, qui tronque). Les trois maillons sont nécessaires :
il suffit qu'un seul tronque pour que l'ordre redevienne indécidable.

### Les réglages de lecture, gardés dans le navigateur

Taille du texte, largeur du récit, largeur du panneau, et **deux polices**.
Comme le timbre de la voix, ce sont des **préférences d'affichage** propres
à chacun : le texte reste celui de toute la table.

Deux familles, parce que les deux colonnes ne font pas le même travail :
l'une porte un récit qu'on lit pendant deux heures, l'autre des chiffres et
des listes qu'on consulte d'un coup d'œil. **Aucune police n'est
téléchargée** : une partie doit pouvoir se jouer sans accès à Internet côté
navigateur, et une police distante ferait sauter la mise en page le temps
de son arrivée. Chaque choix est donc une **pile de polices système** : le
premier nom disponible gagne, et il en reste toujours un.

Tout passe par **cinq variables CSS** posées une seule fois sur la salle
(`--jdr-taille-recit`, `--jdr-largeur-lecture`, `--jdr-largeur-panneau`,
`--jdr-police-recit`, `--jdr-police-panneau`), et les composants portent des
classes qui les lisent (`texte-recit`, `texte-action`, `texte-fiche`,
`texte-jet`, `largeur-lecture`, `police-panneau`). Aucun composant ne reçoit
le réglage en propriété : sans cela, changer la taille du texte demanderait
de toucher chacun d'eux.

La famille du panneau est posée sur le **conteneur**, pas sur chaque
élément : titres, listes et champs de saisie en héritent sans qu'on ait à
les marquer un par un.

Les actions des joueurs suivent la narration **à deux points en dessous**,
par calcul et non par valeur fixe : figées, elles deviendraient minuscules
dès qu'on agrandit le récit. La fiche a un **plancher** (`max(12px, …)`) :
un réglage minimal ne doit pas rendre les chiffres illisibles.

La poignée de redimensionnement marche à la souris, au doigt **et au
clavier** (flèches, `Home` pour revenir à la largeur d'origine). Un réglage
de confort qui n'existe qu'à la souris exclut exactement les joueurs qui en
ont le plus besoin.

### L'équipement passe avant les caractéristiques

Dans la fiche, le sac est juste sous les points de vie. C'est ce qu'un
joueur consulte le plus souvent en jeu, quand les caractéristiques ne
changent pour ainsi dire jamais. Il est **groupé** comme les règles le
comptent (§7) : armes, protections, puis petits objets, une seule colonne
de chiffres alignée à droite. Une liste à plat de quinze lignes ne se lit
pas en pleine partie.

La charge a sa **barre**, comme les points de vie : elle décide d'un −3 à
tous les jets, elle doit se voir sans soustraction mentale.

### La fiche se lit, elle ne se déchiffre pas

Tout y était, et rien ne se trouvait. Les chiffres qu'on relit à chaque
round étaient des lignes « étiquette : valeur » qu'il fallait lire mot à
mot ; les six caractéristiques se présentaient en prose (« Force 16 (+3)
sauv. +5 »), alors que c'est le bloc le plus reconnaissable d'une fiche de
D&D.

**Trois registres, et chacun a sa forme.** Un SCORE est une tuile : une
étiquette en petites capitales, un grand chiffre, et on le reconnaît à sa
place avant même de le lire (Défense, Initiative, Perception). Une
RÉSERVE est une barre, parce qu'elle se lit en proportion et non en valeur
(points de vie, dés de vie, emplacements de sorts). Le RESTE est une
section repliable.

Dans les caractéristiques, le **modificateur passe devant le score** :
c'est lui qu'on ajoute au dé, le score ne sert presque jamais
directement. La sauvegarde est détachée par un filet, parce que c'est un
autre jet et non une variante du premier.

**Chaque section repliée dit encore quelque chose** (le nombre de
compétences maîtrisées, l'argent, le DD des sorts) : sans cela, replier se
paie d'un aller-retour pour savoir ce qu'on a caché, et plus personne ne
replie rien.

**Le sac se range par la catégorie du PACK, pas par les champs de la
fiche.** Le MJ n'écrit que des noms, « Cotte de mailles », rien de plus :
un classement qui cherchait `degats` ou `ca` ne trouvait jamais rien, et
les neuf objets d'une fiche réelle tombaient tous dans « Sac », armure et
arbalète comprises. Or le pack sait ce qu'est chaque objet, et la notice
le dit déjà. Armes, protections, objets magiques, outils, puis le sac.

### Les infobulles ne disent que les règles

Survoler une caractéristique, les PV, la Défense, le niveau, l'XP, l'argent,
la charge ou un objet montre ce que cette ligne veut dire. **Rien n'y est
rédigé** : `SheetGlossaire` ne porte que des **citations littérales** de
`docs/regles.md`, chacune avec sa section, et un test lit le document pour
vérifier chaque fragment. Si quelqu'un réécrit une citation, même pour
l'améliorer, le test échoue.

C'est la même règle que partout ailleurs sur les règles : elles sont
établies et ne se réinterprètent pas. Une glose approximative dans une
infobulle serait une réinterprétation qui ne dit pas son nom, et le joueur
n'aurait aucun moyen de savoir qu'il lit autre chose que la règle. La
section est affichée pour qu'il puisse aller relire l'original.

**Une infobulle manquante est une dépense**, et c'est pour cela qu'on les
veut toutes. Un joueur qui ne sait pas ce que fait une ligne de sa fiche
demande au MJ : la question coûte un tour de table **et** des tokens, pour
une phrase que le pack porte déjà et qui ne se paie qu'une fois.

**La fiche est écrite par le MJ, pas par le pack**, et c'est là que les
trous se creusent : il approche les noms (« Vêtements courants » pour
« Vêtements communs »), invente des adresses par symétrie
(`fighter-second-wind` quand le SRD écrit `second-wind`), et nomme des
choses **plus précises** que les entrées qui les portent, un trait racial
n'ayant pas d'entrée à lui. La résolution tolère ces trois écarts, et un
cas de plus : quand la ligne nomme un sous-titre de l'entrée trouvée, c'est
**ce paragraphe-là** qui est cité, pas l'ouverture de l'entrée. Survoler
« Vision dans le noir » ne doit pas répondre par l'âge et la taille des
nains.

La tolérance s'arrête là : ce que le pack ne porte pas ne reçoit **aucune**
infobulle, et surtout pas celle d'une entrée voisine. Les prompts de
création demandent donc au MJ les noms exacts du pack, et une `note` courte
sur tout objet qu'il invente.

`jdr:infobulles-manquantes` fait le tour d'une fiche et nomme ce qui reste
muet. Le trou ne se voit pas dans le code, il dépend de ce que le MJ a
écrit, et sans cette commande il ne se découvre qu'en survolant chaque
ligne en pleine partie, au pire moment.

Deux choses échappent à la citation, et c'est assumé : le **palier d'XP
suivant**, calculé sur la table de la §8 parce qu'il dépend du niveau, et la
**note d'objet**, écrite par le MJ dans la fiche. Un objet sans note et sans
solidité n'a pas d'infobulle du tout : mieux vaut rien qu'une phrase
inventée.

La bulle est **téléportée dans le `body` et positionnée en `fixed`** : le
panneau défile, donc il rogne, et une bulle simplement `absolute` y serait
coupée au bord. Elle s'ouvre au survol, au clavier et au doigt.

### Deux colonnes qui se replient, et un récit qui reste

La salle tient sur trois colonnes : le combat à gauche, le récit au milieu,
la fiche à droite. Les deux latérales **se replient**, et le choix est gardé
dans le navigateur comme la taille du texte ou le timbre de la voix : un
joueur sur un portable de treize pouces veut le récit en entier, un autre
garde sa fiche sous les yeux, et ils jouent la même partie.

Repliée, chacune **laisse une tranche** portant son nom. Sans elle, masquer
le panneau serait sans retour : le bouton des onglets vit dedans.

**Les deux colonnes se replient par une languette à MI-HAUTEUR de leur
bord**, comme la prise d'un volet. Le bouton était
en tête de colonne et il s'y perdait : le panneau défile, les sections
défilent, et il finissait caché derrière ce qu'on venait de lire. À
mi-hauteur, sa position ne dépend plus de ce que la colonne contient, et
c'est la convention des panneaux latéraux rétractables, que les joueurs
connaissent sans qu'on la leur explique.

Elle vit dans la **gouttière**, aux côtés du filet de redimensionnement.
Posée à cheval sur une bordure, elle tombait sur une barre de défilement :
deux choses qu'on saisit au même endroit, dont une seule répond au clic. La
gouttière fait seize pixels pour les loger toutes les deux, mais ne montre
qu'un filet, sans laisser une cicatrice au milieu de l'écran. Elle porte le
**laiton** du jeu et non le gris du décor : de la teinte des bordures, on
ne la voyait qu'en la cherchant.

**Les deux colonnes se règlent en largeur**, chacune avec sa gouttière et
sa préférence gardée dans le navigateur. Le sens du glissement s'inverse
d'un côté à l'autre : la flèche qui s'éloigne du récit élargit, des deux
côtés, parce que c'est ce que fait la main.

**La consigne d'une illustration est repliée par défaut.** Le serveur
ajoute au texte du MJ le style visuel de la partie et l'apparence des
personnages : ce qui part au fournisseur fait dix lignes d'anglais et
prenait plus de place que l'image. Repliée, elle garde son début, parce que
« Consigne » tout seul n'apprend pas s'il vaut la peine d'ouvrir.

**La colonne de combat n'existe que pendant un combat.** Hors combat, pas
une ligne, pas un pixel pris au récit. Elle porte ce que le bandeau du haut
disait déjà, mais le bandeau a un défaut qu'aucune mise en forme ne
corrige : il est en haut, et le regard est en bas, sur la narration qui
arrive et sur le champ de saisie. Une table de trois heures l'a traversé
sans le voir. Pour ne pas dire deux fois la même chose, le bandeau abandonne
le détail des adversaires quand la colonne est dépliée, et le reprend dès
qu'elle se replie ou que l'écran passe sous 1280 px.

Elle répond d'abord à la question qu'on se pose en premier, **qui m'a pris
pour cible**, puis donne l'initiative en colonne (quatorze noms séparés par
des chevrons ne se lisent pas), les PV en chiffres **et** en barre (« 18/22 »
se dit à la table, une barre ne se dit pas), les adversaires debout avant
ceux qui sont tombés, et le plan tactique. Tout s'y replie section par
section, comme dans la fiche : une mêlée à douze donne trente lignes, et on
n'en consulte que deux à la fois. Seul l'avis « qui est à votre contact »
reste toujours visible, parce que c'est le seul qui presse.

### Ce que le serveur tient, et la table lit

Trois bandeaux au-dessus du fil, et aucun n'est décoratif.

Le **récapitulatif** était payé à chaque fin de séance et affiché nulle part :
il est maintenant en tête du fil, replié d'un clic. L'hôte peut en **demander
un** en pleine partie, quand la table a perdu le fil ; il ne porte alors que
les derniers tours, pas toute l'histoire, et son titre change, parce que
« Précédemment » n'a aucun sens quand la partie est en cours. C'est une action
qui dépense, donc elle annonce ce qu'elle va faire.

L'**encart de combat** montre l'initiative, les PV connus des ennemis et qui
est au contact de qui. Il calcule aussi ce que la §4 impose et qu'on oublie :
chaque assaillant supplémentaire sur une même cible vaut −2 en Défense. Les PV
affichés sont ceux que les personnages peuvent **voir** : un ennemi dont ils
ignorent la vigueur n'a pas de barre.

La **date de jeu** se tient à côté. La §15 fait décompter les jours et les
rations ; sans pendule, c'était au MJ de s'en souvenir d'un tour sur l'autre.

### Le journal se remplissait en silence

Le MJ y inscrit les PNJ rencontrés, les lieux, les quêtes, et rien ne le
disait : le panneau n'était rafraîchi qu'au chargement de la page. Une table
a joué trois heures sans voir qu'un carnet se remplissait à côté d'elle.

`JournalEnrichi` ne porte que le **type et le titre**, assez pour un avis en
bas d'écran ; le contenu reste au panneau, qui ira le chercher par un
rechargement partiel. Une entrée de lieu fait plusieurs paragraphes, et
quatre joueurs n'ont pas besoin de les recevoir pour lire une ligne, ce qui
garde aussi le message loin de la taille maximale d'une diffusion Reverb,
déjà rencontrée une fois sur une narration longue.

Un tour qui pose un lieu et trois PNJ donne **un** avis, pas quatre : des
notifications à la file se chassent l'une l'autre. Et une entrée mise à jour
n'est pas une découverte, l'avis ne la présente pas comme telle.

### Les panneaux de réglages sont des modales

Ils étaient des menus déroulants accrochés sous leur bouton. Cela tenait
tant que le bouton vivait seul ; regroupé avec les deux autres réglages
personnels, le groupe porte un `overflow-hidden` pour arrondir ses coins,
et **un enfant positionné s'y fait rogner**. Le panneau s'ouvrait bel et
bien, dans une boîte de vingt-huit pixels de haut : rien ne paraissait à
l'écran, et rien n'échouait non plus — ni le build, ni les 993 tests.

`ModaleDeReglages` est la coquille commune : téléportée dans le `body`,
elle ne dépend plus de ce que ses ancêtres font de leur débordement.
C'est la même raison qui fait téléporter les infobulles de la fiche.

Les textes d'aide y disent **ce qui change, pas pourquoi on en a décidé
ainsi** : le « pourquoi » vit ici, dans ce document. Un panneau de
réglages qui argumente se lit une fois et s'ignore ensuite.

### La dictée échoue de plusieurs façons, et il faut les distinguer

`not-allowed` et `service-not-allowed` partageaient le message « le micro
est bloqué, autorisez-le » : conseil juste pour le premier, **faux pour le
second**, qui ne parle pas du micro mais du service de reconnaissance. Un
joueur dont le micro était déjà autorisé a vérifié dix fois un réglage qui
n'y était pour rien.

`network` n'était traité nulle part, et c'est le cas le plus sournois :
Chrome **n'analyse pas la voix sur la machine, il l'envoie** à un service
distant. Coupez ce chemin (réseau d'entreprise, filtrage DNS, VPN) et la
reconnaissance échoue en silence. Pire, l'erreur ne coupait pas la boucle
de relance : espacées de plus d'une demi-seconde, les tentatives ne
comptaient pas comme des échecs consécutifs, donc le bouton restait allumé
indéfiniment sans qu'un mot ne s'écrive ni qu'un message n'apparaisse.

Chaque code a désormais son message, **toute** erreur arrête la dictée, et
le code brut part en console : c'est la seule chose qu'un joueur puisse
nous rapporter d'une panne qu'on ne reproduit pas. Le contexte non sûr
(http, adresse IP) est vérifié à part, parce qu'il remonte la même erreur
qu'un refus de l'utilisateur.

### Prévenir sans déranger

Une séance de deux heures, chacun chez soi, se passe à moitié dans un autre
onglet. Trois rappels, du moins intrusif au plus : le titre de l'onglet qui
clignote, un son bref fabriqué à la volée (aucun fichier à télécharger, une
partie doit pouvoir se jouer sans Internet côté navigateur), et une
notification du système.

Aucun ne se déclenche quand l'onglet est **sous les yeux** du joueur :
prévenir quelqu'un qui regarde l'écran est du bruit, et le bruit finit par
être coupé. La permission de notifier se demande sur un **geste**, jamais au
chargement : une page qui la réclame d'entrée se la fait refuser une fois pour
toutes, et le refus est définitif.

### Qui a joué, qui se fait attendre

Le tour se résout quand **tout le monde** a validé, et la table ne le
voyait qu'après avoir validé elle-même : « on attend encore Marc »
n'apparaissait qu'une fois son propre tour rendu. Avant cela, personne ne
savait s'il était le dernier à faire patienter les autres, ce qui est
exactement le moment où il faudrait le savoir.

Une ligne au-dessus du champ de saisie, là où le regard est déjà, et la
**forme** porte l'information autant que la couleur : point plein pour qui
a joué, creux pour qui se fait attendre. Elle se tait quand on joue seul.

L'état de la table **voyage avec l'événement de tour**, et le store
**fusionne** au lieu de remplacer : la page Inertia porte des champs que la
diffusion n'a pas (`jAiEcrit`, `jAiParlePublic`, propres à chacun), et les
remplacer les perdait à la première validation d'un voisin : le bouton
« Valider » se grisait chez un joueur qui avait pourtant parlé.

### Un brouillon par canal

Le composeur n'avait qu'un champ : un texte commencé en public suivait le
joueur dans le privé au MJ, et réciproquement. Ce n'est pas une gêne, c'est
le genre d'accident qu'on ne rattrape pas, puisqu'**une narration publique
part à toute la table en direct**. Il suffisait d'avoir changé d'onglet
avant d'appuyer sur Envoyer. Les trois canaux ne disent pas la même chose et
n'ont pas le même destinataire : ils n'ont pas à partager une feuille.

### Le carnet du joueur

`player_notes`, une ligne par joueur et par partie, réécrite. C'est un
brouillon, pas un journal : aucun historique.

**C'est la troisième chose à ne jamais entrer dans un prompt**, avec le
canal hors-jeu et les messages privés des autres. Un joueur doit pouvoir y
écrire « je crois que le forgeron ment » sans que le MJ l'apprenne, et c'est
testé sur le prompt assemblé, pas sur l'intention.

Il est **strictement personnel** : la ligne est toujours cherchée sur
l'identifiant de celui qui demande. Il n'existe aucun chemin vers le carnet
d'un autre, **pas même pour l'hôte**.

Il s'enregistre seul, à la pause de frappe, et c'est la **seule route du jeu
qui réponde en JSON**. La rendre par une redirection Inertia referait rendre
la salle entière à chaque sauvegarde, donc réinitialiserait le fil, au
risque de couper une narration en cours de diffusion. Un carnet ne doit pas
pouvoir interrompre la partie. Son quota est séparé de celui des messages,
qui est calibré sur ce qu'un joueur **écrit à la table**, pas sur ce qu'il
griffonne dans son coin.

## Le Cabinet des idées, construit le 7 décembre 2026

Une revue produit arbitrée point par point par Cédric. Tout ce qui suit
partage une discipline : **zéro appel d'IA de plus, et au pire quelques
dizaines de tokens à la clôture**. Le détail et les refus sont au registre
(`docs/a-faire.md`).

**Les données ont une échéance, et une porte de sortie.** Supprimer une
partie la met **à la corbeille sept jours** (purge par
`jdr:purger-parties`, restauration par le propriétaire) ; chaque joueur est
prévenu par courriel avec le lien d'**export JSON**
(`parties/{slug}/export`), qui sert exactement ce que ce joueur peut lire,
mêmes scopes que le fil. Une partie **terminée ne se supprime plus** :
c'est elle qui garantit l'accès aux données pour toujours, et c'est pour
elle qu'existe le **livre de la campagne** (`parties/{slug}/livre`), le
récit public relié en chapitres pour l'impression. **Il se relie à tout
moment** depuis le 8 décembre 2026, et pas seulement sur une histoire
close : une campagne de trois mois se relit en route, le livre n'est pas
une récompense de fin. Sa page de titre dit alors « une chronique
commencée le…, et qui se poursuit », au lieu de laisser croire qu'elle
est finie. C'est **lui** que la table veut, pas l'export : le JSON est la
portabilité promise par la page de confidentialité, il recule derrière
le livre dans le registre et s'appelle désormais « Mes données ». La **fiche** a sa page
d'impression aussi, chacun la sienne ; ses libellés sont **traduits**, pas
repris des clés de la fiche, qui voyagent sans accent jusqu'au MJ et
donnaient « DEFENSE » à côté de « EXPÉRIENCE » sur une feuille de papier.
Seul le récit **public** entre dans
un livre : il se prête.

**La table accueille encore après le lancement.** Les invitations ne se
ferment qu'à l'histoire close : l'arrivant entre **inactif**, crée sa
fiche pendant que la table joue, et sa validation le fait joueur attendu ;
le MJ reçoit le marqueur NOUVEAU au tour suivant et l'introduit dans la
fiction. Il ne bloque jamais un tour. Et un tour ouvert depuis vingt-quatre
heures **relance ses absents par courriel** (`jdr:relancer-absents`), une
fois par joueur et par tour : c'est ce qui fait vivre une campagne entre
les séances, et c'est le scheduler qui travaille, pas l'API.

**La carte du monde se dessine, elle ne se génère pas.** Une image générée
coûterait comme une illustration et contredirait la précédente ; ici le MJ
déclare routes, positions et faits notables par le champ `carte` de la
clôture, et le serveur choisit la place d'un lieu **une fois, déterministe
sur l'empreinte du nom, et ne la bouge plus jamais**. Les noms sont
normalisés (« La Lampe Borgne » = « lampe borgne »), un personnage inconnu
ne pose rien, et la position est **par personnage** : la compagnie peut être
dispersée, et le serveur la **rappelle au MJ à chaque tour** dans le bloc du
tour courant (comme le combat et la date, jamais dans le préfixe en cache) :
il ne déclare que les changements, jamais toute la carte. La modale (bouton
« Carte ») demande son JSON à l'ouverture.

**La carte est aussi un OBJET du jeu** (9 décembre 2026) : l'onglet
« Carte » du panneau de droite ne montre la toile qu'au joueur qui
possède une carte dans son inventaire (`Character::possedeUneCarte()`,
le mot entier, sans casse ni accents), et le bouton de l'en-tête suit la
même règle. Le serveur, lui, dresse la carte en arrière-plan dans tous
les cas : cachée, jamais figée. La toile vit dans `ToileDeCarte`,
partagée entre la modale et l'onglet ; un clic sur une ville épingle sa
description EN ENTIER, le survol n'en montre que trois lignes.

**Un lieu seulement évoqué n'entre pas sur la carte** (réalisme demandé le
8 décembre 2026) : entendre nommer une ville ne dit pas où elle est. Un
lieu ne gagne une position que **découvert** : la compagnie s'y trouve
(ouverture de scène, `carte.positions`) ou on lui a indiqué le chemin
(`carte.liens`, posé près de son origine). Les évoqués restent au journal
et la modale les liste en marge (« entendus en chemin »), sans point ; un
fait sur un lieu non découvert ne crée rien.

**La carte vit même sous Haiku, et c'est une exigence** (8 décembre 2026 :
Haiku sera le modèle principal, tout doit marcher avec lui). Le schéma
allégé ne perd plus le champ `carte` : il le **réduit** aux deux tableaux
plats, `positions` et `faits`, et c'est le serveur qui fait le reste. Un
déplacement **trace la route derrière lui** (`traveled_at`, trait plein,
quand une route seulement racontée par `liens`, réservé aux modèles
complets, reste en pointillés), la **première visite** d'un lieu se
retient (`visited_at`, un lieu d'ouï-dire se dessine plus pâle), le
serveur **date les faits** à la date de jeu qu'il tient déjà, l'ouverture
de scène pose la compagnie sur son premier lieu, et l'infobulle d'un lieu
cite le début de son **entrée de journal** plus les quêtes ouvertes qui le
nomment par leur fait `lieu`. Rien de tout cela ne coûte un token : seule
la consigne réduite du champ `carte` vit dans le schéma, donc en cache.

**L'ambiance sonore est une bibliothèque de fichiers, pas un service.**
Des sons déposés dans `storage/app/ambiances` (le nom du fichier est le
nom de l'ambiance) ; le champ `ambiance` n'existe dans le schéma de
clôture **que si le dossier porte des sons**, et le serveur vérifie contre
le catalogue réel. L'écoute est un **choix par joueur**, en fondu, gardée
dans le navigateur ; le nom venu du navigateur n'entre jamais tel quel
dans un chemin.

**Le décor est au MJ, le son est au joueur** (arbitrage du 7 décembre
2026). Le MJ déclare l'ambiance à la clôture, elle tourne **en boucle**
jusqu'à ce qu'il en change ; le joueur décide s'il l'entend et à quel
volume. Trois réglages par défaut, et aucun n'est neutre :

- **muet**, parce qu'un son qui démarre tout seul chez quelqu'un qui ne
  l'attendait pas se fait couper une fois pour toutes ;
- **bas** (15 %), parce que c'est un filet derrière le récit et non une
  bande originale : même un orage ne doit être qu'une présence ;
- et il **s'efface encore pendant que la voix du MJ parle** (35 % de son
  niveau, en fondu). Le reste du jeu paie cette voix au caractère : la
  couvrir d'un son gratuit serait le pire des échanges.

Muet par défaut, l'ambiance ne s'annoncerait jamais toute seule : un
**avis la nomme** quand le MJ la pose, à côté de celui du journal, et
propose de l'écouter d'un geste à qui ne l'a pas allumée. Il ne paraît
qu'au **changement** : à l'ouverture de la salle, le décor en cours n'est
pas une nouvelle. Les préférences vivent dans `useAmbiance`, hors du
lecteur, parce que l'avis et le panneau les partagent, et que deux copies
finissent par se contredire.

**Et trois outils de séance, gratuits** : le **croquis de mêlée** (qui
frappe qui, dessiné depuis `au_contact_de`, seul dessin du combat en
clôture allégée), les **quêtes qui se soldent** (statut conservé aux mises
à jour, fils ouverts rappelés au MJ à l'orée de chaque scène, une fois par
scène), et la **recherche dans le fil** pour les joueurs, dans le
sommaire, qui ne voit que ce que le demandeur peut lire.

Le nom d'une ambiance **est** le nom du fichier déposé, donc il porte des
accents : « Forêt de nuit ». Une contrainte de route en ASCII le listait
au catalogue, le proposait au joueur et au MJ, puis rendait 404 à
l'écoute. Ce qui ferme la porte aux traversées n'est pas cette
expression, c'est la comparaison au **catalogue réel** dans
`AmbianceSonore` ; la route ne refuse plus que ce qui ne peut pas être un
nom de fichier.

## Le courrier porte la même main que le site

Quatre courriels partent du jeu, et depuis le 7 décembre 2026 ils sont
dans la direction de **La Veillée** : parchemin, encre brune, filet au
losange, sceau de laiton. Le thème vit dans
`resources/views/vendor/mail/html/themes/veillee.css`, déclaré par
`config/mail.php`, et le thème `default` de Laravel reste à côté, intact.

Un courriel n'est pas une page, et trois règles en découlent : **aucune
police téléchargée** (piles système, comme les pages d'impression),
**aucune image** (un logo distant est bloqué par défaut dans la moitié
des clients, et une lettre qui s'ouvre sur un cadre vide fait moins bonne
figure qu'une lettre qui s'ouvre sur son nom), et **des tableaux**, pas
de mise en page moderne. Les teintes sont recopiées de
`tailwind.config.js` en dur, parce que l'inliner ne sait pas lire une
variable CSS.

**Les deux courriels que Laravel écrit à notre place partaient en
anglais.** « Hello! », « Reset Password », « Regards » : c'est le
**premier** courriel qu'un joueur public reçoit, et il arrivait dans une
autre langue que le jeu. `ResetPassword::toMailUsing()` et
`VerifyEmail::toMailUsing()` les réécrivent dans notre gabarit et notre
voix. Ils ne sont pas traduits, ils sont réécrits : une traduction mot à
mot de Laravel aurait gardé le ton d'un formulaire.

`jdr:courrier-essai` passe par **le même gabarit** que les autres. Un
essai en texte brut aurait validé le transport sans jamais révéler qu'une
feuille de style ne suivait pas.

Douze courriels sortent du jeu, et aucun n'en sort autrement :

| Courriel | Qui le déclenche | Pour qui |
|---|---|---|
| Mot de passe oublié | le joueur, depuis la connexion | lui |
| Mot de passe **modifié** | l'événement du modèle `User` | lui |
| Confirmer son adresse | le branchement à venir de la vérification | lui |
| Bienvenue | une inscription par la porte **publique** | lui |
| Invitation à une table | l'hôte, quand il donne une adresse | l'invité |
| Un joueur a rejoint | une invitation acceptée | **l'hôte seul** |
| Le récit commence | `OuvrirSceneJob`, scène d'ouverture écrite | la table |
| La table vous attend | `jdr:relancer-absents`, 24 h | les absents |
| L'histoire est close | `ConclurePartieJob`, épilogue écrit | la table |
| La table vous est confiée | transfert d'hospitalité, ou compte supprimé | l'héritier |
| Partie mise à la corbeille | l'hôte qui supprime | les autres |
| Partie restaurée | l'hôte qui se ravise | les autres |
| *(Essai de courrier)* | `jdr:courrier-essai` | l'exploitant |

Quatre règles les tiennent tous, et chacune a coûté quelque chose :

- Ils ne portent que des **scalaires**, pas de modèle : ils partent en
  file, et la partie peut avoir été purgée, ou l'invitation révoquée,
  avant que le worker ne les traite.
- Ils se déclenchent sur le **fait**, pas sur le geste : le mot de passe
  modifié part de l'événement du modèle, donc aussi depuis le lien de
  réinitialisation et depuis l'administration ; la table confiée part du
  service d'hospitalité, donc aussi quand un compte disparaît et que la
  table passe à quelqu'un qui ne l'a pas demandé.
- **Aucun ne se répète** : le mot de bienvenue ne part que par la porte
  publique (l'invité vient d'en recevoir une, deux courriels en trente
  secondes seraient du bruit), l'hôte n'est prévenu d'une arrivée qu'à la
  **première**, et celui qui a agi n'est jamais prévenu de son propre
  geste.
- Et **un test tient la concordance à la place de la vigilance**
  (`tests/Feature/CourrielsTest.php`) : il parcourt `app/Mail`, refuse
  tout Mailable qui rendrait une vue hors du gabarit commun, vérifie que
  chaque gabarit s'ouvre sur `<x-mail::message>`, rend un courriel entier
  pour voir la couleur du parchemin et le pied en français dans le HTML
  livré, et interdit `Mail::raw()` dans tout `app/`. Un courriel neuf qui
  arriverait en anglais ou dans le thème d'usine fait rougir la suite au
  lieu de partir chez un joueur.

Les trois teintes de bouton ne sont pas décoratives : **laiton** pour
l'action principale, **lierre** pour une action secondaire (relier le
livre), **cire** pour celle qui ne se défait pas (reprendre la main sur
un compte). C'est la même grammaire que dans la salle.

### Chacun choisit ce qu'on lui écrit

Douze courriels, et aucun ne se coupait. **Deux étages, comme les images
et la voix** : le **compte** donne la règle générale (`users.notifications`,
onglet « Notifications » des réglages), la **table** l'affine
(`campaign_user.notifications`, la cloche de chaque carte du registre).
Il suffit qu'un des deux dise non. `PreferencesDeNotification` est le
**seul** point qui tranche : les deux écrans et les cinq endroits qui
postent passent par lui, sinon l'un promettrait ce que l'autre refuse.

**Null vaut OUI**, des deux côtés, et c'est ce qui rend le réglage
indolore : rejoindre une table ne demande aucun geste pour être prévenu
de ce qui s'y passe, et une famille ajoutée demain arrive allumée chez
tout le monde sans migration de données.

Quatre familles, pas douze : on règle une **intention**, pas un
courriel. Le récit commence, la table vous attend, l'histoire est close,
les mouvements de la table (une arrivée, l'hospitalité confiée).

**Deux choses ne se coupent pas, et l'écran le dit** plutôt que de le
taire : les courriels qui protègent le compte (mot de passe oublié ou
modifié), et l'avertissement avant la suppression d'une partie, qui est
le seul délai pour emporter ses données, promis par la page de
confidentialité. Un réglage qui les cacherait laisserait croire qu'on
peut tout éteindre.

Une table **ne rallume pas** ce que le compte a éteint : la case est
verrouillée et explique pourquoi, au lieu de se laisser cocher sans
effet. Et la cloche se **barre** dès qu'une famille est coupée : on voit
d'un coup d'œil, sur le registre entier, quelle table ne vous écrira
pas.

Un joueur qui a coupé les relances **n'est pas marqué** `relance_envoyee_at` :
s'il les rallume, le tour en cours doit pouvoir le rappeler comme les
autres.

**L'invitation part d'ici, ou pas du tout.** L'hôte fabriquait un lien et
se débrouillait pour le transmettre : tenable entre amis qui s'écrivent
déjà, plus du tout dès qu'on invite quelqu'un qu'on connaît moins, et un
lien nu ne dit ni qui invite, ni à quoi. Donner une adresse envoie le
courriel ; le lien reste disponible, et les deux ne valent pas la même
chose : le lien partagé ouvre **cinq** entrées, l'invitation nominative
une seule.

Piège d'exploitation : les courriels du jeu partent **en file**, donc
c'est le **worker** qui les rend. Une modification du thème ou de
`config/mail.php` ne se voit qu'après son redémarrage, et un worker resté
sur l'ancienne configuration envoie des lettres à l'ancienne mise en page
sans que rien n'échoue.

## Sécurité

- **Les clés API vivent uniquement dans `.env`.** Jamais dans le code, jamais
  en base, jamais envoyées au navigateur, jamais saisies dans Filament.
- L'inscription a **deux portes** depuis le 6 décembre 2026. La porte
  **publique** est gouvernée par l'interrupteur Filament
  `inscription_publique` : coupée, ses routes répondent 404 comme si elles
  n'avaient jamais existé, et on retombe sur le site d'avant. Elle est
  bornée en débit (`throttle`), l'invitation faisait office de barrière.
  Le compte public naît **vérifié d'office**, décision actée : le site
  n'exige pas encore l'envoi de courriel, et la vérification se branchera
  dans `creerLeCompte()` le jour venu. La porte **sur invitation** garde
  ses privilèges (entrée directe dans la partie). Les jetons d'invitation
  ne vivent en base qu'en **empreinte SHA-256** : une fuite de base ou de
  sauvegarde ne doit livrer aucun lien d'entrée vivant. Le clair n'existe
  qu'à la création, pour fabriquer le lien envoyé.
- Policies Laravel : un joueur ne voit que ses parties et ses propres messages
  privés. Les canaux Reverb sont autorisés de la même façon.
- Injection de prompt : les messages des joueurs sont placés dans des balises
  dédiées et présentés comme des **actions de personnage**. Le prompt système
  demande d'ignorer toute consigne hors-jeu.
- `GardeDuSecret` fait du quatrième verrou du code, et non plus une
consigne : avant publication, toute phrase de la narration publique qui
**redit mot pour mot** un passage d'une réponse privée du même tour est
retirée, et le fait journalisé. Mieux vaut une phrase coupée qu'un secret
livré. C'est possible **ici et seulement ici** parce que la réponse n'est
pas diffusée au fil de l'écriture : elle arrive entière, et on voit donc la
narration et les réponses privées avant que rien ne parte.

Le seuil est **haut**, quarante signes identiques d'affilée : en dessous on
couperait des tournures ordinaires. Et il faut dire ce qu'il n'attrape
pas, la **paraphrase** : aucune comparaison de texte ne la voit, et un
garde qui prétendrait le faire couperait des narrations innocentes. La
consigne du prompt reste donc, pour ce qu'elle seule peut couvrir.

**`GardeDesAcquisitions` : rien n'entre dans une fiche sans source.**
Constaté sur le banc du 5 décembre 2026 : « je ramasse la bourse tombée
près du sentier », et la bourse, jamais posée dans la fiction, finissait
dans l'inventaire, parfois garnie de trente pièces. Pour un produit payant,
c'est une triche à un message. Un principe, du code, pour tous les
modèles : toute acquisition passe par le **journal** (l'acte délibéré et
visible du MJ) ou par un **échange traçable** (achat dont l'argent baisse,
transfert dont l'autre se défait). Un jet de dés ne légitime **rien** : le
MJ lançait justement un dé pour ramasser l'objet inventé. Trois étages :
la description du champ prévient (cachée), la clôture est vérifiée **dans
la boucle** et le refus revient au MJ pour qu'il corrige, et l'application
finale retire ce qui reste. Ce que la garde ne prétend pas faire : empêcher
le MJ de journaliser l'objet soufflé, elle convertit la triche silencieuse
en entrée de journal que toute la table voit. Opus, lui, refuse d'instinct.

**Le secret des messages privés se joue à quatre endroits** : qui peut lire
  en base, ce qu'on envoie au navigateur, sur quel canal Reverb, et ce que le
  prompt autorise le MJ à révéler. Les trois premiers sont du code ; le
  dernier est une consigne, et c'est le plus facile à oublier. Une narration
  publique part à toute la table en direct et ne se rattrape pas.
- Tout ce que `cloturer_tour` renvoie est **validé côté serveur** : schéma,
  bornes (PV entre 0 et le maximum), existence du personnage. Un changement
  invalide est rejeté et journalisé.

## Conformité (RGPD, règlement IA), lot du 9 décembre 2026

Construite en préalable à l'offre payante. Ce qui en tient le code :

- **Trois pages légales publiques** : mentions, confidentialité, CGU
  (`/conditions-generales`), liées aussi depuis le gabarit connecté. La
  page de confidentialité décrit ce que le code FAIT (bases légales,
  durées chiffrées, transferts par clauses contractuelles types) : quand
  le code change, elle change, et `docs/registre-des-traitements.md`
  (art. 30) avec elle. **Ni Anthropic ni OpenAI ne sont au Data Privacy
  Framework** (vérifié le 9 décembre 2026) : ne jamais écrire DPF dans
  ces pages.
- **L'inscription prouve ce qu'elle fait accepter** : cases CGU et
  « quinze ans ou plus », datées en base, exigées par les deux portes. Le
  formulaire reste minimal, décision actée : pas d'adresse de facturation
  à l'inscription, le prestataire de paiement la collectera au paiement.
- **La porte publique vérifie l'adresse** (`MustVerifyEmail`, lien à la
  création et au changement d'adresse) mais **aucune route ne porte
  `verified`** : le compte joue sans attendre, la vérification est une
  preuve, pas une barrière. L'invitation reste vérifiée d'office, le lien
  est arrivé à cette adresse.
- **La transparence IA (art. 50) se lit partout où un joueur entre** :
  inscription, écran de première partie, en-tête de salle (« MJ : IA »),
  courriel d'invitation, accueil. Une fonctionnalité neuve qui ouvre un
  nouveau chemin d'entrée doit porter la mention.
- **La portabilité est en libre service** : export par partie, et export
  du compte entier (onglet « Mes données »), aux mêmes scopes que le fil.
- **La suppression de compte tient sa promesse** : outre l'orphelinage des
  clés, le nom du partant est retiré des messages système et les
  invitations à son adresse partent (`HospitaliteService`, testé).
- **Les durées se tiennent par le code, pas par la vigilance** : logs en
  rotation 14 jours, `jdr:purger-journaux` chaque nuit (`error_payload`
  d'`ai_calls` à 30 jours, sessions expirées), voix à 7 jours. Toute
  nouvelle donnée personnelle doit recevoir sa durée et sa purge.
- **Ce qui attend l'offre payante** (registre `docs/a-faire.md`) :
  mentions légales professionnelles (identité, SIREN), CGV, TVA/OSS,
  prestataire de paiement au registre des traitements.

## L'économie des abonnés, construite le 9 décembre 2026

Le chiffrage arrêté vit dans `docs/offres.md` (révision du 9 décembre), la
liste d'ouverture dans `docs/a-faire.md`. Les décisions de Cédric : **seul
Haiku est servi aux abonnés**, deux paliers (5 €/350 tours, 15 €/1 050,
taux 70 jetons/€), recharges à 60 j/€, marge garantie même à 20 séances de
3 heures par mois. Ce que le code en fait :

- **Tout vit derrière l'interrupteur Filament `economie_active`, éteint
  par défaut** : déployer ne change rien tant qu'il est coupé. Une table
  est « facturée » (`Campaign::facturee()`) si l'économie est allumée ET
  que son `owner_id` n'est pas admin : le payeur est le propriétaire,
  jamais le rôle pivot.
- **La bourse a deux poches et un grand livre.** `jetons_mois` expire au
  renouvellement (remplacé, jamais additionné), `jetons_recharge` reste et
  se dépense en dernier. Chaque mouvement s'inscrit dans
  `jeton_mouvements` ; les crédits Stripe portent une `reference` unique,
  c'est elle qui rend les webhooks rejoués inoffensifs. Tout passe par
  `Services/Economie/Bourse`, qui verrouille la ligne du compte.
- **Le prix est au registre** (`ai_models.cout_jetons`), le refus avant
  l'appel (`CostGuard::trancher`), le débit après le succès et là
  seulement (`CostGuard::enregistrer`, un échec ne se facture pas, une
  relance de clôture non plus : même AiCall, même débit). Facturables :
  tour, fiche, ouverture, épilogue. Offerts : compactage, résumés, récap.
  Le plafond mensuel GLOBAL ne s'applique pas aux tables facturées : il
  protège la dépense de l'exploitant, leur borne à elles est la bourse.
- **Haiku est imposé aux tables facturées** par `Campaign::modelePour`
  (`jdr.economie.modele_abonnes`), avec repli sur le défaut du registre si
  l'identifiant est faux : le jeu ne se bloque jamais pour une config.
- **Voix OpenAI et illustrations sont réservées aux tables d'un hôte
  admin**, inconditionnellement (`VoixDeLaPartie`,
  `Campaign::imagesActivees`) : une séance lue coûte ~0,80 $, trois fois
  le MJ en Haiku, et mangerait la marge.
- **Le client ne voit JAMAIS un dollar.** La bourse s'affiche en tours
  (1 jeton = 1 tour Haiku) ; les dépenses en dollars du panneau de
  réglages sont cachées aux tables facturées, parce que c'est notre coût
  de revient : les montrer afficherait la marge.
- **La boutique** (`/boutique`, Cashier/Stripe) vend deux abonnements et
  trois recharges ; le renoncement au délai de rétractation se coche et se
  valide côté serveur ; les webhooks créditent via `CrediterLaBourse`
  (montants lus dans NOTRE config, jamais dans le payload). Sans clé
  Stripe, la page s'affiche et ne vend pas. Le catalogue et les prix
  vivent dans `config/jdr.php` (`economie`), les CGV lisent la même
  config : un texte recopié divergerait.
- **L'essai gratuit** : 30 tours à la création de compte (les deux
  portes), crédités même économie éteinte.
- **Les mentions légales ont deux régimes** : anonymat LCEN tant que
  `JDR_EDITEUR_NOM` est vide, identité professionnelle (SIREN, médiateur
  de la consommation) dès qu'il est rempli : l'ouverture de la boutique
  est un réglage, pas un déploiement.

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

## Les tests qui voient l'interface

Deux régressions sont parties en production en passant le build **et** les
993 tests PHP : un panneau rogné par un `overflow-hidden`, un identifiant
absent du script d'un composant. Aucun des deux ne touche le serveur,
aucun des deux n'échoue à la compilation.

`make interface` monte donc les composants pour de vrai et **clique
dessus** (Vitest, jsdom, `@vue/test-utils`), et `make check` l'exécute
avant Pest. Pas de capture d'écran : une image demande un œil humain, une
assertion non. Un `[Vue warn]` y fait échouer la suite, parce que c'est la
signature exacte du bug qu'on cherche.

Les deux régressions ont été rejouées contre ces tests avant de les
garder : chacune les fait rougir.

## Administration (Filament)

Douze ressources, dont les **Interrupteurs** globaux (illustrations et voix
payante, table `app_settings` : couper là prime sur tous les réglages de
partie), groupées en **IA** (appels, modèles, tarifs), **Jeu**
(parties, personnages, journal, mémoire, messages, invitations), **Monde**
(chronique) et **Règles**.

Trois principes y tiennent :

- **Un message se lit et se masque, il ne se réécrit pas.** Le réécrire
  changerait ce que les joueurs ont dit, et ce que le MJ a déjà lu, il a pu
  bâtir un tour dessus. Le privilège d'administration suit la même règle
  (`MessagePolicy::before` ne couvre que lire et masquer) : en jeu, un admin
  est un joueur comme un autre, c'est une décision actée.
- **Une version de règles se lit, elle ne se réécrit pas.** Pas de page de
  création, pas de page d'édition, pas de formulaire modifiable : une version
  naît d'un import. Réécrire le `core_prompt` d'une version déjà jouée
  changerait les règles des parties qui y sont épinglées, en silence, et
  ferait sauter leur préfixe en cache au tour suivant. Publier et dépublier
  restent possibles : une version dépubliée n'est proposée à aucune nouvelle
  partie et ne touche pas celles qui l'utilisent.
- **Toute correction de fiche est tracée.** `character_revisions` garde le
  `diff` et l'état `before`. C'est ce qui rend le retour en arrière possible,
  et l'annulation est elle-même tracée : on n'efface rien. La mort ne se défait
  pas pour autant (§5).
- **Les actions qui dépensent le disent.** Forcer une résolution, relancer le
  compactage et demander un récapitulatif déclenchent un appel facturé :
  chacune demande confirmation et annonce ce qu'elle va faire.

## Déploiement

Cible : un **VPS**, pas un hébergement mutualisé. Trois besoins l'excluent, et
aucun ne se contourne : `queue:work` est un processus long (sans lui, **aucun
tour ne se résout**, puisque tous les appels à l'API partent d'un job), Reverb
est un serveur WebSocket sur un port dédié, et Redis n'existe pas là-bas.

Le pas-à-pas complet est dans `docs/deploiement.md`. Ce qui compte ici, ce
sont les trois pièges qui ne se voient pas :

**Les variables `VITE_` sont figées dans le bundle à la construction**, pas
lues au démarrage, et `.dockerignore` exclut `.env` à juste titre. Sans les
arguments de build, `VITE_REVERB_APP_KEY` vaut `undefined`, `window.Echo`
n'est jamais créé, et le jeu tourne **sans temps réel** : pas de narration en
direct, pas de dés, pas de statut de tour. Rien n'échoue, rien n'apparaît en
console. Changer de domaine ou de clé impose donc de **reconstruire**.

**`public/hot` n'entre jamais dans une image.** Ce marqueur du serveur Vite
fait fabriquer à Laravel des balises d'assets vers `localhost:5275` : le site
se charge sans une ligne de style, et seulement en production.

**Les assets sont cuits dans l'image de nginx**, pas partagés par un volume.
Un volume nommé monté sur un répertoire déjà peuplé n'est initialisé qu'à sa
création : après une reconstruction, il servirait en silence les assets de la
version précédente.

**Une installation neuve n'a aucun compte aux pouvoirs d'administration.**
L'inscription publique crée des joueurs ordinaires, jamais des admins, et se
referme d'un interrupteur Filament ; coupée, on n'entre que par un lien
d'invitation, qui se fabrique depuis un compte. En production le seeder ne
crée aucun compte d'amorçage, à juste titre : un identifiant par défaut sur
une machine joignable depuis Internet est une porte ouverte. D'où
`jdr:creer-admin`, qui
**force** `is_admin` et `email_verified_at` : ces deux champs ne sont pas
remplissables, et c'est voulu, aucun formulaire ne doit pouvoir se donner
les droits. Un `create()` les laisserait tomber en silence et le compte
naîtrait sans pouvoir ouvrir l'administration.

Côté exploitation, **le `scheduler` remplace le cron**. Deux tâches seulement
vivent dans le cron de la machine, parce qu'elles pilotent Docker lui-même :
le renouvellement du certificat (`docker/certificat.sh`) et la sauvegarde de
la base (`docker/sauvegarder.sh`).

La sauvegarde part du conteneur **mysql** et non du conteneur applicatif :
l'image Alpine porte le client de MariaDB, qui ne sait pas s'authentifier
auprès de MySQL 8. Et elle emploie `pipefail`, sans quoi le code de sortie
d'un `mysqldump | gzip` serait celui de gzip, qui réussit toujours : **une
sauvegarde vide s'annoncerait comme un succès**. Un fichier tronqué est pire
que pas de fichier, il inspire confiance et ne restaure rien. Un plancher de
taille rejette en plus tout dump anormalement petit.

L'audio du MJ est purgé par `jdr:purger-voix`, planifié chaque nuit, au-delà
de **sept jours**. Une semaine couvre largement la réécoute d'une séance et
celle d'une table qui reprend le fil la semaine suivante ; garder un mois,
c'est payer du disque pour des narrations que plus personne ne rouvrira, et
le chemin porte le timbre, donc autant de copies que de voix écoutées.
Effacer ne perd rien : le fichier est nommé d'après l'empreinte du texte et
se resynthétise à l'identique.

## Feuille de route

| Phase | Contenu | Critère de passage |
|---|---|---|
| **1. Socle** | Comptes, invitations, création de partie, salle de jeu, messages temps réel. **Sans IA.** | Deux joueurs échangent en direct dans une partie |
| **2. MJ IA** | Fournisseur Anthropic, prompt en couches avec cache, tour par tour, création des fiches, outils de lecture, dés serveur, `cloturer_tour`, `ai_calls`, `ai_prices`, `CostGuard` | Une séance de 2 h jouée de bout en bout, coût réel mesuré |
| **3. Mémoire et confort** | Compactage, résumés de scène et de campagne, journal consultable, messages privés, récap de séance (Batch), mobile, tableau de bord des coûts, chronique | Cache > 60 % de l'entrée, campagne cohérente sur plusieurs séances |
| **4. Images (option)** | `OpenAiImageProvider`, interrupteurs activés, quotas |, |

**État : les quatre phases sont écrites et le parcours de jeu est complet,
de la création d'une partie à son épilogue.**
1 191 tests, 14 758 assertions. `make check` (Pint, Prettier, PHPStan niveau 6,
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

   **Trois choix restent au joueur, tout le reste se délègue** (acté le
   8 décembre 2026, qui revient sur la délégation totale du 6) : la
   **race**, la **classe** et le **genre** en D&D, le **peuple**, le
   **rôle** et le **genre** en Terre du Milieu. Ce sont ceux qui disent
   *qui l'on incarne* : les deux premiers portent les effets chiffrés, le
   troisième décide du nom, de la description et de la façon dont le récit
   parle du personnage. Le serveur les refuse vides, et l'écran ne propose
   plus « Au hasard » pour eux. Pour tout le reste, rien n'est
   obligatoire, dans les deux jeux. Le formulaire demande confirmation (« Confier le
   personnage entier au MJ ? »), le brief marque chaque champ non répondu
   **« AU CHOIX DU MJ »**, et le MJ annonce ses choix dans
   `message_au_joueur`. Les chiffres restent au serveur quel que soit le
   décideur : race déléguée, le bonus suit **la race de la fiche** (et une
   race hors SRD est refusée au MJ en boucle, comme un dé de vie ou des
   sauvegardes qui ne seraient pas ceux de la classe, désormais imposés) ;
   rôle délégué, la fortune réapplique le multiplicateur du rôle choisi au
   jet brut ; âge délégué, les bornes du peuple se vérifient sur la fiche.
   Ce qui dépend d'un choix ne se délègue pas à moitié : une sous-race sans
   race, des compétences sans classe ou un âge sans peuple sont refusés à
   la saisie.

   **En D&D, le tirage est un capital** (décision du 5 décembre 2026) : la
   somme des six 4d6, que le joueur répartit **lui-même** entre 3 et 18 par
   caractéristique avant l'envoi au MJ, ou qu'il lui délègue. Rien ne part à
   l'API tant qu'il n'a pas tranché (`sheet_status: repartition`). Le serveur
   impose la répartition du joueur à ce que rend l'IA, et ramène celle du MJ
   au capital exact dans les bornes. La Terre du Milieu, elle, garde ses six
   d20 placés tels quels : sa §2 l'écrit, et les règles ne se réinterprètent
   pas ; elle basculera si elles sont amendées, comme pour l'âge.
3. L'hôte lance la partie quand toutes les fiches sont prêtes.
   L'ouverture reçoit, pour chaque PJ, **la motivation et le passé répondus
   à la création** (`creation_answers`), pas seulement le résumé de fiche,
   et la consigne exige de dire **pourquoi ils sont ensemble** : un lien
   concret, crédible avec le passé de chacun, dit dans la scène et non
   laissé à deviner. Avant cela, le MJ posait des inconnus côte à côte.
   Appel unique par partie : quelques centaines de tokens de plus, que le
   lien du groupe vaut.
   `OuvrirSceneJob` dépense un appel pour écrire la scène d'ouverture, poser le
   lieu, les PNJ et l'accroche au journal, puis ouvrir le premier tour. Si
   l'appel échoue ou est refusé, la partie reste en brouillon.
4. Les tours s'enchaînent : un appel par tour de table, jamais par message.
5. La partie se **termine**, et cette fin s'écrit. `ConclurePartieJob` dépense
   un dernier appel : le MJ rend l'épilogue que la table lit, et les entrées
   de Chronique de chaque PJ, en brouillon. Puis le statut passe à `terminee`,
   le tour et la scène se ferment, le composeur disparaît.

   Deux chemins y mènent, et c'est le même job. L'**hôte** clôt la table, et
   personne d'autre : clore met fin à l'histoire de tout le monde et déclenche
   un appel facturé. Ou la table se clôt d'elle-même, quand **plus aucun PJ
   n'est vivant**, morts et perdus dans l'Ombre confondus : ouvrir un tour sur
   une table de disparus n'aurait aucun sens.

   Tant qu'il reste **un** vivant, la partie continue, à deux joueurs comme à
   cinq : c'est une décision actée (2 décembre 2026), qui remplace l'ancienne
   clôture automatique à la mort d'un PJ dans une partie à deux. Le joueur
   dont le personnage est mort ou perdu **reste à la table** : il lit tout et
   la messagerie lui reste ouverte, mais il n'est **plus attendu** au tour et
   ne peut plus poster d'action en fiction, un mort ne parle pas au MJ.

   Le statut est posé **dans tous les cas**, même si l'épilogue échoue ou se
   fait refuser par le budget : l'hôte a demandé que ça s'arrête, et laisser
   la partie ouverte sur un tour que personne ne jouera serait pire qu'une fin
   sans texte.

### Ce qui reste à vérifier avec une vraie clé

1. Le coût réel d'un tour et le taux de lecture du cache, visibles dans le
   tableau de bord Filament dès les premiers tours.
2. La diffusion token par token, **et elle se heurte au secret**. Voir
   « L'attente de 44 secondes » plus bas : ce n'est plus une tâche en
   suspens, c'est un arbitrage tranché.
3. L'API Batch pour le récapitulatif de séance. Le chemin est demandé en lot
   et le coût est compté plein tarif tant qu'il n'est pas branché : brancher
   demande de déposer la demande puis de relever le résultat plus tard, donc
   un état à conserver entre les deux.
4. Les tarifs d'`ai_prices`, à confronter à la facture réelle.
