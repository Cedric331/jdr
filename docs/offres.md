# Les offres — premier chiffrage, 7 décembre 2026

Document de travail, pas une décision. Il pose les **coûts réels mesurés**,
puis une mécanique d'abonnement qui garantit une marge quel que soit le
modèle choisi par le client. La demande de Cédric, dans ses mots : *« il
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

### La voix coûte plus cher que le maître du jeu

Une narration fait ~1 640 signes, une séance ~50 000. À ~15 $ le million
de signes chez OpenAI, **une séance lue à voix haute coûte ~0,80 $**.

C'est **trois fois le prix du MJ en Haiku**, et plus du tiers de son prix
en Sonnet. Une offre qui inclurait la voix sans la compter perdrait sa
marge sur ce poste et nulle part ailleurs. Trois garde-fous existent déjà
(cache par empreinte du texte, catalogue court, `voix_imposee` par
l'hôte), mais **la voix doit entrer dans le compteur**, pas à côté.

Les illustrations se facturent au token comme un tour : même règle.

---

## 2. La mécanique proposée

### Un compteur unique, adossé au coût réel

L'unité interne est **notre coût**, en centimes. Chaque appel l'inscrit
déjà dans `ai_calls.cost_usd` : le compteur n'invente rien, il débite ce
qui a été payé. Tout passe par lui, sans exception — narration, création
de fiche, ouverture, épilogue, compactage, voix, images.

**La marge est alors garantie par construction** : on vend une enveloppe
qui vaut la moitié du prix de l'abonnement. Quoi que le client choisisse,
il ne peut pas consommer plus que son enveloppe.

### Ce que le joueur voit : des tours, pas des tokens

Un token ne veut rien dire pour une table. La jauge annonce donc ce qui
reste **dans le modèle en cours** :

> Il vous reste **1 585 tours** avec Haiku, **184** avec Sonnet,
> **72** avec Opus.

C'est honnête, lisible, et ça rend la mécanique évidente sans l'expliquer :
choisir Opus, c'est voir la jauge fondre dix fois plus vite.

### Qui paie : l'hôte

Une table est **un appel par tour**, pas un par joueur. C'est donc l'hôte
qui porte l'abonnement, et **les joueurs invités ne paient rien**. C'est
aussi ce qui fait entrer du monde : on est invité gratuitement, on y prend
goût, on finit par vouloir sa propre table.

Conséquence à assumer : l'hôte d'une table à cinq paie autant que celui
d'une table à deux. C'est cohérent avec le coût réel, qui ne dépend pas du
nombre de joueurs.

---

## 3. Trois offres chiffrées

Hypothèses de calcul : TVA 20 % si Cédric y est assujetti (voir §5),
commission Stripe 1,5 % + 0,25 €, **enveloppe = 50 % du net encaissé**,
1 € = 1,08 $.

| | Le Feu de camp | La Veillée | La Grande Table | La Table d'honneur |
|---|---|---|---|---|
| **Prix** | 5 € / mois | 15 € / mois | 30 € / mois | 50 € / mois |
| Net encaissé | 3,84 € | 12,03 € | 24,30 € | 40,67 € |
| Enveloppe d'API | 1,92 € (2,07 $) | 6,01 € (6,49 $) | 12,15 € (13,12 $) | 20,33 € (21,96 $) |
| **Marge brute** | **1,92 €** | **6,01 €** | **12,15 €** | **20,33 €** |
| Tours en Haiku 5.5 | ~250 | ~785 | ~1 585 | ~2 655 |
| Tours en Sonnet 5.5 | ~29 | ~91 | ~184 | ~308 |
| Tours en Opus 5.5 | ~11 | ~36 | ~72 | ~120 |

**Aucun modèle n'est interdit à aucune offre**, comme demandé. Ce qui
compte, c'est ce que chaque palier permet de **jouer** : une table
hebdomadaire fait 120 tours par mois.

| | Haiku 5.5 | Sonnet 5.5 | Opus 5.5 |
|---|---|---|---|
| **5 €** | une table par semaine | une séance | le temps d'un essai |
| **15 €** | six mois de jeu | une séance tous les dix jours | une séance |
| **30 €** | deux ans de jeu | **une table par semaine** | deux séances et demie |
| **50 €** | sans fin | deux tables par semaine | **une table par semaine** |

C'est exactement la mécanique voulue : la liberté totale du modèle, et le
modèle gourmand qui se paie en temps de jeu. Une correction importante
par rapport au premier calcul : **aux coûts de production, 30 € ne porte
pas une table hebdomadaire en Opus** ; il en faut 50. Le banc disait le
contraire, et c'est sur lui qu'on se serait trompé.

### Au-dessus, la clé du client

Une table hebdomadaire **en Opus avec la voix** coûte 21,90 $ + 3,20 $ =
25,10 $, soit ~23 € d'API par mois. À 50 % de marge, il faut vendre ~46 €
nets, donc **~57 € TTC** : au-delà de ce qu'un particulier paie pour un
loisir.

Le chemin raisonnable est alors **la clé API du client** : il apporte sa
clé Anthropic, on ne facture que la plateforme (~10 €/mois, marge
intégrale, zéro risque). La couture est déjà prévue dans le code, et
c'est ce qui rend Opus soutenable sans jamais vendre à perte.

---

## 4. Les règles qui protègent la marge

**Le dépassement bloque, il ne bascule pas.** Quand l'enveloppe est vide,
la table s'arrête et propose une recharge. Basculer en silence sur un
modèle moins cher changerait la voix du conteur en pleine campagne, ce que
le projet refuse déjà par ailleurs (`AiModel::moinsCherPour()` existe et
reste **éteint** par défaut). Un avertissement à 80 % évite la surprise.

**Les recharges se vendent à part** : un pack de 5 € qui ajoute 2,50 €
d'enveloppe, sans changer l'abonnement. Même marge, et c'est le poste qui
rattrape les mois chargés.

**Pas de report d'enveloppe**, ou un seul mois de report maximum. Une
enveloppe qui s'accumule devient une dette : un client qui ne joue pas
pendant six mois puis lance une campagne en Opus consommerait d'un coup
six mois de marge.

**L'essai est gratuit et borné** : une partie de découverte, trente tours
en Haiku, soit **0,15 $**. C'est moins cher qu'un clic publicitaire, et
c'est le seul moyen de montrer ce que le produit fait.

**La voix et les images se débitent du même compteur.** Sinon elles
mangent la marge sans apparaître nulle part.

---

## 5. Ce qui reste à décider, et ce qui reste à construire

### À trancher par Cédric

1. **Le statut fiscal.** En franchise de TVA (micro-entreprise sous le
   seuil), les montants nets sont 20 % plus hauts : l'enveloppe à 5 €
   passe de 1,92 € à 2,34 €, et la marge avec. Au-dessus du seuil, la TVA
   s'applique, et en B2C européen c'est le **guichet OSS** (TVA du pays du
   client). Cela change les chiffres du §3, pas la mécanique. Le net de
   24,30 € sur 30 € TTC est le même chiffre que celui relevé au banc du
   6 décembre : les deux calculs tombent juste.
2. **Les prix exacts et les noms.** Les trois paliers ci-dessus sont une
   proposition qui tombe juste sur les usages réels ; 5/15/30 était son
   exemple, et il fonctionne.
3. **Le taux de marge.** 50 % est un point de départ confortable. À 40 %,
   l'enveloppe grossit d'un cinquième et l'offre devient plus généreuse ;
   à 60 %, c'est l'inverse. Le reste du document ne change pas.
4. **La voix : incluse ou en option ?** Elle coûte plus que le MJ en
   Haiku. Trois réponses possibles : incluse et débitée du compteur
   (simple, honnête), réservée aux deux offres hautes (plus vendeur), ou
   en supplément mensuel.

### À construire (rien n'existe aujourd'hui)

- **Le compteur** : une table de crédits par compte, débitée par
  `CostGuard` après chaque appel. Les fondations sont là : chaque appel
  connaît déjà son coût réel.
- **L'abonnement** : Laravel Cashier + Stripe, webhooks, portail client,
  factures. C'est le gros morceau.
- **La jauge dans l'interface** : au registre et dans la salle, avec la
  conversion en tours selon le modèle choisi.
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
