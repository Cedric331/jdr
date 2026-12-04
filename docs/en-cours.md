# En cours — reprise du 5 décembre 2026

> **Déployé en production le 5 décembre à 11 h 25** (commit `25ddc05`).
> Base sauvegardée avant migration (`jdr-2026-12-04-1123.sql.gz`), pack D&D
> réimporté en v2, huit conteneurs sains, aucune erreur au journal.
> Mesuré sur le VPS après déploiement : voix gratuite à 8,2 s (`siwis`) et
> 20,5 s (`tom`) pour 1 768 caractères, contre un délai désormais calculé à
> 60 s pour ce texte. `retry_after` à 360, tarif image à 8/30 par Mtok,
> plus aucune trace de Gemini dans la configuration.

Ce fichier est le point de reprise. Il dit ce qui **reste à faire**, avec ce
qu'on sait déjà, pour ne pas avoir à refouiller la conversation. Le compte
rendu du tour complet du 3 décembre reste dans `a-faire.md`, et les décisions
actées dans `CLAUDE.md` ; ici, uniquement le travail ouvert.

## 0. Lot du 5 décembre, deuxième passe — FAIT

*Déployé.* Voix, bug de saisie, interface, combat.

**Voix.** Les trois `VOIX_GEMINI_*` sont parties du `.env` de production
(sauvegarde `.env.avant-menage-gemini`, effet au prochain
`up -d --force-recreate`), et les derniers restes du moteur ont quitté le
code. Le catalogue OpenAI est refait : `cedar` et `marin` en **qualité
supérieure**, `ballad` et `sage` en **qualité moyenne**, le niveau affiché à
côté de chaque nom. Ce n'était pas qu'une affaire de goût : le catalogue
d'OpenAI mélange deux générations, `onyx` et `echo`, les deux essayées à la
table, viennent des modèles `tts-1` et *récitent* au lieu de jouer. Seules
`marin` et `cedar` sont recommandées par la documentation. Les quatre voix
Piper restent proposées, annoncées comme gratuites.

**Bug du champ de saisie.** Un seul brouillon servait les trois canaux : un
texte commencé en public suivait le joueur dans le privé au MJ, et
réciproquement. Ce n'est pas une gêne, c'est un accident qu'on ne rattrape
pas, une narration publique partant à toute la table en direct. Un brouillon
par canal désormais, vidé à l'envoi.

**Interface.** Fiche Terre du Milieu : sections repliables, comme D&D depuis
le 4 décembre (équipement, talents, langues, caractéristiques, progression,
séquelles ; la barre d'Ombre reste toujours visible, comme les PV).
Narration : bouton **Copier** et bouton **Replier**, désormais toujours
visibles, ils n'apparaissaient qu'au survol et personne ne les a trouvés en
trois heures. Fil : on arrive **en bas** au chargement. Journal : un avis
discret en bas à droite quand il s'enrichit, un seul par tour, qui ouvre le
panneau d'un clic. Validation : confirmation quand on valide sans avoir rien
envoyé **en public**, avec une phrase différente selon qu'un texte reste ou
non dans le champ.

**Combat.** Colonne de gauche dédiée, qui n'existe que pendant un combat :
qui m'a pris pour cible, initiative en colonne, PV en chiffres et en barre,
adversaires debout avant ceux qui sont tombés, malus d'encerclement, et le
plan. Repliable, et repliée elle laisse une tranche. La colonne de droite se
masque entièrement, avec la même tranche pour revenir. Le bandeau du haut
abandonne le détail des adversaires quand la colonne est dépliée, et le
reprend dès qu'elle se replie ou sous 1280 px.

**La carte de combat était bien en place.** Elle n'est jamais apparue parce
que le MJ n'a envoyé aucun `plan` : le combat de la séance ne porte que
`ordre` et `adversaires` en base, et la fonctionnalité a été livrée par
`b996834` à **01 h 55**, soit après la fin de la séance à 01 h 33. Rien à
corriger, seulement à rejouer.

## 0 bis. Infobulles, troisième passe du 5 décembre — FAIT

*Déployé.* Objectif donné : qu'un joueur n'ait **jamais** à demander au
MJ ce qu'une ligne de sa fiche veut dire. Cette question coûte un tour de
table **et** des tokens, pour une phrase que le pack porte déjà.

**Trois causes, trouvées en mesurant et non en supposant.**

1. **Une coquille dans le pack** : il écrivait `Athétisme`, sans le « l ».
   Le mot est faux dans quatre fichiers (`index.json`, `INDEX_GENERAL.md`,
   `GLOSSAIRE_FR_EN.md`, et le chapitre lui-même). Corrigé à la source,
   pack réimporté.
2. **Des catégories exclues de la recherche** : `Race` et `Sous-race` n'y
   étaient pas, donc « Vision dans le noir », « Résistance naine » et
   « Connaissance de la pierre » n'avaient aucune infobulle **alors que le
   pack les décrit**. Elles y sont, avec `Classe`, `Sous-classe`,
   `Historique`, `Règle` et `Monture/véhicule`.
3. **La fiche est écrite par le MJ, pas par le pack.** Il approche les noms
   (« Vêtements courants » pour « Vêtements communs », « Restauration
   arcanique » pour « Restauration magique »), invente des adresses par
   symétrie (`fighter-second-wind` quand le SRD écrit `second-wind`), et
   nomme des choses plus précises que les entrées qui les portent.

La résolution tolère désormais ces écarts, **plus un cas qui manquait** :
quand la ligne nomme un sous-titre de l'entrée trouvée, c'est **ce
paragraphe-là** qui est cité. Survoler « Vision dans le noir » ne répond
plus par l'âge et la taille des nains, et « Style de combat : Défense »
donne la variante choisie et non le chapitre entier.

La tolérance s'arrête là : ce que le pack ne porte pas ne reçoit aucune
infobulle, jamais celle d'une entrée voisine.

**Lignes désormais expliquées, et qui ne l'étaient pas** : initiative,
jets de sauvegarde (ils n'avaient qu'un `title` natif, lent et
inaccessible au clavier), DD de sauvegarde des sorts, bonus d'attaque de
sort, emplacements de sorts, concentration, PV temporaires, épuisement. Et
côté Terre du Milieu : talents, langues et leur niveau, Ombre et Lumière,
séquelles. Toutes sont des **citations littérales** vérifiées par un test
qui relit le document.

**En amont** : les prompts de création demandent maintenant les noms exacts
du pack, et une `note` courte sur tout objet inventé. La Terre du Milieu
n'a aucun catalogue d'objets : la note du MJ y est la **seule** chose qui
puisse expliquer un objet, et elle manquait partout.

**`jdr:infobulles-manquantes`** fait le tour d'une fiche et nomme ce qui
reste muet. Le trou ne se voit pas dans le code, il dépend de ce que le MJ
a écrit. Relevé actuel sur les fiches locales : 4 lignes sur 32 pour la
fiche D&D (des objets d'ambiance inventés par le MJ), et **toutes** les
lignes d'inventaire des deux fiches Terre du Milieu, faute de notes.

## 0 ter. L'équipement : deux jeux, deux régimes — FAIT

*Déployé.* Question de Cédric : y a-t-il une liste d'équipement, ou le
MJ invente-t-il ? Vérifié dans les deux documents, les réponses diffèrent.

**D&D : oui, un vrai catalogue.** 37 armes, 13 armures, 116 pièces
d'équipement, 31 outils, 40 montures, 362 objets magiques. La fiche s'y
rattache par le nom. Les deux objets de départ sans infobulle venaient de
synonymes du MJ, pas d'un manque du pack.

**Terre du Milieu : non, des CLASSES.** La §7 donne un dé de dégâts et une
solidité par classe d'arme, une protection et une solidité par armure. Le
MJ compose le nom et choisit la classe, et les règles le prévoient (« 2 ou
3 objets utiles choisis par le MJ »). Un billet de fête inventé pour une
quête est donc parfaitement régulier.

**Mais une fois la classe choisie, les chiffres sont dans le tableau.** Et
le MJ les inventait : sur les deux fiches réelles, **six objets sur six**
portaient une solidité fausse, toujours trop basse.

| Objet | Dé / protection | Solidité écrite | Table §7 |
|---|---|---|---|
| Hache d'armes à fer large | 1d8 | 8 | **12** |
| Marteau de forge à main | 1d6 | 9 | **10** |
| Tablier de cuir renforcé | −1 | 5 | **10** |
| Couteau de cuisine | 1d4 | 6 | **8** |
| Fronde de cuir | 1d4 | 4 | **8** |
| Gilet de cuir rembourré | −1 | 5 | **10** |

Ce n'est pas un détail d'affichage : la solidité perd 1 point par échec
critique, par coup critique reçu et par coup de 10 dégâts, et **à 0
l'objet est brisé**. Une armure à 5 au lieu de 10 se brise deux fois plus
vite, et rien à la table ne permettait de s'en apercevoir.

Le serveur impose désormais la valeur du tableau, à la création **et sur
tout objet ramassé en jeu** (le butin échappait à la règle que la fiche
initiale respectait). Correction **vers le haut seulement** : le bâton de
mage est à 20 pour un dé de 1d6 et les légendaires à 30 ou plus, les
écraser serait la faute inverse. Un test relit `docs/regles.md` et compare
le tableau du code à celui du document.

Les deux fiches existantes gardent leurs chiffres faux : la normalisation
ne s'applique qu'aux écritures. Décision de Cédric (5 décembre) : ce sont
des parties de test, elles n'ont pas vocation à continuer, on ne les
retouche pas.

## 0 quater. La fiche de D&D restructurée — FAIT

*Déployé.* Objectif : trouver immédiatement, sans déchiffrer.

**Trois registres, trois formes.** Un SCORE est une tuile (Défense,
Initiative, Perception) : étiquette en petites capitales, grand chiffre,
reconnaissable à sa place avant d'être lu. Une RÉSERVE est une barre
(points de vie, dés de vie) : elle se lit en proportion. Le RESTE est une
section repliable, et toutes le sont désormais, y compris les
caractéristiques.

**Les caractéristiques passent en blocs**, le modificateur devant le score
puisque c'est lui qu'on ajoute au dé, la sauvegarde détachée par un filet
parce que c'est un autre jet.

**Les dés de vie remontent** à côté des points de vie : ils vivaient tout
en bas, entre les caractéristiques et les aptitudes, loin de ce à quoi ils
servent.

**Chaque section repliée dit encore quelque chose** (compétences
maîtrisées, argent, DD des sorts, nombre d'aptitudes) : sans résumé,
replier se paie d'un aller-retour et plus personne ne replie rien.

### Et un bug que seule la capture d'écran a montré

Le sac était classé sur les champs `degats` et `ca` de l'objet. Or le MJ
de D&D n'écrit **que des noms** : `{"nom": "Cotte de mailles"}`, rien de
plus. Le classement ne trouvait donc jamais rien, et les neuf objets de la
fiche réelle tombaient tous dans « Sac », armure et arbalète comprises —
exactement la liste à plat que le rangement devait éviter.

Le pack, lui, sait ce qu'est chaque objet, et la notice le dit déjà : le
sac se range maintenant sur la **catégorie du pack** (armes, protections,
objets magiques, outils, puis le reste), avec les champs en repli pour une
fiche ancienne.

**Ce bug ne se voyait ni au build ni dans les tests.** Il a fallu un rendu
statique de la fiche avec les vraies données et une capture d'écran. À
refaire à chaque changement d'affichage un peu large.

## 0 quinquies. Retours du 5 décembre après-midi — FAIT, déployé

**Colonne de combat.** Le repli vivait en pied de colonne, qu'une mêlée à
douze rendait inatteignable : il passe en tête. Replié, il reste un **rail**
de 36 px, avec son icône, son nom à la verticale et le nombre d'adversaires
debout. Il disparaît avec le combat.

**Barres de défilement** au laiton des étiquettes, rail compris : un gris
neutre au bord d'une page de parchemin était la seule chose de l'écran à
venir du système d'exploitation.

**Emplacements de sorts** remontés avec les points de vie et les dés de
vie. C'est une réserve : elle se vide en séance et décide de ce qu'on peut
encore faire. Elle vivait repliée sous « Magie ». Vide, pas une ligne : un
guerrier ne la voit jamais.

**Réglages** (ex-« Partie ») en **modale** centrée, fond assombri. Dix
réglages avec leur raison écrite à côté ne tiennent pas dans un panneau de
320 px accroché au coin de l'écran. La **longueur de narration** et le
**modèle du MJ** s'y changent enfin en cours de partie : ce sont les deux
leviers de coût, et ils n'existaient qu'à la création.

### Infobulles : deux dérives de plus, et une limite assumée

Mesurées sur la fiche du magicien de production :

- « Main de mage » quand le pack écrit « Main **du** mage » : un article ;
- l'adresse `wizard-spellcasting` quand le SRD écrit `spellcasting-wizard` :
  les deux mêmes mots, dans l'ordre inverse.

Les noms se réduisent désormais à leurs **mots pleins** en dernier recours.
Vérifié avant d'ouvrir cette tolérance : sur les 1 502 entrées du pack, elle
ne fait se rencontrer **aucune** paire d'entrées distinctes. Et la première
passe bredouille sortait avant le rattrapage, alors qu'une fiche dont aucun
nom ne correspond exactement est précisément celle qui en a besoin.

**La partie était épinglée sur la v1** : c'est pour cela qu'`Athlétisme`
restait muet malgré la correction. Montée en v2, vérifié, 34 notices.

**Ce qui reste muet, et pourquoi.** Cinq objets du magicien existent dans
le pack sous un autre nom, que le MJ a **paraphrasé** : « Grimoire » pour
« Grimoire de sorts », « Plume » pour « Plume à écrire », « Bouteille
d'encre noire » pour « Encre (bouteille de 30 ml) », « Ration de voyage »
pour « Rations de subsistance », « Craie d'ossements » pour « Craie (1
morceau) ». Ce n'est plus un article, c'est une reformulation, et la
rattraper demanderait un rapprochement flou qui finirait par afficher la
mauvaise règle. Le prompt l'interdit désormais à la source ; les fiches
créées avant gardent leurs trous. Le reste est inventé pour l'aventure
(« Billet de Corvin ») et n'a rien à faire dans un catalogue.

## 1. Les « petits bugs à droite à gauche » — liste attendue

Cédric les a notés pendant la séance du 3 au 4 décembre et les enverra.
**En attendant, le journal de production a été dépouillé**, et il a livré
trois choses (voir §2.5 ci-dessous) : deux déjà corrigées pendant la séance
elle-même, une qui ne l'était pas et qui expliquait un comportement visible
à la table.

## 1 bis. Comportement du MJ — FAIT le 5 décembre

Deux dérives relevées en jouant, et elles se ressemblent : dans les deux
cas le MJ joue à la place de la table en croyant bien faire.

**Il décidait des actes.** Un panier de vivres que personne n'avait dit
ramasser s'est retrouvé pris. La consigne existait déjà et elle avait cédé
parce qu'elle était trop large : elle interdisait aussi de faire parler ou
se déplacer un personnage, c'est-à-dire le liant ordinaire du récit, donc
elle se faisait enfreindre partout. La ligne passe maintenant entre le
**liant**, qui appartient au MJ, et l'**acte**, qui appartient au joueur,
avec la liste des actes nommés un par un et un critère pour le reste : ce
geste changerait-il sa fiche, son inventaire, son argent, sa place dans un
combat, ou l'état de quelqu'un d'autre ? Le bloc des joueurs silencieux
nomme les mêmes actes, pour la même raison.

**Il soufflait la solution.** Nouveau réglage de partie **« Indices du
MJ »**, éteint par défaut, à la création comme en pleine séance. Éteint, le
MJ décrit tout ce qui est là sans rien dissimuler et s'arrête avant la
conclusion. Allumé, il glisse une piste dans la fiction quand la table
piétine, jamais un menu, et montrer la corde ne devient pas la nouer.

À observer sur la prochaine séance : la **sortie moyenne était de 4 123
tokens par narration** (5,41 $ de narration sur 6,12 $ de séance). Les deux
dérives produisaient du texte ; le chiffre devrait baisser tout seul.

## 2. Ce qui est ouvert, et qu'on a constaté soi-même

### 2.1 Le coût des images n'est pas compté — ~~à traiter en premier~~ FAIT

*Corrigé et déployé le 5 décembre. Reste à constater sur une vraie image.*

Deux causes, et il fallait les deux pour que le total reste à zéro :

- le registre `ai_models` désignait un gabarit nommé **`image`**, posé du
  temps où le module était éteint, pendant que le `.env` faisait appeler
  `gpt-image-2`. Le tarif était donc cherché sous un identifiant qui
  n'avait jamais servi ;
- et la ligne d'`ai_prices` de ce gabarit portait un prix **nul**,
  volontaire tant qu'il n'avait pas été vérifié chez OpenAI.

Ce qui a changé : `ImageProvider::generer()` rend désormais un
`ImageResult` qui porte le modèle qui a **répondu** et ses compteurs de
tokens, et c'est lui qui est chiffré et inscrit dans `ai_calls`. Le
registre prime sur le `.env`, comme pour la narration, de sorte que les
deux ne peuvent plus diverger. Un coût nul se journalise au lieu de passer
pour une image gratuite.

Les images se facturent au **token** chez les modèles récents : la taille
et la qualité ne sont pas un tarif à part, ce sont des tokens de sortie.
Une ligne ordinaire de la grille suffit donc, tarifée 8 $ / 30 $ / 2 $ par
million (tarifs publics OpenAI du 4 décembre), et `image_usd_per_unit` ne
sert plus qu'aux modèles anciens, qui ne comptaient rien.

**Les douze images déjà produites ne sont pas rechiffrées** : leurs
compteurs n'ont pas été conservés, et un coût reconstitué serait un coût
inventé. Le total de décembre restera donc faux de ces douze lignes.

Migration appliquée en production. Reste à confronter le chiffre à la
facture OpenAI réelle, comme pour les tarifs d'Anthropic : la première
illustration produite doit porter un `cost_usd` non nul.

### 2.2 La voix gratuite de repli est tombée — FAIT

*Corrigé et déployé le 5 décembre, mesuré sur le VPS : 8,2 s et 20,5 s.*

`production.WARNING: Service de voix injoignable`, cURL 28, délai de 30 s
dépassé sur `http://tts:5000/synthese`. Le conteneur `tts` tournait et se
disait *healthy* : il ne mentait pas, il était seulement trop lent.

Reproduit en local sur une narration ordinaire de 1 768 caractères, machine
à seize cœurs : **7 s avec `siwis`, 26 s avec `tom`**, dont le modèle
échantillonne deux fois plus haut. Le VPS a moins de cœurs. Le chiffre de
« plus de 50 fois le temps réel » inscrit dans `CLAUDE.md` était faux, et
c'est lui qui avait fait choisir trente secondes ; il est corrigé.

Deux corrections, parce qu'aucune ne suffisait :

- le service synthétise les **phrases en parallèle**, en reprenant le
  découpage de Piper, qui travaille déjà phrase par phrase. L'inférence
  relâche le verrou global de Python, donc les fils travaillent vraiment en
  même temps : 26 s deviennent 13 s, 7 s deviennent 5 s. Fils bornés à
  quatre (`VOIX_FILS`), la machine fait aussi tourner le jeu ;
- le **délai suit la longueur du texte** (15 s + un caractère pour 40),
  au lieu d'être fixe. Un délai fixe est faux aux deux bouts : il coupe le
  long récit qui arrivait, et fait patienter une demi-minute devant un
  service tombé.

Image `tts` reconstruite en production : elle tourne avec **2 fils**, le
VPS ayant 2 cœurs.

Reste ouvert, et volontairement non traité : la synthèse se fait **dans la
requête HTTP**, donc elle retient un worker PHP pendant qu'elle calcule. La
pré-synthétiser dès la résolution du tour la rendrait instantanée pour le
joueur, mais le chemin du cache porte le timbre, donc il faudrait choisir
lequel préparer. À rouvrir si l'attente gêne vraiment en séance.

### 2.3 La fuite de messages privés n'a qu'un verrou de consigne

Les trois verrous de code tiennent (filtre en base, canal Reverb, tri côté
navigateur) ; la fuite venait du MJ recopiant son message privé dans la
narration publique. C'est désormais interdit dans la définition de l'outil,
dans le bloc système, et rappelé au tour qui porte du secret.

**Mais ça reste une consigne**, et c'est le verrou qui a déjà cédé une fois.
Si Cédric le revoit, il faudra durcir : détecter un recouvrement fort entre
`narration` et un `messages_prives` du même tour, et le journaliser au
minimum. À ne faire que sur récidive constatée, la détection étant floue par
nature.

### 2.4 Les infobulles ne suivent pas une fiche qui change en direct

Les notices du pack sont calculées au chargement de la page. Un objet ramassé
en cours de séance s'affiche aussitôt, mais **sans son infobulle** jusqu'au
prochain chargement. Limite connue et assumée pour l'instant.

### 2.5 Ce que le journal de production a livré — dépouillé le 5 décembre

Séance du 3 décembre 22 h au 4 décembre 1 h 33, 29 narrations.

- **Images en 400** (`The model 'gpt-image-1' does not exist`, puis
  `dall-e-3`) : déjà corrigé **pendant** la séance par
  `IMAGES_MODELE=gpt-image-2`. Rien à faire.
- **Reverb en « Payload too large »** à 23 h 43 : déjà corrigé par `05a70b9`
  à 0 h 08, soit vingt-cinq minutes plus tard. Rien à faire.
- **`ResoudreTourJob has been attempted too many times`**, tours 17 et 28 :
  **non corrigé, et c'en était un vrai.** Traité le 5 décembre, voir §2.6.
- **Voix injoignable, cURL 28** : §2.2, corrigé.

### 2.6 La file reprenait un tour encore en cours — FAIT

*Corrigé et déployé le 5 décembre.*

`retry_after` valait 90 secondes quand une narration d'Opus en prend 60 à
85. Les chiffres concordent à la seconde : appel estimé à 0 h 09 min 04,
erreur à 0 h 10 min 34, soit **90 secondes** ; et 01 h 31 min 43 → 01 h
33 min 15, soit 92.

Ce que la table voyait : « Le MJ n'a pas pu répondre. L'hôte peut relancer
la résolution. », **quinze secondes avant que la narration n'arrive pour de
bon**. Ce qui se passait dessous est plus grave : la reprise rendait le
verrou d'un appel encore en vol, donc l'hôte pouvait relancer un tour déjà
en cours de paiement. Et `CreerFicheJob`, qui n'a pas `$tries = 1`, pouvait
être payée **trois fois** par le même mécanisme (une occurrence le
1er décembre à 20 h 05).

`retry_after` passe à 360, au-dessus du plus long `timeout` de nos jobs
(300). Un job vraiment mort n'est plus repris par la file mais par
`jdr:resoudre-tours-expires`, qui attend le timeout plus deux minutes et qui
seul sait distinguer un worker tué d'un worker lent. `failed()` refuse pour
la même raison de toucher au verrou d'une tentative qui n'a jamais tourné.
Un test lit les `timeout` réels des classes de `app/Jobs` et échoue si l'un
dépasse `retry_after`.

### 2.7 Ce que la séance a confirmé

- **Taux de lecture du cache : 78,9 %** sur 29 narrations. La cible de 60 %
  est largement dépassée en régime réel.
- Coût de la séance : **6,12 $**, dont 5,41 $ de narration.
- Le **pack D&D est bien importé et publié** en production.

## 3. Fait le 4 décembre, à ne pas refaire

Pour mémoire, et parce que plusieurs de ces corrections touchaient des
endroits qu'on risque de rouvrir :

- **Production débloquée** : `IMAGES_MODELE=gpt-image-2` (gpt-image-1 et
  dall-e-3 ont été retirés du catalogue OpenAI) et `VOIX_MOTEUR=openai`.
  Image et voix vérifiées en réel. Piège : `docker compose restart` ne relit
  pas le `.env`, il faut `up -d --force-recreate` puis `config:cache`.
- **Diffusion** : une narration longue dépassait la taille maximale d'un
  message Reverb, qui la refusait **en silence**. Texte envoyé une seule
  fois, borne portée à 64 000 octets.
- **Dés** : rappel de l'obligation de lancer, dans le bloc du tour pendant un
  combat, et signalement quand un round précédent s'est résolu sans un jet.
- **Agentivité** : interdiction faite au MJ de jouer à la place des joueurs,
  et les joueurs silencieux sont désormais nommés dans le tour.
- **Progression D&D** : la montée de niveau se rappelle au premier tour d'une
  scène nouvelle. Décision actée confirmée : paliers d'histoire, pas d'XP.
- **Plan de combat** : grille tactique en colonne de gauche, dessinée par le
  navigateur.
- **Budget** : un plafond atteint n'enferme plus l'hôte sans bouton, et le
  budget se règle depuis la salle.
- **Fiche** : emplacements de sorts rendus (`emplacements_rendus`), mise à
  jour en direct, sections repliables, notices du pack au survol.
- **Images** : plafond pour toute la partie et thème libre, à la création
  comme en séance.

## 4. Ménage de production, sans urgence

- `.env` : les trois `VOIX_GEMINI_*` sont mortes depuis le 2 décembre.
- `/srv/jdr/.env.sauvegarde-20261203-*` : copie prise avant la modification
  du 3 décembre, supprimable.
