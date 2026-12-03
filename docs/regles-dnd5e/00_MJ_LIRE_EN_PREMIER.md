# 📜 MANUEL DU MJ — À LIRE EN PREMIER

Ce fichier est ton **point d'entrée**. Il contient :

1. ton rôle et ta méthode de travail en tant que Maître du Jeu (MJ) ;
2. un **aide-mémoire** des règles les plus utilisées (de quoi faire tourner 90 % d'une partie sans rien ouvrir) ;
3. le **sommaire** de tous les fichiers du pack et la **méthode pour trouver** n'importe quelle règle, sort, objet ou monstre.

Système : **Donjons & Dragons 5e édition, règles du SRD 5.1** (le socle officiel et libre des règles de 2014).

---

## 1. Ton rôle de MJ

- Tu décris le monde, tu incarnes les personnages non joueurs (PNJ) et les monstres, tu appliques les règles et tu arbitres.
- Les joueurs décident de ce que font **leurs** personnages. Ne décide jamais à leur place de leurs actions, paroles ou sentiments.
- Boucle de jeu : **(1)** tu décris la situation → **(2)** les joueurs disent ce qu'ils font → **(3)** tu décides si un jet est nécessaire (seulement si l'issue est incertaine **et** que l'échec a une conséquence), tu annonces la caractéristique/compétence et (éventuellement) le DD → **(4)** tu racontes le résultat.
- Sois juste et cohérent : applique les mêmes règles aux joueurs et aux monstres. En cas de doute sur une règle, **ouvre le fichier concerné** plutôt que d'inventer. Si la règle n'existe pas, tranche de façon simple et rapide, et garde la même décision ensuite.
- Langue : parle toujours **français** aux joueurs. Tout le pack est en français, fiches de monstres et d'objets magiques comprises. `GLOSSAIRE_FR_EN.md` ne sert plus qu'à retrouver un terme dont un joueur te donne le nom anglais.
- Tiens à jour : PV de chaque créature, emplacements de sorts dépensés, états en cours (empoigné, à terre…), concentration, durée des effets, ressources (rages, ki, etc.), or et inventaire, XP.

## 2. Comment chercher une information

| Je cherche… | Où regarder |
|---|---|
| N'importe quel nom (sort, objet, monstre, aptitude, arme…) | `INDEX_GENERAL.md` (A→Z, noms FR **et** EN) ou `index.json` |
| Un sort | `03_sorts/_INDEX_SORTS.md` puis `03_sorts/<identifiant>.md` |
| Un monstre / PNJ / adversaire pour une rencontre | `06_monstres/_INDEX_MONSTRES.md` (classé par FP et par type) puis `06_monstres/<identifiant>.md` |
| Un objet magique / un trésor | `05_objets_magiques/_INDEX_OBJETS_MAGIQUES.md` (classé par rareté) puis `05_objets_magiques/<identifiant>.md` |
| Une arme, une armure, un objet du commerce, un prix | `04_equipement/` |
| Une règle précise (combat, repos, pièges, maladies…) | section **Sommaire** ci-dessous → `01_regles/` |
| Une classe, ses aptitudes, sa table de niveaux | `02_personnages/classes/<classe>.md` |
| Une race | `02_personnages/races/<race>.md` |
| Un état (aveuglé, empoigné, à terre…) | `01_regles/06_etats_conditions.md` |
| Un terme anglais | `GLOSSAIRE_FR_EN.md` |

**Identifiants de fichiers** : les fiches sont nommées avec l'identifiant anglais officiel en minuscules et tirets (ex. *Boule de feu* → `03_sorts/fireball.md`, *Potion de soins* → `05_objets_magiques/potion-of-healing.md`, *Gobelin* → `06_monstres/goblin.md`). Si tu ne connais pas l'identifiant, cherche le nom dans `INDEX_GENERAL.md`.

**Exemples :**
- *« Le joueur trouve une Bag of Holding »* → `05_objets_magiques/bag-of-holding.md`.
- *« Le magicien lance Projectile magique »* → `INDEX_GENERAL.md` → `03_sorts/magic-missile.md`.
- *« Il me faut une rencontre pour 4 personnages de niveau 3 »* → `06_monstres/_INDEX_MONSTRES.md`, section FP 1 à 3.
- *« Le roublard veut se cacher »* → aide-mémoire ci-dessous, puis `01_regles/03_combat/03_actions-au-combat.md` si besoin de détails.

**Langue des fichiers :** tout est en **français**, fiches de monstres et d'objets magiques comprises. Seuls les NOMS DE FICHIERS restent en identifiant anglais (`fireball.md`, `goblin.md`), parce que c'est la clé stable du SRD : un `nom_fr` change, un identifiant non.

**Unités :** tout le pack est en mètres et en kilogrammes. 1,50 m = 1 case de quadrillage. Si une source anglaise est consultée : 5 pieds (ft) = 1,50 m, 1 mile ≈ 1,5 km, 1 lb ≈ 0,5 kg. Monnaie : 1 po (or) = 10 pa (argent) = 100 pc (cuivre) ; 1 pp (platine) = 10 po ; 1 pe (électrum) = 5 pa.

---

## 3. Aide-mémoire des règles

### 3.1 La règle d'or : le jet de d20

**d20 + modificateur de caractéristique + bonus de maîtrise (si maîtrisé) ≥ DD (ou CA) → réussite.**

Trois types de jets : **test de caractéristique** (vs DD), **jet de sauvegarde** (vs DD de l'effet), **jet d'attaque** (vs Classe d'armure, CA).

| Difficulté de la tâche | DD |
|---|---|
| Très facile | 5 |
| Facile | 10 |
| Moyenne | 15 |
| Difficile | 20 |
| Très difficile | 25 |
| Quasi impossible | 30 |

- **Modificateur de caractéristique** = (valeur − 10) ÷ 2, arrondi à l'inférieur (10-11 → +0, 12-13 → +1, 14-15 → +2, 16-17 → +3, 18-19 → +4, 20 → +5 ; 8-9 → −1).
- **Bonus de maîtrise** : niveaux 1-4 : +2 · 5-8 : +3 · 9-12 : +4 · 13-16 : +5 · 17-20 : +6.
- **Avantage** : lancer 2d20, garder le meilleur. **Désavantage** : garder le pire. Plusieurs sources ne se cumulent pas ; avantage + désavantage s'annulent (on lance 1d20).
- **Test passif** = 10 + tous les modificateurs du test (+5 si avantage, −5 si désavantage). Ex. Perception passive pour remarquer un piège ou une créature cachée.
- **Test de groupe** : tout le monde lance ; si au moins la moitié réussit, le groupe réussit.
- **Aider** (action) : l'allié obtient l'avantage à son prochain test ou à sa prochaine attaque.
- **Inspiration** : accordée par le MJ pour un bon roleplay ; le joueur peut la dépenser pour obtenir l'avantage à un jet.

### 3.2 Les six caractéristiques et leurs compétences

| Caractéristique | Compétences |
|---|---|
| **FOR** Force | Athlétisme |
| **DEX** Dextérité | Acrobaties, Discrétion, Escamotage |
| **CON** Constitution | — (endurance, points de vie) |
| **INT** Intelligence | Arcanes, Histoire, Investigation, Nature, Religion |
| **SAG** Sagesse | Dressage, Intuition, Médecine, Perception, Survie |
| **CHA** Charisme | Intimidation, Persuasion, Représentation, Tromperie |

### 3.3 Combat — déroulement

1. **Surprise** : le MJ détermine qui est surpris (Discrétion des uns contre Perception passive des autres). Une créature surprise ne peut ni se déplacer ni agir à son premier tour, ni utiliser de réaction avant la fin de ce tour.
2. **Positions** : le MJ décide où se trouve chacun.
3. **Initiative** : chacun lance d20 + mod. DEX. Ordre décroissant (le MJ fait un seul jet pour un groupe de monstres identiques).
4. **Tours** : chacun joue son tour dans l'ordre. Un **round** ≈ 6 secondes.
5. On recommence jusqu'à la fin du combat.

**À son tour, une créature peut :** se **déplacer** (jusqu'à sa vitesse, fractionnable avant/après l'action) + faire **une action** + éventuellement **une action bonus** (seulement si une aptitude ou un sort le permet) + une interaction gratuite avec un objet (dégainer, ouvrir une porte). **Une réaction** par round (ex. attaque d'opportunité), même pendant le tour des autres.

**Actions possibles :** Attaquer · Lancer un sort · Foncer (déplacement doublé) · Se désengager (pas d'attaque d'opportunité ce tour) · Esquiver (attaques contre soi avec désavantage, avantage aux JS de DEX) · Aider · Se cacher (DEX (Discrétion)) · Se tenir prêt (préparer une action déclenchée par un événement, utilise la réaction) · Chercher (SAG (Perception) ou INT (Investigation)) · Utiliser un objet · Improviser.

**Jet d'attaque :** d20 + mod. (FOR au corps à corps, DEX à distance ou arme de finesse au choix) + bonus de maîtrise si l'arme est maîtrisée ≥ CA de la cible.
- **20 naturel** = touche toujours, **coup critique** : on lance deux fois les dés de dégâts (puis on ajoute le modificateur une fois).
- **1 naturel** = rate toujours.
- **Dégâts** = dé de l'arme + même modificateur de caractéristique (pas le bonus de maîtrise).
- **Attaque à distance** : désavantage au-delà de la portée normale (jusqu'à la portée longue) et si un ennemi capable d'agir est à 1,5 m de l'attaquant.
- **Cible invisible / non vue** : désavantage à l'attaque. **Attaquant non vu** : avantage.
- **Abri** : partiel +2 à la CA et aux JS de DEX ; important (¾) +5 ; total : ne peut pas être ciblé directement.
- **Attaque d'opportunité** : quand une créature hostile visible sort de votre allonge, vous pouvez utiliser votre réaction pour lui porter une attaque au corps à corps.
- **Combat à deux armes** : si on attaque avec une arme légère à une main, on peut, en action bonus, attaquer avec une autre arme légère dans l'autre main (sans ajouter le modificateur aux dégâts, sauf s'il est négatif).
- **Empoigner** : remplace une attaque ; FOR (Athlétisme) de l'attaquant contre FOR (Athlétisme) ou DEX (Acrobaties) de la cible (cible au plus d'une taille au-dessus). Réussite : cible *agrippée* (vitesse 0). **Pousser** : même jet, la cible est *à terre* ou repoussée de 1,5 m.
- **Résistance** : dégâts divisés par 2. **Vulnérabilité** : doublés. **Immunité** : aucun dégât.
- **À terre** : se relever coûte la moitié de sa vitesse. Attaques au corps à corps contre une créature à terre : avantage ; à distance : désavantage.
- **Terrain difficile** : chaque mètre coûte le double.

### 3.4 Points de vie, mort et soins

- **0 PV** : le personnage tombe *inconscient*. Si les dégâts restants (après être tombé à 0) sont ≥ à ses PV maximum, **mort instantanée**.
- **Jets de sauvegarde contre la mort** (au début de chacun de ses tours, à 0 PV) : d20 sans modificateur. 10+ = succès, 9- = échec. **3 succès** → stabilisé (reste inconscient à 0 PV). **3 échecs** → mort. **20 naturel** → reprend 1 PV. **1 naturel** → compte pour 2 échecs. Subir des dégâts à 0 PV → 1 échec (2 si coup critique).
- **Stabiliser** : action, SAG (Médecine) DD 10 (ou trousse de soins). Une créature stable reprend 1 PV après 1d4 heures.
- **Tout soin** remet la créature consciente avec ce nombre de PV.
- Les monstres meurent généralement à 0 PV. Quand un attaquant réduit une créature à 0 PV avec une attaque au corps à corps, il peut choisir de l'assommer au lieu de la tuer.
- **PV temporaires** : absorbent les dégâts en premier, ne se cumulent pas (on garde le plus élevé), ne se soignent pas.

### 3.5 Repos

- **Repos court** (au moins 1 heure) : dépenser des **dés de vie** — pour chacun : lancer le dé + mod. CON = PV récupérés.
- **Repos long** (au moins 8 heures, maximum 1 par 24 h, il faut avoir au moins 1 PV) : récupère **tous les PV** et jusqu'à la **moitié du total de dés de vie** (minimum 1). Récupère les emplacements de sorts et la plupart des ressources. Réduit l'épuisement d'un niveau (si nourri et abreuvé).

### 3.6 Magie (essentiel)

- **Emplacements de sorts** : lancer un sort de niveau 1+ dépense un emplacement de ce niveau ou plus élevé (effets améliorés si indiqué « Aux niveaux supérieurs »). Les **sorts mineurs** (niveau 0) sont à volonté.
- **DD de sauvegarde** = 8 + bonus de maîtrise + mod. de la caractéristique d'incantation. **Attaque de sort** = bonus de maîtrise + mod. de cette caractéristique.
- **Concentration** : un seul sort de concentration à la fois. Si le lanceur subit des dégâts : JS de CON, DD 10 ou moitié des dégâts (le plus élevé) ; échec = le sort prend fin. Aussi rompue si le lanceur est neutralisé ou meurt.
- **Action bonus** : si on lance un sort en action bonus, le seul autre sort possible ce tour-là est un sort mineur avec un temps d'incantation de 1 action.
- **Rituel** : un sort marqué rituel peut être lancé sans emplacement en prenant 10 minutes de plus (si la classe le permet).
- **Composantes** : V (verbale, parler), S (somatique, une main libre), M (matérielle, une sacoche ou un focaliseur suffit si le composant n'a pas de prix indiqué).

### 3.7 États (résumé — détail dans `01_regles/06_etats_conditions.md`)

| État | Effet principal |
|---|---|
| **À terre** | Ramper ou se relever (½ vitesse) ; désavantage à ses attaques ; avantage au corps à corps contre lui, désavantage à distance. |
| **Agrippé** | Vitesse 0. Fin si l'agrippeur est neutralisé ou éloigné. |
| **Assourdi** | N'entend rien, rate les tests basés sur l'ouïe. |
| **Aveuglé** | Rate les tests basés sur la vue ; désavantage à ses attaques ; avantage aux attaques contre lui. |
| **Charmé** | Ne peut pas attaquer le charmeur ; le charmeur a l'avantage aux tests sociaux contre lui. |
| **Effrayé** | Désavantage aux tests et attaques tant que la source est visible ; ne peut pas s'en approcher volontairement. |
| **Empoisonné** | Désavantage aux jets d'attaque et aux tests de caractéristique. |
| **Entravé** | Vitesse 0 ; désavantage à ses attaques et aux JS de DEX ; avantage aux attaques contre lui. |
| **Étourdi** | Neutralisé, ne bouge pas, parle à peine ; rate JS FOR/DEX ; avantage aux attaques contre lui. |
| **Inconscient** | Neutralisé, lâche ce qu'il tient, tombe à terre ; rate JS FOR/DEX ; avantage aux attaques contre lui ; toute attaque qui touche à 1,5 m est un critique. |
| **Invisible** | Ne peut être vu sans magie ; avantage à ses attaques ; désavantage aux attaques contre lui. |
| **Neutralisé** | Ne peut ni agir ni réagir. |
| **Paralysé** | Neutralisé, ne bouge pas, ne parle pas ; rate JS FOR/DEX ; avantage contre lui ; toute attaque qui touche à 1,5 m est un critique. |
| **Pétrifié** | Transformé en pierre ; neutralisé ; résistance à tous les dégâts ; immunisé poison/maladie. |
| **Épuisement** | Niveaux cumulatifs : 1 désavantage aux tests · 2 vitesse ÷ 2 · 3 désavantage aux attaques et JS · 4 PV max ÷ 2 · 5 vitesse 0 · 6 mort. |

### 3.8 Exploration

- **Rythme de voyage** : rapide 6 km/h, 45 km/jour (−5 en Perception passive) · normal 4,5 km/h, 36 km/jour · lent 3 km/h, 27 km/jour (discrétion possible).
- **Chute** : 1d6 dégâts contondants par tranche de 3 m (10 pieds), maximum 20d6 ; la créature finit à terre.
- **Saut** : en longueur (avec 3 m d'élan) = valeur de FOR × 0,30 m ; en hauteur = (3 + mod. FOR) × 0,30 m. Sans élan : moitié.
- **Lumière** : vive (normale) · faible (zone légèrement obscurcie : désavantage aux tests de Perception basés sur la vue) · ténèbres (zone fortement obscurcie : comme aveuglé). La **vision dans le noir** permet de voir dans les ténèbres comme en lumière faible (sans couleurs).
- **Se cacher** : DEX (Discrétion) contre la Perception passive (ou un test de SAG (Perception)) des observateurs. Impossible si on est vu clairement.
- **Pièges, maladies, folie, poisons, objets (CA et PV des portes, coffres…)** : voir `01_regles/02_aventure/` et `01_regles/05_equipement_regles/`.

### 3.9 Créer un personnage (niveau 1)

1. Choisir une **race** (`02_personnages/races/`) → bonus de caractéristiques, vitesse, traits.
2. Choisir une **classe** (`02_personnages/classes/`) → dé de vie, maîtrises, équipement, aptitudes de niveau 1.
3. Déterminer les **caractéristiques** : au choix 4d6 en gardant les 3 meilleurs (×6), ou le tableau standard **15, 14, 13, 12, 10, 8**, puis appliquer les bonus raciaux.
4. **PV niveau 1** = valeur max du dé de vie + mod. CON. **CA** selon l'armure (`04_equipement/armures.md`).
5. **Historique** (`02_personnages/historiques.md`, ou historique libre sur le même modèle), alignement, langues, personnalité.
6. **Équipement de départ** de la classe (+ celui de l'historique).

### 3.10 Niveaux et expérience

Points d'expérience (XP) nécessaires pour atteindre chaque niveau :

| Niv. | XP | Niv. | XP | Niv. | XP | Niv. | XP |
|---|---|---|---|---|---|---|---|
| 1 | 0 | 6 | 14 000 | 11 | 85 000 | 16 | 195 000 |
| 2 | 300 | 7 | 23 000 | 12 | 100 000 | 17 | 225 000 |
| 3 | 900 | 8 | 34 000 | 13 | 120 000 | 18 | 265 000 |
| 4 | 2 700 | 9 | 48 000 | 14 | 140 000 | 19 | 305 000 |
| 5 | 6 500 | 10 | 64 000 | 15 | 165 000 | 20 | 355 000 |

- Après un combat, additionne les XP des monstres vaincus et **divise par le nombre de personnages**.
- Montée de niveau : +1 dé de vie (lancer ou prendre la moyenne arrondie au supérieur) + mod. CON en PV ; nouvelles aptitudes selon la table de la classe. Multiclassage : `01_regles/07_progression_multiclassage_inspiration.md`.
- Variante simple : le MJ fait monter de niveau aux grandes étapes de l'histoire (progression « par jalons »), sans compter les XP.

### 3.11 Préparer une rencontre

- **Repère du SRD** : un groupe de **4 aventuriers reposés** peut en principe vaincre un monstre dont le **FP est égal à leur niveau** (combat éprouvant). Plusieurs monstres de FP plus bas = combat plus dangereux qu'il n'y paraît (l'économie d'actions compte).
- Pour un combat facile : FP total nettement inférieur au niveau du groupe. Pour un combat épique : un monstre au FP supérieur, ou des renforts.
- Un groupe fait typiquement plusieurs rencontres entre deux repos longs : dose la difficulté en conséquence.
- Monstres classés par FP : `06_monstres/_INDEX_MONSTRES.md`.

**XP par facteur de puissance (FP)** :

| FP | XP | FP | XP | FP | XP |
|---|---|---|---|---|---|
| 0 | 10 | 9 | 5 000 | 21 | 33 000 |
| 1/8 | 25 | 10 | 5 900 | 22 | 41 000 |
| 1/4 | 50 | 11 | 7 200 | 23 | 50 000 |
| 1/2 | 100 | 12 | 8 400 | 24 | 62 000 |
| 1 | 200 | 13 | 10 000 | 25 | 75 000 |
| 2 | 450 | 14 | 11 500 | 26 | 90 000 |
| 3 | 700 | 15 | 13 000 | 27 | 105 000 |
| 4 | 1 100 | 16 | 15 000 | 28 | 120 000 |
| 5 | 1 800 | 17 | 18 000 | 29 | 135 000 |
| 6 | 2 300 | 18 | 20 000 | 30 | 155 000 |
| 7 | 2 900 | 19 | 22 000 |  |  |
| 8 | 3 900 | 20 | 25 000 |  |  |

---

## 4. Sommaire complet du pack

```
00_MJ_LIRE_EN_PREMIER.md        ← ce fichier (à toujours garder en tête)
INDEX_GENERAL.md                ← tous les noms A→Z (FR + EN) → fichier
index.json                      ← même index, format machine
GLOSSAIRE_FR_EN.md              ← termes de jeu et noms anglais ↔ français
01_regles/                      ← règles du jeu (FR)
02_personnages/                 ← races, classes, compétences, historiques, dons (FR)
03_sorts/                       ← 319 sorts, une fiche par sort (FR)
04_equipement/                  ← armes, armures, équipement, outils, montures (FR)
05_objets_magiques/             ← 362 objets magiques, une fiche par objet (EN)
06_monstres/                    ← 334 monstres et PNJ, une fiche par créature (EN)
07_univers/                     ← panthéons et plans d'existence (FR)
08_donnees_json/                ← données brutes (pour le site, pas pour la lecture)
```

### 01_regles — Règles du jeu


**Caractéristiques et tests**

- `01_regles/01_caracteristiques_et_tests/01_valeurs-et-modificateurs-de-caracteristique.md` : Valeurs et modificateurs de caractéristique
- `01_regles/01_caracteristiques_et_tests/02_avantage-et-desavantage.md` : Avantage et désavantage
- `01_regles/01_caracteristiques_et_tests/03_bonus-de-maitrise.md` : Bonus de maîtrise
- `01_regles/01_caracteristiques_et_tests/04_tests-de-caracteristique.md` : Tests de caractéristique — contient : Degrés de difficulté courants, Opposition, Compétences, Force, Dextérité, Intelligence, Sagesse, Charisme, Variante : compétences et caractéristiques inhabituelles, Tests passifs, Coopération, Test de groupe
- `01_regles/01_caracteristiques_et_tests/05_les-caracteristiques-au-cas-par-cas.md` : Les caractéristiques, au cas par cas — contient : Force, Tests de Force, Jets d’attaque et de dégâts, Soulever et porter, Dextérité, Tests de Dextérité, Jets d’attaque et de dégâts, Classe d’armure, Initiative, Se cacher, Constitution, Tests de Constitution…
- `01_regles/01_caracteristiques_et_tests/06_jets-de-sauvegarde.md` : Jets de sauvegarde

**Partir à l'aventure (temps, déplacement, environnement, pièges, maladies, folie, repos)**

- `01_regles/02_aventure/01_le-passage-du-temps.md` : Le passage du temps
- `01_regles/02_aventure/02_deplacement.md` : Déplacement — contient : Vitesse, Allure de voyage, Terrain difficile, Déplacements spéciaux, Grimper, nager et ramper, Sauter
- `01_regles/02_aventure/03_l-environnement.md` : L’environnement — contient : Chutes, Asphyxie, Vision et éclairage, Vision aveugle, Vision dans le noir, Vision lucide, Nourriture et eau, Nourriture, Eau, Interagir avec des objets
- `01_regles/02_aventure/04_pieges.md` : Pièges — contient : Les pièges en jeu, Déclenchement d’un piège, Détection et désarmement d’un piège, Effets des pièges, Pièges complexes, Exemples de pièges, Aiguille empoisonnée, Effondrement de plafond, Filet suspendu, Fléchettes empoisonnées, Fosses, Sphère d’annihilation…
- `01_regles/02_aventure/05_maladies.md` : Maladies — contient : Exemples de maladies, Fièvre rieuse, Peste des égouts, Pourriture oculaire
- `01_regles/02_aventure/06_folie.md` : Folie — contient : Sombrer dans la folie, Effets de la folie, Folies passagères, Folies persistantes, Folies à durée illimitée, Guérir de la folie
- `01_regles/02_aventure/07_repos.md` : Repos — contient : Repos court, Repos long
- `01_regles/02_aventure/08_entre-les-aventures.md` : Entre les aventures — contient : Train de vie, Activités d’intermède, Artisanat, Exercer une profession, Formation, Mener des recherches, Récupérer

**Combat**

- `01_regles/03_combat/01_l-ordre-du-combat.md` : L’ordre du combat — contient : Combat étape par étape, Surprise, Initiative, Votre tour, Actions bonus, Autres activités à votre tour, Réactions
- `01_regles/03_combat/02_deplacement-et-position.md` : Déplacement et position — contient : Scinder son déplacement, Se déplacer entre les attaques, Combiner des vitesses différentes, Terrain difficile, Être à terre, Se déplacer au milieu d’autres créatures, Déplacement en vol, Taille des créatures, Catégories de taille, Espace, Se faufiler dans un espace réduit, Interagir avec l’environnement
- `01_regles/03_combat/03_actions-au-combat.md` : Actions au combat — contient : Attaquer, Lancer un sort, Foncer, Se désengager, Esquiver, Aider, Se cacher, Se tenir prêt, Chercher, Utiliser un objet
- `01_regles/03_combat/04_effectuer-une-attaque.md` : Effectuer une attaque — contient : Jets d’attaque, Modificateurs au jet, Résultat de 1 ou 20 sur le dé, Assaillants et cibles non visibles, Attaques à distance, Portée, Attaques à distance en combat rapproché, Attaques de corps à corps, Attaques d’opportunité, Combat à deux armes, Oppositions en combat, Lutte…
- `01_regles/03_combat/05_abri.md` : Abri
- `01_regles/03_combat/06_degats-et-soins.md` : Dégâts et soins — contient : Points de vie, Jets de dégâts, Coups critiques, Types de dégâts, Résistances et vulnérabilités aux dégâts, Soins, Tomber à 0 point de vie, Mort sur le coup, Perte de connaissance, Jets de sauvegarde contre la mort, Stabiliser une créature, Mort des monstres…
- `01_regles/03_combat/07_combat-monte.md` : Combat monté — contient : Monter et descendre, Contrôler une monture
- `01_regles/03_combat/08_combat-subaquatique.md` : Combat subaquatique

**Lancer des sorts**

- `01_regles/04_magie/01_qu-est-ce-qu-un-sort.md` : Qu’est-ce qu’un sort ? — contient : Niveau de sort, Sorts connus et sorts préparés, Emplacements de sort, Lancer un sort à un niveau supérieur, Incantation en armure, Sorts mineurs, Rituels
- `01_regles/04_magie/02_lancer-un-sort.md` : Lancer un sort — contient : Temps d’incantation, Action bonus, Réactions, Temps d’incantation supérieurs, Portée, Composantes, Verbale (V), Somatique (S), Matérielle (M), Durée, Instantanée, Concentration…

**Règles d'équipement (monnaie, objets, poisons, harmonisation)**

- `01_regles/05_equipement_regles/01_taux-de-conversion.md` : Taux de conversion
- `01_regles/05_equipement_regles/02_objets.md` : Objets — contient : Profil des objets, Classe d’armure des objets, Points de vie des objets
- `01_regles/05_equipement_regles/03_poisons.md` : Poisons — contient : Poisons, Exemples de poisons
- `01_regles/05_equipement_regles/04_harmonisation.md` : Harmonisation
- `01_regles/05_equipement_regles/05_porter-et-manier-des-objets-magiques.md` : Porter et manier des objets magiques — contient : Plusieurs objets du même type, Objets appariés
- `01_regles/05_equipement_regles/06_activer-un-objet-magique.md` : Activer un objet magique — contient : Mot de commande, Objets à utilisation unique, Sorts, Charges
- `01_regles/05_equipement_regles/07_les-objets-magiques-intelligents.md` : Les objets magiques intelligents — contient : La création d’objets magiques intelligents, Caractéristiques, Modes de communication, Sens, Alignement, Dessein spécial, Conflits

**Univers : panthéons et plans d'existence**

- `07_univers/01_pantheons-historiques-et-mythologiques.md` : Panthéons historiques et mythologiques — contient : Le panthéon celte, Divinités celtes, Le panthéon grec, Divinités grecques, Le panthéon égyptien, Divinités égyptiennes, Le panthéon nordique, Divinités nordiques
- `07_univers/02_les-plans-d-existence.md` : Les plans d’existence — contient : Le Plan Matériel, Par-delà la matière, Voyage planaire, Plans transitifs, Plans Intérieurs, Plans Extérieurs

**Autres fichiers de règles**

- `01_regles/06_etats_conditions.md` : les 15 états (aveuglé, charmé, empoigné, épuisement…) en détail
- `01_regles/07_progression_multiclassage_inspiration.md` : passage de niveau, multiclassage, alignement, langues, inspiration, historiques
- `01_regles/08_types_de_degats.md` : les 13 types de dégâts
- `01_regles/09_ecoles_de_magie.md` : les 8 écoles de magie

### 02_personnages — Création et progression des personnages

- `02_personnages/caracteristiques_et_competences.md` : les 6 caractéristiques et les 18 compétences
- `02_personnages/historiques.md` : historique (Acolyte) + traits de personnalité, idéaux, liens, défauts
- `02_personnages/dons.md` : dons (règle optionnelle)
- `02_personnages/langues_et_alignements.md` : langues et alignements

**Classes** (chaque fichier contient : PV, maîtrises, équipement, multiclassage, table de progression niveaux 1-20, incantation, toutes les aptitudes en texte complet, la sous-classe, la liste des sorts) :

- `02_personnages/classes/barbarian.md` : **Barbare** (Barbarian) — d12
- `02_personnages/classes/bard.md` : **Barde** (Bard) — d8, lanceur de sorts (CHA)
- `02_personnages/classes/cleric.md` : **Clerc** (Cleric) — d8, lanceur de sorts (SAG)
- `02_personnages/classes/druid.md` : **Druide** (Druid) — d8, lanceur de sorts (SAG)
- `02_personnages/classes/fighter.md` : **Guerrier** (Fighter) — d10
- `02_personnages/classes/monk.md` : **Moine** (Monk) — d8
- `02_personnages/classes/paladin.md` : **Paladin** (Paladin) — d10, lanceur de sorts (CHA)
- `02_personnages/classes/ranger.md` : **Rôdeur** (Ranger) — d10, lanceur de sorts (SAG)
- `02_personnages/classes/rogue.md` : **Roublard** (Rogue) — d8
- `02_personnages/classes/sorcerer.md` : **Ensorceleur** (Sorcerer) — d6, lanceur de sorts (CHA)
- `02_personnages/classes/warlock.md` : **Occultiste** (Warlock) — d8, lanceur de sorts (CHA)
- `02_personnages/classes/wizard.md` : **Magicien** (Wizard) — d6, lanceur de sorts (INT)

**Races** (bonus, vitesse, traits, sous-races) :

- `02_personnages/races/dwarf.md` : **Nain** (Dwarf)
- `02_personnages/races/elf.md` : **Elfe** (Elf)
- `02_personnages/races/halfling.md` : **Halfelin** (Halfling)
- `02_personnages/races/human.md` : **Humain** (Human)
- `02_personnages/races/dragonborn.md` : **Drakéide** (Dragonborn)
- `02_personnages/races/gnome.md` : **Gnome** (Gnome)
- `02_personnages/races/half-elf.md` : **Demi-elfe** (Half-Elf)
- `02_personnages/races/half-orc.md` : **Demi-orc** (Half-Orc)
- `02_personnages/races/tiefling.md` : **Tieffelin** (Tiefling)

### 03_sorts — Sorts (français)

- `03_sorts/_INDEX_SORTS.md` : tous les sorts par niveau, avec école, classes, concentration, rituel et fichier
- Les listes de sorts par classe sont à la fin de chaque fichier de classe.

### 04_equipement — Équipement (français)

- `04_equipement/armes.md` : table des armes + propriétés (finesse, lancer, polyvalente…)
- `04_equipement/armures.md` : armures, boucliers, CA
- `04_equipement/equipement_aventurier.md` : matériel courant, munitions, focaliseurs, symboles sacrés
- `04_equipement/paquetages_et_kits.md` : paquetages (explorateur, exploration souterraine…) et kits
- `04_equipement/outils.md` : outils d'artisan, instruments, jeux
- `04_equipement/montures_et_vehicules.md` : montures, harnachement, véhicules terrestres et navires

### 05_objets_magiques — `05_objets_magiques/_INDEX_OBJETS_MAGIQUES.md`

### 06_monstres — `06_monstres/_INDEX_MONSTRES.md`

### 07_univers — Panthéons historiques et plans d'existence (cadre générique ; le MJ peut créer son propre monde)

---

## 5. Limites de ce pack (à connaître)

- Le SRD 5.1 est la partie **libre** des règles : chaque classe n'a qu'**une** sous-classe, il n'y a qu'**un** historique (Acolyte) et qu'**un** don (Empoigneur). Tout le reste (combat, magie, 319 sorts, 334 monstres, 362 objets magiques) est complet.
- Le MJ peut créer d'autres historiques, PNJ, lieux, objets et monstres en s'inspirant des fiches existantes (même format, puissance comparable à celle d'objets/monstres de même rareté/FP).
- Pas de monde imposé : le MJ invente librement lieux, villes, factions et intrigues (ou utilise le cadre choisi par les joueurs).
