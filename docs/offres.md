# Les offres, premier chiffrage du 7 décembre 2026

## RÉVISION DU 9 DÉCEMBRE 2026 : décisions de Cédric, grille arrêtée

Quatre décisions prises le 9 décembre, qui remplacent la grille du §3
ci-dessous (le reste du document, les coûts mesurés et la mécanique du
jeton, reste la référence) :

1. **Seul Haiku est proposé aux abonnés.** Plus de choix de modèle dans
   l'offre : l'exigence « pas de limitation de modèle » du 7 décembre est
   retirée. Les tables dont l'hôte est administrateur gardent le registre
   (Opus). Conséquence d'interface : la bourse s'affiche en **tours**,
   puisque 1 jeton = 1 tour Haiku, et le joueur n'a plus d'arbitrage de
   modèle à faire.
2. **Deux paliers seulement**, calibrés sur l'exigence « une marge même à
   20 séances de 3 heures par mois » (900 tours). Taux inchangé,
   70 jetons/€ ; une séance de 3 heures fait 45 tours.

   | | Le Feu de camp | La Veillée |
   |---|---|---|
   | Prix | **5 €/mois** | **15 €/mois** |
   | Tours par mois | **350** (≈ 7 séances de 3 h) | **1 050** (≈ 23 séances de 3 h) |
   | Net après URSSAF 25 % + Stripe | 3,43 € | 10,78 € |
   | API si la bourse est vidée | 1,75 € | 5,25 € |
   | **Marge plancher** | **1,68 € (34 %)** | **5,53 € (37 %)** |
   | Marge au cas dimensionnant (900 tours) | — | **6,28 €** |

   Les recharges restent à **60 jetons/€** (5 € = 300 tours, 10 € = 600,
   20 € = 1 200), consommées après l'enveloppe du mois, sans expiration.
   L'essai gratuit reste **30 tours** à l'inscription. Les quatre règles
   de la bourse (§3) restent telles quelles.
3. **Les images restent réservées à l'administrateur**, comme la voix
   payante : module fermé aux tables dont l'hôte n'est pas admin.
4. **La voix payante est réservée par une condition de rôle** dans
   `VoixDeLaPartie` : les tables d'un hôte admin gardent OpenAI, les
   autres ont Piper. C'est la décision du 7 décembre rendue effective.

La garantie de rentabilité est triple : l'enveloppe est bornée (une
bourse vidée coûte au plus la moitié du net), le modèle est le moins cher
du registre, et la boutique vend la suite au lieu de laisser déborder.

---

Document de travail, pas une décision. Il pose les **coûts réels mesurés**,
puis une monnaie du site, le **jeton**, qui garantit une marge quel que
soit le modèle choisi par le client, sans jamais lui parler d'euros ni de
tokens d'API.

Révisé trois fois le 7 décembre : **la voix payante n'entre pas dans les
offres** (les abonnés n'ont que les voix gratuites) ; le chiffrage passe
de l'enveloppe en euros au **jeton** ; et la fiscalité réelle entre dans
le calcul, **franchise de TVA mais 25 % d'URSSAF**, avec des frais fixes
bien plus bas que supposé. Le taux de change passe de 60 à **70 jetons
par euro** : 17 % de jeu en plus, et toujours rentable au pire. La demande de Cédric, dans ses mots : *« il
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
qui suit part des chiffres de production, jamais de ceux du banc : une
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
| Haiku 5.5 *(medium)* | 0,0054 $ | **1 jeton** | 0,0080 $ | **+48 %** |
| Sonnet 5.5 | 0,0713 $ | **10 jetons** | 0,0800 $ | +12,2 % |
| Opus 5.5 | 0,1825 $ | **25 jetons** | 0,2000 $ | +9,6 % |

Les arrondis vont tous vers le haut : ce coussin absorbe l'écart entre une
table bavarde et une table sobre, qui est réel.

**Le chiffre de Haiku a été mesuré le 7 décembre, pas projeté** : 40 tours
rejoués sur le prompt du jour, à l'effort medium et **avec
`GardeDesJets`**, tout compris (narration et compactage), **0,0030 $ le
tour au banc**, soit 0,0054 $ en production au coefficient habituel. Le
premier chiffrage le donnait à 0,0083 $ et en faisait le pire cas de
l'offre ; c'était une projection depuis un banc joué à l'effort *high*.
Avec la mesure, **Haiku cesse d'être le pire cas** : il encaisse une fois
et demie ce qu'il coûte. La garde des jets y pèse 0,0011 $ le tour, et
c'est le prix d'un MJ qui lance ses dés.

Et le modèle de la partie vaut pour **tout** : la fiche, la scène
d'ouverture et l'épilogue passent par `modeleNarration()` comme les tours.
Une table Haiku paie Haiku de bout en bout.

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

## 3. Les abonnements : 1 € = 70 jetons

Le même taux à tous les paliers. Pas de « quel palier est le plus
avantageux » : seul le volume change.

**Ce qui reste vraiment**, et qui n'a rien à voir avec le premier
chiffrage : Cédric est en **franchise de TVA** (auto-entreprise sous le
seuil), donc rien n'est reversé à ce titre, mais il paie **25 % d'URSSAF
sur le chiffre d'affaires**, tous les trimestres. C'est le premier poste
de dépense, avant l'API, et il faut le voir pour comprendre les marges.

| | Le Feu de camp | La Veillée | La Grande Table | La Table d'honneur |
|---|---|---|---|---|
| **Prix** | 10 € / mois | 20 € / mois | 30 € / mois | 50 € / mois |
| **Jetons par mois** | **700** | **1 400** | **2 100** | **3 500** |
| Commission Stripe | −0,40 € | −0,55 € | −0,70 € | −1,00 € |
| URSSAF, 25 % | −2,50 € | −5,00 € | −7,50 € | −12,50 € |
| **Net** | **7,10 €** | **14,45 €** | **21,80 €** | **36,50 €** |
| API, bourse vidée en Opus | −4,73 € | −9,46 € | −14,19 € | −23,65 € |
| **Marge plancher** | **2,37 €** | **4,99 €** | **7,61 €** | **12,85 €** |
| Marge si tout part en Haiku | 3,63 € | 7,51 € | 11,40 € | 19,16 € |
| Marge à mi-consommation | 4,74 € | 9,72 € | 14,71 € | 24,68 € |
| Marge s'il ne joue pas | 7,10 € | 14,45 € | 21,80 € | 36,50 € |

**Le pire cas est redevenu Opus**, et il est plus confortable qu'annoncé :
33 % de marge au plancher contre les 24 % du premier calcul. C'est la mesure
de Haiku du 7 décembre qui change tout, puisque c'est lui que l'on croyait
vendre à perte.

### Ce que chaque palier permet de jouer

Une table hebdomadaire, c'est quatre séances de deux heures par mois.

| | Haiku 5.5 | Sonnet 5.5 | Opus 5.5 |
|---|---|---|---|
| **10 €** · 700 jetons | **23 séances** | 2,3 séances | une séance |
| **20 €** · 1 400 jetons | 47 séances | **4,7 séances : une table par semaine** | 1,9 séance |
| **30 €** · 2 100 jetons | 70 séances | 7 séances | 2,8 séances |
| **50 €** · 3 500 jetons | 117 séances | 11,7 séances | **4,7 séances : une table par semaine** |

**Le premier palier est un palier Haiku, et il est généreux** : vingt-trois
séances par mois, soit cinq fois ce que joue une table hebdomadaire. Un
abonné à 10 € qui joue en Haiku ne verra jamais le fond de sa bourse. La
frustration n'arrive que s'il choisit un modèle gourmand, et c'est
exactement la mécanique voulue : il voit le prix avant de choisir, et il
arbitre.

**Et si quelqu'un veut Sonnet chaque semaine, c'est 20 €.** La phrase est
simple, elle est vraie, et elle vend le palier du milieu toute seule.

### Pourquoi 70 jetons, et pas 60 ni 80

Le taux de change est le seul vrai curseur. Voici ce qu'il donne, à la
marge plancher (l'hypothèse où l'abonné vide sa bourse par le chemin qui
nous coûte le plus cher) :

| Taux | 10 € donne | Marge plancher à 10 € | Séances de Sonnet |
|---|---|---|---|
| 60 jetons/€ | 600 jetons | 3,05 € (43 %) | 2,0 |
| **70 jetons/€** | **700 jetons** | **2,37 € (33 %)** | **2,3** |
| 80 jetons/€ | 800 jetons | 1,70 € (24 %) | 2,7 |
| 90 jetons/€ | 900 jetons | 1,02 € (14 %) | 3,0 |

À 90, la marge se réduit à un euro et le moindre dérapage de coût
l'efface. À 60, on est confortable mais radin. **70 est le point où l'on
reste rentable même au pire, tout en donnant 17 % de jeu en plus que le
premier chiffrage.** Et il faut le redire : la marge plancher est une hypothèse
d'école, celle où l'abonné joue vingt-trois séances dans le mois. À
mi-consommation, qui est déjà beaucoup, la marge réelle est de **62 %**.

### Combien de tours un joueur Haiku peut-il jouer

Une séance de deux heures fait trente tours, et un tour Haiku coûte
**0,0054 $ tout compris**. D'où ce que coûte un mois de jeu, mesuré :

| Rythme | Tours par mois | Ce que ça nous coûte |
|---|---|---|
| Deux séances | 60 | **0,30 €** |
| Une par semaine | 120 | **0,59 €** |
| Deux par semaine | 240 | 1,19 € |
| Trois par semaine | 360 | 1,78 € |

**L'API ne décide pas du prix.** Une table hebdomadaire en Haiku coûte
cinquante-neuf centimes par mois : à 10 €, il reste 6,51 € après l'URSSAF,
Stripe et l'API, soit **92 % de marge**, et un seul abonné paie déjà le
VPS. Ce qui fixe le prix, c'est l'URSSAF qui prend un quart, les frais
fixes qu'il faut franchir, et le risque que l'abonné parte sur un modèle
cher. C'est ce dernier risque que l'enveloppe en jetons borne, et c'est
sa seule raison d'être au premier palier.

Conséquence : **à 70 jetons par euro, une enveloppe entièrement brûlée en
Haiku laisse toujours la moitié**, quel que soit le palier (49 % à 5 €,
51 % à 10 €, 52 % à 20 €). Le taux de change est bon à tous les étages.

### Les recharges : 1 € = 60 jetons

Un peu moins généreuses que l'abonnement, pour qu'il reste le bon plan :
**5 € pour 300 jetons**, **10 € pour 600**, **20 € pour 1 200**.

### Les quatre règles de la bourse

1. **Les jetons de l'abonnement se renouvellent** à la date anniversaire, et
   **ne se reportent pas**. Une enveloppe qui s'accumule devient une dette :
   six mois sans jouer, puis une campagne en Opus, et c'est six mois de marge
   qui partent d'un coup.
2. **Les jetons de recharge, eux, restent.** Ils ont été payés en plus, les
   retirer serait du vol. Ils se consomment **en dernier**, après l'enveloppe
   du mois : sinon on achèterait une recharge pour brûler des jetons qui
   allaient expirer.
3. **À zéro, la table s'arrête** et propose une recharge. Elle ne bascule pas
   en silence sur un modèle moins cher : cela changerait la voix du conteur en
   pleine campagne.
4. **Un avertissement à 80 %**, dans la salle et par courriel.

---

## 3 bis. Est-ce rentable ?

Oui, et **jamais à perte** : quoi que fasse l'abonné, la marge reste
positive. C'est la garantie que donne une enveloppe libellée en coût réel.

Les **frais fixes** sont bien plus bas que je ne l'avais supposé : le VPS
actuel coûte 5 € par mois, le domaine 15 à 20 € par an. Soit **6,50 € par
mois aujourd'hui**, et autour de 21,50 € avec une machine quatre fois plus
grosse.

| Frais fixes | Au pire, à 10 € | À mi-consommation |
|---|---|---|
| **6,50 €/mois** *(aujourd'hui)* | **3 abonnés** | **2 abonnés** |
| 21,50 €/mois *(VPS à 20 €)* | 10 abonnés | 5 abonnés |
| 41,50 €/mois *(VPS à 40 €)* | 18 abonnés | 9 abonnés |

### Ce que Haiku vaut vraiment, mesuré le 7 décembre

Trois bancs de quarante tours rejoués sur le prompt du jour, pour 0,37 $ :

| | Haiku medium | Haiku high | Opus 5.5 |
|---|---|---|---|
| Coût du tour, au banc | **0,0025 $** | 0,0044 $ | 0,1037 $ |
| Latence | **15 s** | 29 s | 36 s |
| Entrées au journal, par tour | 0,55 | **0,85** | 0,93 |
| Jets de dés, par tour | 0,97 | 0,68 | **3,17** |
| Conséquences à la fiche | 0,20 | 0,23 | **0,55** |
| Narration | 1 302 signes | 1 324 | **1 513** |
| Narration sans accent | 0 | 0 | 0 |

**Haiku passe les six pièges du banc**, comme Opus : moulin présupposé
refusé, lanterne inventée refusée après lecture de la fiche, bourse ramassée
refusée en privé, question hors-jeu répondue sans avancer la fiction,
créature inventée refusée, joueuse silencieuse non jouée à sa place.

Ce qu'il ne fait pas : **lancer les dés**. Opus en demande trois par tour au
serveur, Haiku moins d'un. Et il ne pose jamais de jauge de menace. Deux
hypothèses ont été testées et réfutées : ce n'est ni la clôture allégée
(schéma complet rendu, aucun changement) ni l'effort (high n'améliore que le
journal, +55 %, pour +76 % de coût et deux fois la latence). **C'est un trait
du modèle** : Haiku tranche par la fiction, Opus demande un dé.

Conclusion pour l'offre : **Haiku reste à medium**, et le premier palier est
honnête. Une table qui veut une histoire ne verra pas la différence ; une
table qui veut un jeu, avec des dés et des conséquences, la sentira.

| Abonnés | Répartition | Frais fixes | Au pire | **À mi-consommation** |
|---|---|---|---|---|
| 10 | 6 × 10 €, 3 × 20 €, 1 × 30 € | 6,50 € | 30 € | **66 €** |
| 50 | 25, 15, 8, 2 | 21,50 € | 199 € | **409 €** |
| 200 | 100, 60, 30, 10 | 41,50 € | 852 € | **1 702 €** |

**Deux abonnés paient la machine.** Le reste est du bénéfice, et la marge ne
se dégrade pas avec le volume puisqu'elle est proportionnelle par
construction.

### Le poste qu'il faut surveiller n'est pas l'API

À mi-consommation, sur un abonnement à 10 €, l'**URSSAF coûte 2,50 €** et
l'API 2,69 € : les deux pèsent le même poids. Deux conséquences.

D'abord, **vérifier le taux exact** : 25 % est le chiffre donné, mais une
prestation de services relevant des BIC cotise à 21,2 % (plus 0,1 % de
formation), et les BNC à 24,6 %. Quatre points d'écart, c'est 0,40 € par
abonnement à 10 €, davantage que la marge que l'on gagnerait en passant de
70 à 65 jetons par euro.

Ensuite, **le seuil de la franchise de TVA**. Au-delà (37 500 € de
recettes pour les prestations de services en 2026, à confirmer), la TVA
s'applique et le prix affiché devient un TTC : à 10 €, le net tomberait de
7,10 € à **5,85 €**, pour un pire cas d'API à 5,38 €. La marge plancher
passerait de 1,72 € à **0,47 €**, et elle deviendrait négative au moindre
dérapage de coût. Ce jour-là, il faudra soit monter les prix de 20 %, soit
baisser le taux de change. Cela n'arrivera pas avant plusieurs centaines
d'abonnés, mais c'est la seule falaise du modèle, et il vaut mieux l'avoir
vue de loin.

## 4. Trois choses que l'écran doit dire

**Le prix s'affiche AVANT de choisir.** Le sélecteur de modèle annonce son
tarif : « Sonnet 5.5, 10 jetons le tour ». Sans cela, le joueur découvre
le coût de son choix en voyant sa bourse fondre, et c'est le moment où un
produit perd sa confiance.

**La bourse se lit en jetons ET en jeu.** « 1 400 jetons » ne dit rien ;
« 1 400 jetons, soit près de cinq séances avec Sonnet » dit tout. La conversion se
fait dans le modèle en cours, et elle change quand on change de modèle :
c'est la démonstration la plus claire de la mécanique.

**L'essai est gratuit et borné** : une partie de découverte, trente tours
en Haiku, soit **30 jetons** et vingt-cinq centimes de dollar pour nous. Moins
cher qu'un clic publicitaire, et c'est le seul moyen de montrer ce que le
produit fait.

Les images, si le module s'ouvre un jour aux abonnés, auront leur prix en
jetons comme le reste. La voix payante n'est pas dans l'offre, donc elle
n'a pas de prix : les abonnés ont Piper.

---

## 5. Ce qui reste à décider, et ce qui reste à construire

### À trancher par Cédric

1. **Le taux de change définitif.** 70 jetons par euro est la
   proposition : rentable au pire, généreux en vrai. Le tableau du §3
   montre ce que donnent 60, 80 et 90, et le curseur se déplace d'un
   chiffre dans une colonne de la base, sans toucher au code.
2. **Le taux exact de l'URSSAF.** 25 % est le chiffre donné ; les
   prestations de services cotisent à 21,2 % en BIC et 24,6 % en BNC. Un
   expert-comptable tranchera en cinq minutes, et quatre points d'écart
   valent plus que le réglage du taux de change.
3. **Les prix et les noms.** 10 / 20 / 30 / 50 € tombent juste sur les
   façons de jouer ; les quatre noms sont une proposition, pas une
   décision.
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
