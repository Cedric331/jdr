# Les offres — premier chiffrage, 7 décembre 2026

Document de travail, pas une décision. Il pose les **coûts réels mesurés**,
puis une monnaie du site — le **jeton** — qui garantit une marge quel que
soit le modèle choisi par le client, sans jamais lui parler d'euros ni de
tokens d'API.

Révisé le 7 décembre au soir, deux fois : **la voix payante n'entre pas
dans les offres** (les abonnés n'ont que les voix gratuites), et le
chiffrage passe de l'enveloppe en euros au **jeton**, à la demande de
Cédric. La demande de Cédric, dans ses mots : *« il
me faut une marge, quelle qu'elle soit »*, et *« pas de limitation sur les
modèles, mais celui qui prend un modèle gourmand joue moins longtemps »*.

---

## 1. Ce qu'une partie coûte vraiment

Tout ce qui suit vient d'`ai_calls` : **533 narrations** sur les bancs des
4 au 6 décembre, et **37 narrations de production**, jouées par une vraie
table les 2 au 5 décembre.

| Modèle | Au banc | **En production** | Latence |
|---|---|---|---|
| Opus 5.5 | 0,104 $ | **0,183 $** | 30 s |
| Sonnet 5.5 | 0,041 $ | *0,071 $ (projeté)* | 17 s |
| Haiku 5.5 | 0,005 $ | *0,008 $ (projeté)* | 29 s |

### Une vraie table coûte 76 % de plus qu'un banc

C'est la mesure la plus importante du document, et elle a failli ne pas
être faite. Le banc joue des tours scriptés ; une vraie séance accumule
du contexte, enchaîne trois allers-retours d'outils par tour, et le MJ y
écrit plus long. **Opus mesuré en production : 0,183 $ le tour**, contre
0,104 $ au banc, soit un coefficient de **1,76**.

Seul Opus a ses deux mesures, puisque c'est le modèle de production. Les
lignes Sonnet et Haiku ci-dessus appliquent le même coefficient : c'est
une **projection**, à confirmer à la prochaine séance. Tout le chiffrage
qui suit part des chiffres de production, jamais de ceux du banc — une
offre bâtie sur un banc serait une offre qui perd de l'argent le jour où
quelqu'un joue vraiment.

Les appels qui ne sont pas des tours, mesurés de la même façon :

| Appel | Quand | Coût moyen |
|---|---|---|
| Création de fiche | une fois par personnage | 0,075 $ |
| Scène d'ouverture | une fois par partie | 0,077 $ |
| Épilogue | une fois par partie | 0,029 $ |
| Compactage de mémoire | toutes les quelques scènes | 0,007 $ |
| Récapitulatif de séance | à la demande | 0,004 $ |

**Une séance de deux heures fait trente tours.** Aux coûts de production,
elle coûte donc :

| Modèle | Une séance | Un mois à 4 séances (120 tours) |
|---|---|---|
| Opus 5.5 | 5,48 $ | **21,90 $** (~20,30 €) |
| Sonnet 5.5 | 2,14 $ | **8,55 $** (~7,90 €) |
| Haiku 5.5 | 0,25 $ | **0,99 $** (~0,92 €) |

### La voix payante sort de l'offre

**Décision de Cédric, 7 décembre 2026 : les abonnés n'ont que les voix
gratuites.** La voix payante d'OpenAI reste réservée à l'administrateur,
et le mécanisme qui la réservera vraiment se construira plus tard.

C'est une bonne décision, et le chiffre dit pourquoi : une séance lue par
OpenAI fait ~50 000 signes, soit **~0,80 $**, c'est-à-dire **trois fois
le prix du MJ en Haiku** et plus du tiers de son prix en Sonnet. Incluse
dans un abonnement, elle aurait mangé la marge sur ce poste et nulle part
ailleurs. Elle n'entre donc **pas** dans l'enveloppe des offres
ci-dessous, et tout le chiffrage s'en trouve allégé d'autant.

Ce que l'abonné garde : **Piper**, la synthèse locale du conteneur `tts`,
gratuite et sans accès à Internet, et à défaut la voix du navigateur. La
qualité descend d'un cran, le jeu ne perd rien d'essentiel.

**Mais le gratuit n'est pas sans coût, il change seulement de nature.**
Piper consomme du processeur sur notre machine : mesuré à 26 s pour une
narration avec `tom` sur une machine à **seize cœurs**, ramené à 13 s par
la synthèse des phrases en parallèle. **Le VPS de production a deux
cœurs et trois gigaoctets**, et il fait déjà tourner MySQL, Redis,
Reverb, la file et PHP. Une table qui écoute, ça passe ; dix tables qui
écoutent en même temps, non. Le poste « voix » quitte la facture d'API
pour entrer dans celle de **l'infrastructure**, et c'est là qu'il faudra
le surveiller.

Les illustrations, elles, se facturent au token comme un tour, et
l'interrupteur du module reste éteint par défaut : voir §5.

---

## 2. Le jeton, monnaie du site

**Le client ne doit jamais voir un prix d'API.** Il voit des jetons, il sait
ce que coûte un tour dans chaque modèle, et il choisit. C'est la demande de
Cédric, et c'est aussi la bonne réponse technique, pour une raison qui n'est
pas évidente :

> **Le jeton isole le client du fournisseur.** Si Anthropic change ses
> tarifs demain, on change le prix en jetons d'un modèle depuis Filament,
> comme on change déjà une ligne d'`ai_prices`. Le prix de l'abonnement, lui,
> ne bouge pas. Sans cette monnaie intermédiaire, chaque mouvement d'un
> fournisseur imposerait soit une perte de marge, soit une renégociation
> avec tous les abonnés.

### L'étalon

**1 jeton = 0,008 $ de coût d'API**, c'est-à-dire exactement **un tour de
table avec Haiku 5.5**, aux coûts de production. Tout le reste s'en déduit.

| Modèle | Coût réel d'un tour | Prix en jetons | Ce qu'on encaisse | Coussin |
|---|---|---|---|---|
| Haiku 5.5 | 0,0083 $ | **1 jeton** | 0,0080 $ | −3,6 % |
| Sonnet 5.5 | 0,0713 $ | **10 jetons** | 0,0800 $ | +12,2 % |
| Opus 5.5 | 0,1825 $ | **25 jetons** | 0,2000 $ | +9,6 % |

Les arrondis vont vers le haut sur Sonnet et Opus : ce coussin de 10 % absorbe
l'écart entre une table bavarde et une table sobre, qui est réel. Haiku perd
trois centièmes de centime par tour, et **c'est délibéré** : « un tour avec
Haiku, c'est un jeton » est ce qui rend toute l'échelle lisible, et cette
perte-là ne se mesure même pas.

### Ce qui ne coûte rien

**On ne facture que ce que le joueur demande.** Le compactage de mémoire
(0,007 $), les résumés de scène et le récapitulatif de séance (0,004 $) sont
du ménage que le serveur fait pour lui-même : ils sont **offerts**. Facturer
un joueur pour un entretien qu'il n'a pas demandé se défend mal, et cela
représente quelques jetons par mois.

Les gestes qui comptent, eux, ont leur prix, toujours selon le modèle :

| Geste | Haiku | Sonnet | Opus |
|---|---|---|---|
| Un tour de table | 1 | 10 | 25 |
| Créer un personnage | 1 | 5 | 10 |
| Ouvrir la partie | 1 | 5 | 10 |
| Écrire l'épilogue | 1 | 2 | 5 |
| Mémoire, résumés, récap | offert | offert | offert |

Une **séance de deux heures**, trente tours, coûte donc **30 jetons en
Haiku, 300 en Sonnet, 750 en Opus**. C'est la seule phrase qu'un joueur a
besoin de retenir.

---

## 3. Les abonnements : 1 € = 60 jetons

Le même taux à tous les paliers. Pas de « quel palier est le plus
avantageux » : seul le volume change, et chacun tombe juste sur une façon de
jouer.

| | Le Feu de camp | La Veillée | La Grande Table | La Table d'honneur |
|---|---|---|---|---|
| **Prix** | 10 € / mois | 20 € / mois | 30 € / mois | 50 € / mois |
| **Jetons par mois** | **600** | **1 200** | **1 800** | **3 000** |
| Net encaissé | 7,93 € | 16,12 € | 24,30 € | 40,67 € |
| Coût d'API, enveloppe vidée | 4,61 € | 9,22 € | 13,83 € | 23,06 € |
| **Marge plancher** | **3,32 €** | **6,89 €** | **10,47 €** | **17,61 €** |
| Marge si la moitié est jouée | 5,63 € | 11,51 € | 17,38 € | 29,14 € |
| Marge si l'abonné ne joue pas | 7,93 € | 16,12 € | 24,30 € | 40,67 € |

### Trois choses que ce tableau dit, et qu'il faut lire lentement

**Le modèle choisi ne change pas ce que ça nous coûte.** C'est tout l'objet
du tarif en jetons : 600 jetons coûtent la même chose qu'ils partent en 600
tours de Haiku, 60 de Sonnet ou 24 d'Opus. L'abonné arbitre entre la qualité
et la durée ; notre facture, elle, ne bouge pas.

**Le pire cas n'est pas Opus, c'est Haiku.** Contre-intuitif, et c'est la
conséquence du seul arrondi vers le bas de l'échelle : 600 tours de Haiku
nous coûtent 4,61 €, contre 4,06 € pour 24 tours d'Opus. L'écart est de
cinquante-cinq centimes, et il est assumé — mais c'est bien celui-là qu'il
faut inscrire au plancher. À noter : le coût de Haiku en production est une
**projection**, la seule mesure réelle étant celle d'Opus ; la première
séance jouée en Haiku tranchera, et elle jouera probablement en notre
faveur.

**Et cette dépense est un PLAFOND, pas un coût.** Un abonné qui joue la
moitié de son enveloppe nous laisse 5,63 € sur 10 € ; un abonné qui s'abonne
et ne joue pas nous laisse 7,93 €. C'est là que vit la vraie rentabilité :
le tableau ci-dessus est l'hypothèse où **tout le monde** vide sa bourse
jusqu'au dernier jeton, et personne ne fait ça.

### Ce que chaque palier permet de jouer

Une table hebdomadaire, c'est quatre séances par mois.

| | Haiku 5.5 | Sonnet 5.5 | Opus 5.5 |
|---|---|---|---|
| **10 €** | **20 séances** : une table par semaine, et de la marge | 2 séances | une demi-séance |
| **20 €** | 40 séances | **4 séances : une table par semaine** | 1,6 séance |
| **30 €** | 60 séances | 6 séances : une table par semaine, large | 2,4 séances |
| **50 €** | 100 séances | 10 séances | **4 séances : une table par semaine** |

Chaque palier a sa phrase, et elle est vraie :

- **10 €** : jouer chaque semaine avec Haiku, toute l'année, et goûter
  Sonnet deux fois par mois.
- **20 €** : **une table par semaine avec Sonnet**, le bon équilibre du
  catalogue.
- **30 €** : la même, sans jamais compter, avec des pointes en Opus.
- **50 €** : **une table par semaine avec Opus**, le haut du catalogue.

### Les recharges : 1 € = 50 jetons

Un peu moins généreuses que l'abonnement, pour que l'abonnement reste le bon
plan — c'est la règle de toutes les boutiques, et elle est honnête tant
qu'elle est affichée.

| Pack | Jetons | Net encaissé | Marge |
|---|---|---|---|
| 5 € | 250 | 3,84 € | 1,99 € |
| 10 € | 500 | 7,93 € | 4,23 € |
| 20 € | 1 000 | 16,12 € | 8,71 € |

### Les quatre règles de la bourse

1. **Les jetons de l'abonnement se renouvellent** à la date anniversaire, et
   **ne se reportent pas**. Une enveloppe qui s'accumule devient une dette :
   six mois sans jouer, puis une campagne en Opus, et c'est six mois de marge
   qui partent d'un coup.
2. **Les jetons de recharge, eux, restent.** Ils ont été payés en plus, les
   retirer serait du vol. Ils se consomment **en dernier**, après l'enveloppe
   du mois : sinon on achèterait une recharge pour consommer une enveloppe qui
   allait expirer.
3. **À zéro, la table s'arrête** et propose une recharge. Elle ne bascule pas
   en silence sur un modèle moins cher : cela changerait la voix du conteur en
   pleine campagne.
4. **Un avertissement à 80 %**, dans la salle et par courriel — la famille de
   notifications existe déjà.

---

## 3 bis. Est-ce rentable ?

La marge plancher est de **42 % du net dans l'hypothèse la plus prudente**,
celle où chaque abonné brûle jusqu'au dernier jeton, et sur le chemin le
plus coûteux pour nous. En vrai, peu le feront : à mi-consommation, la marge
est de **71 %**.

Restent les **frais fixes**, qui ne dépendent pas du nombre d'abonnés :
le VPS, le domaine, les sauvegardes. Ils se franchissent, ils ne se
répartissent pas en pourcentage.

| Frais fixes | Au pire | À mi-consommation |
|---|---|---|
| 15 €/mois *(le VPS actuel, 2 cœurs)* | 5 abonnés à 10 € | 3 abonnés |
| 30 €/mois | 9 à 10 € | 6 abonnés |
| 60 €/mois *(un VPS qui tient dix tables)* | 19 à 10 € | 11 abonnés |
| 120 €/mois | 37 à 10 € | 22 abonnés |

Et ce que cela donne, toujours au pire :

| Abonnés | Répartition | Frais fixes | **Au pire** | **À mi-consommation** |
|---|---|---|---|---|
| 10 | 6 × 10 €, 3 × 20 €, 1 × 30 € | 15 € | **36 €** | **71 €** |
| 50 | 25, 15, 8, 2 | 60 € | **245 €** | **451 €** |
| 200 | 100, 60, 30, 10 | 120 € | **1 116 €** | **1 946 €** |

**Le seuil est bas, et c'est la bonne nouvelle** : cinq abonnés au premier
palier suffisent à payer la machine. Tout ce qui vient ensuite est du
bénéfice, et la marge ne se dégrade pas avec le volume puisqu'elle est
proportionnelle par construction. Le seul poste qui grossit par paliers est
le VPS, et il grossit bien plus lentement que le chiffre d'affaires.

## 4. Trois choses que l'écran doit dire

**Le prix s'affiche AVANT de choisir.** Le sélecteur de modèle annonce son
tarif : « Sonnet 5.5 — 10 jetons le tour ». Sans cela, le joueur découvre
le coût de son choix en voyant sa bourse fondre, et c'est le moment où un
produit perd sa confiance.

**La bourse se lit en jetons ET en jeu.** « 1 200 jetons » ne dit rien ;
« 1 200 jetons, soit 4 séances avec Sonnet » dit tout. La conversion se
fait dans le modèle en cours, et elle change quand on change de modèle :
c'est la démonstration la plus claire de la mécanique.

**L'essai est gratuit et borné** : une partie de découverte, trente tours
en Haiku, soit **30 jetons** et quinze centimes de dollar pour nous. Moins
cher qu'un clic publicitaire, et c'est le seul moyen de montrer ce que le
produit fait.

Les images, si le module s'ouvre un jour aux abonnés, auront leur prix en
jetons comme le reste. La voix payante n'est pas dans l'offre, donc elle
n'a pas de prix : les abonnés ont Piper.

---

## 5. Ce qui reste à décider, et ce qui reste à construire

### À trancher par Cédric

1. **Le statut fiscal.** En franchise de TVA (micro-entreprise sous le
   seuil), les montants nets sont 20 % plus hauts : à 10 €, le net passe
   de 7,93 € à 9,60 €, et la marge de 3,49 € à 5,16 €. On peut alors soit
   garder les jetons et encaisser la différence, soit donner **72 jetons
   par euro** au lieu de 60 et rendre l'offre nettement plus généreuse à
   marge égale. Au-dessus du seuil, c'est le **guichet OSS** en B2C
   européen (TVA du pays du client). Cela change le taux de change, pas la
   mécanique.
2. **Le montant des frais fixes.** Le VPS, le domaine, les sauvegardes :
   il me faut le vrai chiffre pour que le tableau du §3 bis cesse d'être
   une hypothèse. C'est la seule donnée du document que je n'ai pas pu
   mesurer.
3. **Le taux de change.** 60 jetons par euro donne 45 % de marge brute.
   À 70 jetons, l'offre devient franchement généreuse et la marge tombe à
   36 % ; à 50 jetons, elle monte à 54 % mais le premier palier perd son
   argument. 60 est le point où chaque palier tombe juste sur une façon
   de jouer, et c'est pour cela qu'il est proposé.
4. **Les images suivent-elles la voix ?** Elles passent par la même clé
   OpenAI, et elles se facturent au token. Deux réponses cohérentes :
   réservées à l'administrateur comme la voix, ou ouvertes aux abonnés et
   débitées de leur enveloppe. Le module est éteint par défaut, rien ne
   presse, mais la question est la même et mérite la même réponse.
5. **Quand réserver vraiment la voix payante.** Aujourd'hui en
   production, `VOIX_MOTEUR=openai` et l'interrupteur
   `voix_openai_enabled` est **allumé** : la voix payante est servie à
   quiconque joue, pas seulement à l'administrateur. Sans abonné, cela
   ne coûte rien ; le jour où il y en a, il faudra soit couper
   l'interrupteur global (tout le monde retombe sur Piper, y compris
   toi), soit ajouter la condition de rôle dans `VoixDeLaPartie`, qui
   est le seul point où la voix d'une partie se résout.

### À construire (rien n'existe aujourd'hui)

- **Le prix en jetons au registre des modèles** : une colonne
  `ai_models.cout_jetons`, pilotable depuis Filament comme `ai_prices`.
  C'est elle qui absorbe un changement de tarif chez Anthropic sans
  toucher au prix des abonnements, et c'est la pièce qui doit exister en
  premier.
- **La bourse** : un solde de jetons par compte, en deux poches (ceux du
  mois, ceux des recharges), débité après chaque appel. Les fondations
  sont là : `CostGuard` s'exécute déjà avant et après chaque appel, et
  chaque appel connaît son coût réel.
- **L'abonnement** : Laravel Cashier + Stripe, webhooks, portail client,
  factures. C'est le gros morceau.
- **La bourse dans l'interface** : au registre et dans la salle, en
  jetons et en séances, avec l'avertissement à 80 %.
- **Le choix du modèle par l'hôte** : il existe déjà
  (`settings.modele_narration`), il faut l'exposer proprement avec son
  coût annoncé.
- **Les mentions obligatoires** : CGV, droit de rétractation de quatorze
  jours (avec renoncement explicite pour un service numérique commencé
  immédiatement), facturation.

---

## 6. Le risque qu'il faut nommer

Le modèle économique tient **tant que le coût d'un tour reste celui qu'on
mesure aujourd'hui**. Trois choses peuvent le casser :

- **Le banc ment de 76 %.** C'est déjà arrivé dans ce document : le
  premier chiffrage, bâti sur les bancs, annonçait une table
  hebdomadaire en Opus à 30 €. En production, il en faut 50. Aucun
  chiffre d'offre ne doit plus venir d'un banc : seules comptent les
  séances réelles, et il n'y en a eu que quatre jours.


- **Un changement de tarif chez Anthropic.** Les prix vivent déjà dans
  `ai_prices`, modifiables sans déploiement, et `jdr:rapprocher-depense`
  confronte chaque jour notre estimation à la facture réelle. C'est le
  garde-fou, il existe, il faut le brancher (`ANTHROPIC_ADMIN_KEY`).
- **Une génération de modèles qui réfléchit encore plus.** Mesuré le
  7 décembre : la réflexion facturée pèse **74 à 91 %** de la sortie sur
  la génération 5.5, contre 46 à 56 % sur la précédente. Si la 6 double
  encore, le coût d'un tour double sans qu'une ligne de notre code
  change. L'enveloppe en **coût réel** protège de cela : c'est le nombre
  de tours qui baisse, jamais la marge.
