# Passage à Donjons & Dragons : suivi des lots

Ce fichier est le plan de travail. Un lot = une livraison vérifiable, avec son
critère de passage. Rien n'est coché tant que le critère n'est pas tenu.

La règle qui gouverne tout le reste : **la Terre du Milieu ne perd rien.** Elle
devient une implémentation parmi deux, et le critère de passage de la phase A
est que ses 690 tests passent sans modification de comportement.

---

## Fait le 2 décembre 2026 : le pack de règles

Le pack est à `docs/regles-dnd5e/`, en **français intégral**. État vérifié par
`_outils/verifier.py` : 0 chaîne anglaise résiduelle, 1 538 entrées indexées
avec un nom français, 334 fiches de monstres et 362 fiches d'objets magiques
cohérentes avec les données.

- [x] **Trous de la VF d'origine comblés.** 67 corrections (noms restés
      anglais, « Athétisme », « Armure intérmédiaire », `Grappled`, la table
      des catégories d'équipement traduite mot à mot et donc fausse) et
      **475 références croisées** réalignées sur leur entrée canonique.
      L'anglais a servi d'arbitre : il ne diverge jamais (0 sur 8 453), donc
      tout écart français était une dérive.
- [x] **334 monstres et 362 objets magiques traduits.** 3 420 traductions à la
      main, plus 521 formules d'attaque rendues par gabarit pour qu'elles
      soient identiques d'une fiche à l'autre. Distances converties en mètres
      selon la convention déjà employée par les sorts français.
- [x] **Les 696 fiches Markdown régénérées** depuis le JSON français, et les
      index (`index.json`, `INDEX_GENERAL.md`, les deux index de dossier,
      `GLOSSAIRE_FR_EN.md`) reconstruits avec les noms français.
- [x] **L'anglais supprimé** (`08_donnees_json/en/`, 3,8 Mo). Conséquence
      documentée dans `_outils/README.md` : une correction se fait désormais
      dans `08_donnees_json/fr-FR/`, et rejouer l'assemblage complet demande de
      récupérer la source publique citée dans `LICENCE_ET_SOURCES.md`.

---

## Fait le 3 décembre 2026 : les unités

`verifier.py` cherchait des mots anglais, pas des unités : une fiche
entièrement française pouvait garder ses pieds et ses livres sans qu'il
bronche. Il manquait donc des conversions, et le défaut était pire qu'un
oubli : la fiche de monstre annonçait « allonge 1,50 m » quand la table des
armes, deux onglets plus loin, annonçait « 5 ». Le MJ n'avait aucun moyen de
savoir laquelle lire.

- [x] **88 zones de sorts** passées en mètres (« sphère (rayon) 20 pieds
      (6.0 m) » → « sphère (rayon) 6 mètres »), **9 vitesses de race**, et le
      mille de *Mirage* aligné sur la conversion du pack (1,5 km).
- [x] **Table des montures et véhicules** : les colonnes Vitesse et Capacité
      de charge étaient restées intégralement en impérial (`50 ft/round`,
      `480 lb.`, `1.5 mph`), seule la colonne des noms avait été traduite.
- [x] **Poids en kilogrammes** dans les six tables d'équipement. Ce n'était
      pas une préférence : le chapitre des règles dit déjà « capacité de
      charge = Force × 7,5 » **en kilogrammes**, et les tables répondaient en
      livres. La capacité se comparait à des poids d'une autre unité.
- [x] **Portées des armes en mètres**, mêmes raisons.
- [x] **Séparateurs à l'anglaise** corrigés (« 4,500 mètres carré »,
      « 1/1,000 » dans la table de conversion des monnaies), points décimaux
      passés en virgules, et les facteurs de puissance rendus en fractions
      (`0.25` → `1/4`) comme sur les fiches de monstres.
- [x] **Rythme de voyage et saut** convertis : ils étaient les deux dernières
      règles chiffrées en miles et en pieds de l'aide-mémoire du MJ.
- [x] **Le contrôle manquant ajouté à `verifier.py`.** Il refuse désormais
      toute unité impériale ou tout point décimal dans le Markdown, en
      laissant passer les lignes de conversion (celles qui portent un « ≈ »).

**À retenir pour les phases B et C :** le Markdown est métrique, **le JSON ne
l'est pas**. Les champs *numériques* de `08_donnees_json/fr-FR/` gardent les
unités du SRD (`"weight": 2` en livres, `"range": {"normal": 150}` en pieds) ;
seules les chaînes en prose ont été converties. C'est voulu, la donnée source
reste la donnée source, mais **l'import de B2 doit convertir** (×0,5 pour les
livres, ×0,3 pour les pieds), sinon la fiche affichera une charge au double de
sa valeur.

---

**À décider avant de commencer la phase B** : le pack n'est pas suivi par git.
Un `git clean` effacerait le travail. Voir les questions en fin de fichier.

---

## Lot 0 : les trois bugs qui empêchent de jouer

**3 décembre, tour complet joué en local avec la vraie clé** (0,85 $, neuf
appels) : les trois chemins passent en réel, navigateur compris. Le relevé
détaillé et les tâches restantes sont dans `docs/a-faire.md` ; ce qui suit
reste le signalement d'origine, en attente du message exact côté production.


Indépendant de tout le reste, et dans du code qu'aucune phase ne touche.

- [ ] **0.1** Erreur 500 sur la lecture de voix pour un joueur invité.
      Piste : la route audio applique la policy du message ; vérifier
      `VoixController`, `VoixDeLaPartie` et le cas d'un joueur sans préférence
      de timbre enregistrée.
- [ ] **0.2** L'invitation à une partie ne fonctionne pas. Depuis le passage
      des jetons en empreinte SHA-256, le clair n'existe qu'à la création :
      vérifier `Services/Invitations` et la route d'acceptation.
- [ ] **0.3** Erreur à la création de compte depuis l'administration.
      Reproduire d'abord : le message exact manque.

*Critère :* ton ami rejoint une partie, écoute une narration, et personne ne
voit de 500.

**Enquête du 3 décembre, et ce qu'elle a donné :** les trois chemins passent
en local, reproduits de bout en bout (création de compte depuis Filament,
lien d'invitation suivi par un inscrit, par un inconnu qui s'inscrit, et par
deux personnes sur le même lien partageable, lecture d'une narration et d'un
extrait de voix par un joueur non-hôte). Aucun ne casse. **Ces trois bugs
sont donc propres à la production**, et le code seul ne les livre pas.

**Relevé sur le VPS le 3 décembre**, et il change le diagnostic :

- **Aucune 500 dans les journaux.** `laravel.log` ne porte que deux incidents
  anciens (un `CreerFicheJob` épuisé le 1er décembre, des coupures DNS vers
  Redis pendant un redémarrage). Le journal d'accès ne montre que des **404**.
  Les trois symptômes rapportés ne sont donc probablement pas des 500.
- **0.2 n'est pas un bug, c'est la règle qui s'applique.** L'unique invitation
  en base est valide (empreinte de 64 caractères, 1 usage sur 5, non expirée,
  non révoquée), Jimmy est bien entré par elle, et la partie 1 est passée
  `en_cours`. Tout nouvel usage du lien se fait donc refuser par « Cette
  partie a commencé : il n'est plus possible de la rejoindre. » C'est la
  décision actée du 2 décembre, qui empêche un arrivant sans personnage de
  bloquer un tour. Ce qui manque n'est pas du code, c'est que le message
  arrive **à l'hôte quand il fabrique le lien**, et pas à l'invité après coup.
- **0.1 : le `.env` de production n'a pas de `VOIX_MOTEUR`**, pas de
  `OPENAI_API_KEY`, et porte encore les trois clés `VOIX_GEMINI_*` d'un moteur
  retiré le 2 décembre. À vérifier avant toute correction de code : le
  symptôme vient peut-être de là.
- **0.3 reste sans trace.** Rien dans les journaux, et les deux comptes
  existants sont sains (vérifiés, dont un administrateur).

---

## Phase A : rendre le socle multi-système

Aucune ligne de D&D dans cette phase. On rend seulement possible qu'il y ait
deux jeux.

- [x] **A1. Contrat et registre.** *(fait le 3 décembre 2026)* `app/Systemes/Contrat/SystemeDeJeu.php` :
      questions de création, schéma de fiche, validation, ligne d'état, bloc
      fiche du prompt, champs supplémentaires de `cloturer_tour`, application
      des résultats, glossaire, conventions de dés. `Registre.php` résolu
      depuis `rulesets.systeme`. Migration : colonne `systeme` sur `rulesets`,
      valeur `terre-du-milieu` pour l'existant.
      *Critère :* le registre rend le système de la Terre du Milieu, rien
      d'autre n'a bougé.

- [x] **A2. Déménagement de la Terre du Milieu.** *(fait le 3 décembre 2026)* `Services/Rules/SheetSchema`
      (32 Ko) devient `app/Systemes/TerreDuMilieu/`. Les neuf appelants passent
      par le registre : `CharacterController`, `CreerFicheJob`,
      `CharacterService`, `TurnOutcomeApplier`, `SheetPromptBuilder`,
      `CompactLineBuilder`, `Character`, `CharacterForm`, `SheetGlossaire`.
      *Critère :* `make check` vert sans modifier un seul test.
      *Dépend de A1.*

### Ce que A1 et A2 ont donné, et ce qu'ils ont appris

`app/Systemes/Contrat/SystemeDeJeu.php`, 17 méthodes, et une frontière qui
tient en une phrase : **ce qui coûte des tokens appartient au moteur, ce qui
se décide par les règles appartient au système.** Le moteur décide où va la
ligne d'état dans le prompt et quand elle est mise en cache ; le système
décide ce qu'elle dit. L'inverse rendrait chaque nouveau jeu capable de
casser la discipline de coût.

Une implémentation ne connaît **aucun modèle Eloquent** : elle reçoit des
tableaux et en rend. C'est ce qui la rend testable sans migration, et ce qui
l'empêche d'aller modifier une partie par la bande.

`Registre` résout depuis `rulesets.systeme`, **pas depuis la partie** : une
partie épingle sa version pour que son passé ne change pas sous elle, et le
jeu auquel on joue fait partie de ce passé. Un système inconnu **lève**, il
ne retombe pas sur un défaut : arbitrer une table avec les règles d'un autre
jeu est pire que de s'arrêter, parce que personne à la table n'aurait de quoi
s'en apercevoir. Un import sous un moteur inconnu est refusé **à l'import**,
pas à l'ouverture de la séance.

Trois classes ont déménagé sans une ligne de changement (`SheetSchema`,
`SheetGlossaire`, `CompactLineBuilder`), et seuls leurs `use` ont bougé dans
les trois fichiers de tests qui les nomment : aucune assertion réécrite.

**Ce que le déménagement a révélé**, et c'est le vrai gain du lot : des
règles de la Terre du Milieu vivaient **dans le moteur**, où rien ne disait
qu'elles étaient propres à un jeu. Un second système en aurait hérité sans
que personne le veuille.

- `ToolRegistry` écrivait `ombre_lumiere`, `talents_ajoutes` et
  `langues_etudiees` dans le schéma de `cloturer_tour`.
- `TurnOutcomeApplier` appliquait les trois, et tenait en plus les **destins
  sans retour** (0 PV tue, −10 sur la barre fait passer à l'Ennemi).
- `CharacterService` nettoyait les réponses sur une liste de champs de
  Tolkien ; `CharacterController` portait les sept questions et leurs règles
  de validation en dur.

Tout cela est maintenant derrière `champsDeCloture()`,
`appliquerAuPersonnage()`, `destinImpose()`, `nettoyerLesReponses()`,
`questionsDeCreation()` et `reglesDeCreation()`.

**Un piège rencontré, à ne pas refaire en C6 :** en déplaçant
`talents_ajoutes`, la réécriture « propre » dédoublonnait sans tenir compte
de la casse et ne rendait rien quand rien ne changeait. C'était mieux, et
c'était un changement de comportement non demandé au milieu d'un
déménagement. Un déménagement ne corrige rien : il déplace.

*Critère tenu :* `make check` vert, **699 tests** (690 d'avant, inchangés,
plus 9 pour le registre), 12 135 assertions.

---

- [x] **A3. Choix du jeu à la création.** *(fait le 3 décembre 2026)* `CampaignService` prend un `systeme`
      et épingle la dernière version publiée de ce système ;
      `Pages/Parties/Creer.vue` propose le choix. `config('jdr.ruleset_par_defaut')`
      devient un défaut de système.
      *Critère :* créer une partie Terre du Milieu donne exactement le même
      résultat qu'avant.
      *Dépend de A1.*

- [x] **A4. Front résolu par système.** *(fait le 3 décembre 2026)* `CharacterSheet.vue` (616 l.) et
      `Pages/Parties/Personnage.vue` (965 l.) deviennent des composants résolus
      dynamiquement, par-dessus les primitives partagées déjà en place : barres,
      `Infobulle`, groupage d'inventaire, les cinq variables CSS de confort.
      *Critère :* la salle Terre du Milieu est pixel pour pixel la même.
      *Dépend de A2.*

- [x] **A5. Cloisonner la chronique.** *(fait le 3 décembre 2026)* `chronicle_entries` gagne son système.
      Sans cela, `ChroniqueService` recopierait la chute d'un Dúnadan dans le
      `world_prompt` d'une campagne de Faerûn.
      *Critère :* une entrée Terre du Milieu n'apparaît jamais dans une partie
      D&D, et c'est testé sur le prompt assemblé.
      *Dépend de A1.*

---

### Ce que A3, A4 et A5 ont donné

**A3.** L'hôte choisit un **jeu**, pas un numéro de version : « Terre du
Milieu », et la partie épingle d'elle-même la dernière version publiée de ce
jeu. Le formulaire annonce laquelle, parce qu'une partie ne changera plus de
version ensuite sans que l'hôte le décide. `ruleset_id` reste accepté et
l'emporte : c'est le seul moyen de rejouer une édition ancienne.

La dernière version d'un système se choisit **par date de publication**, et
non par numéro : le numéro compte à l'intérieur d'une lignée (`slug`), et
rien n'interdit demain deux lignées servies par le même moteur, une campagne
maison bâtie sur D&D par exemple. Comparer leurs numéros n'aurait aucun sens.

Un jeu sans aucune version publiée **n'est pas proposé** : le choisir
échouerait à la création, et l'hôte n'aurait aucun moyen de comprendre
pourquoi.

**A4.** `resources/js/Systemes/registre.js` est le pendant navigateur de
`App\Systemes\Registre` : le serveur envoie `partie.systeme`, le front en
déduit l'écran. Les composants sont chargés en **asynchrone**, et c'est tout
l'intérêt : le bundle d'une table de la Terre du Milieu ne porte pas la fiche
de D&D, ses tables de sorts et ses états. Mesuré après le découpage :
`FicheDePersonnage` 15 ko et `CreationDePersonnage` 19 ko sortent du bundle
de la salle, et `Pages/Parties/Personnage.vue` tombe de 965 lignes à 58, le
reste étant le cadre (titre, retour vers la salle, colonne de lecture).

Une seule primitive a été extraite, `Components/Jeu/Barre.vue`, parce que les
trois jauges de la fiche (points de vie, charge, Ombre et Lumière) disaient
la même chose de trois façons identiques et que chaque jeu aura les siennes.
Son `role="img"` et son libellé ne sont pas décoratifs : une barre sans eux
est un rectangle muet pour un lecteur d'écran, alors qu'elle porte un chiffre
qui décide d'un malus.

*Critère tenu, et vérifié à l'écran* : salle et écran de création ouverts
dans un navigateur, aucune erreur de console, les trois jauges rendues, le
sac groupé, les sept questions et les talents par domaine affichés. Le corps
extrait est identique au document d'origine au reformatage de Prettier près,
vérifié caractère par caractère après normalisation des espaces.

**A5.** `chronicle_entries.systeme`, figé **à l'écriture**. Le relire par la
partie au moment de la lecture ferait changer le passé d'une campagne
terminée si sa version de règles bougeait après coup. Testé sur le **prompt
assemblé**, pas sur la requête : c'est ce que le MJ lit qui compte.

Le second jeu des tests (`Tests\Support\SystemeAutreMonde`) reprend tout le
comportement de la Terre du Milieu et n'en change que l'identité. Ce n'est pas
de la paresse : ce qu'on teste avec lui, c'est que le moteur **sépare** deux
jeux, pas qu'il sache en jouer un second. Lui donner des règles différentes
ferait échouer ces tests pour des raisons sans rapport avec ce qu'ils
vérifient.

*Critère de la phase A tenu :* `make check` vert, **712 tests**.

---

## Phase B : la base de connaissance à l'échelle

1 538 entrées, contre 23 sections aujourd'hui. Le sujet n'est pas le volume,
c'est le **coût des allers-retours** : `jdr.prompt.allers_retours_estimes` vaut
4, et chacun relit tout le préfixe en cache.

- [x] **B1. Modèle d'entrée.** *(fait le 3 décembre 2026)* `rule_sections` gagne `categorie`, `cle`,
      `nom_fr`, `nom_en`, et garde son index FULLTEXT. Une entrée = un sort, un
      monstre, un objet, pas un chapitre : rendre 10 000 tokens pour une
      question sur Boule de feu est un gâchis pur.
      *Critère :* 1 538 entrées importées, adressables par `categorie` + `cle`.

- [x] **B2. Import du pack, atomique.** *(fait le 3 décembre 2026)* Un lot (archive ou téléversement
      multiple) produit **une** version de ruleset, en une transaction. Si
      chaque fichier s'importait pour son compte, une partie épinglée verrait
      les races de la v3 et les sorts de la v2.
      Le pack porte deux choses distinctes : le Markdown, que le MJ **lit**, et
      `08_donnees_json/fr-FR/`, que le serveur **calcule**. Les deux entrent.
      *Critère :* deux imports successifs donnent deux versions, et une partie
      épinglée sur la première ne voit rien changer.
      *Dépend de B1.*

- [x] **B3. Outils de lecture.** *(fait le 3 décembre 2026)* `consulter_entree(cles[])` adressable par clé
      exacte et **multi-clés en un seul appel** ; `lister(categorie, filtre)`.
      `consulter_regle` reste en secours FULLTEXT : le booléen de MySQL en
      français, sans lemmatisation, suffisait à 23 sections mais tiendra mal à
      1 538.
      *Critère :* une question « Boule de feu plus état à terre » coûte **un**
      aller-retour, pas deux.
      *Dépend de B1.*

- [x] **B4. Index résident et prompt condensé.** *(fait le 3 décembre 2026)* Le `core_prompt` D&D vient de
      `00_MJ_LIRE_EN_PREMIER.md` (29 776 caractères, soit environ 7 500 tokens,
      contre 2 400 aujourd'hui). Retirer ce qui fait doublon avec le bloc
      système existant et le « comment chercher » qui décrit des chemins de
      fichiers qu'on n'utilisera pas. Cible : 5 000 à 6 000 tokens résidents,
      tout l'aide-mémoire conservé. Ajouter la grammaire d'adressage : sans
      carte, le MJ cherche à l'aveugle, et une recherche ratée coûte le même
      préfixe qu'une réussie.
      *Critère :* `core_prompt_tokens` mesuré, et aucune recherche à l'aveugle
      sur une séance d'essai.
      *Dépend de B3.*

- [x] **B5. Ce que le groupe possède ne se consulte pas.** *(fait le 3 décembre 2026)* Les sorts préparés,
      les aptitudes de classe et l'équipement des PJ sont recopiés dans la fiche
      à la montée de niveau et vivent dans le bloc 3 du prompt. C'est le levier
      principal : 90 % des consultations en jeu portent sur ce que la table
      possède déjà, et ces données sont stables sur toute une séance, donc
      cachables.
      *Critère :* un combat d'essai sans aucune consultation d'une aptitude de
      PJ.
      *Dépend de B1 et C1.*

### Ce que la phase B a donné, et ce qu'elle a coûté

**B1 et B2 — 1 538 entrées, mesurées.** Une entrée est une chose, pas un
chapitre, et le tableau le dit mieux qu'un argument :

| Catégorie | Entrées | Tokens moyens |
|---|---|---|
| Objet magique | 362 | 439 |
| Monstre | 334 | 811 |
| Sort | 319 | 602 |
| Aptitude de classe | 176 | 278 |
| Équipement | 116 | 124 |
| Arme | 37 | 112 |
| Règle | 36 | 3 380 |

Entrée moyenne : **581 tokens**. Le chapitre des sorts, lui, en pèse
191 960 : c'est ce qu'une consultation coûtait sous l'ancien modèle.

**Trois formes d'extraction, et c'est tout le travail du lot.** Une entrée
seule dans son fichier (un sort, un monstre), une entrée sous son titre (un
état, une aptitude), une entrée sur une ligne de tableau (une arme, un objet
du commerce). Une ligne de tableau est rendue **avec son en-tête**, sinon
« 2 po | 1d4 perforant | 1 | Finesse, Légère » ne dit pas de quoi il parle.

**Une entrée s'arrête où commence sa voisine.** Sans cette règle, « Barbare »
avalait les dix-sept aptitudes de barbare, qui sont déjà des entrées à part :
une consultation de classe coûtait 9 541 tokens au lieu de 2 243.

**Les clés sont devinables, et c'est un choix de coût.** `fireball`,
`blinded`, `goblin`, `barbarian` — le nom anglais du SRD, parce que c'est lui
qui ne bouge pas : une traduction revue au prochain import changerait toutes
les clés françaises et les parties épinglées ne s'y retrouveraient plus. Le
numéro de fichier est retiré (`06_etats_conditions` → rien), pour qu'une
renumérotation du pack ne déplace pas quinze états. Seules les 22 vraies
collisions sont qualifiées : `barbarian-unarmored-defense` et
`monk-unarmored-defense`.

**Le Markdown et le JSON entrent sur la MÊME ligne** (`donnees`), et pas dans
deux tables : deux tables feraient deux identités pour une seule chose, et
rien ne garantirait qu'elles viennent du même import. 1 495 entrées sur 1 538
portent leur forme calculable, ce dont la phase C aura besoin.

**L'archive est acceptée et vérifiée.** On ne téléverse pas mille fiches une
par une. Un ZIP dont un chemin remonte (`../`) est refusé avant la moindre
extraction, et le dossier temporaire est effacé même quand l'import échoue.

**B3 — un aller-retour, pas deux.** `consulter_entree` prend **plusieurs**
adresses : « Boule de feu plus état à terre » tient en un appel. C'est le
critère du lot, et il est testé. `lister` rend des noms et des adresses,
jamais du texte : trois cents sorts font quelques milliers de tokens en noms
et plus de cent quatre-vingt mille en texte.

Un piège trouvé en route : `consulter_regle` déversait **tous** les titres
quand sa recherche échouait. Bonne idée à 23 sections, avalanche à 1 538, et
payée plein tarif pour une recherche qui avait déjà raté. Il rend désormais
la carte des catégories et le conseil d'employer `lister`.

Les deux outils servent **aussi** la Terre du Milieu. Les réserver au gros
pack aurait été une fausse économie : ce jeu n'avait, jusqu'ici, aucun moyen
de parcourir ses vingt-trois chapitres autrement qu'en ratant une recherche.

**B4 — 13 817 tokens ramenés à 7 020.** La cible annoncée était de 5 000 à
6 000, et elle reposait sur une estimation de 7 500 tokens pour la source :
la source en pesait 13 817, soit presque le double. Je n'ai pas tenu la
cible, et je ne l'ai pas forcée.

Ce qui est parti n'est **pas de la règle** : le sommaire des sept cents
fichiers du pack (5 250 tokens) et le mode d'emploi qui expliquait comment
les ouvrir, alors qu'ici les règles sont en base et s'adressent. La table
d'XP par facteur de puissance est passée derrière l'outil : on la consulte
une fois par rencontre, pas à chaque tour.

Tout le reste est resté, y compris les quinze états, les règles d'attaque et
les jets de sauvegarde contre la mort. La phase C laisse volontairement au MJ
l'économie d'action, le couvert et les attaques d'opportunité : ces règles-là
doivent être sous ses yeux, pas derrière un outil.

Mesuré au tarif d'Opus 5.5 (0,20 $ le million de tokens lus en cache) :
**7 020 tokens relus quatre fois par tour font 0,56 centime**, quand la
sortie d'un seul tour en coûte cinq à dix. La Terre du Milieu, à 4 473
tokens, en coûte 0,36. L'écart entre les deux jeux est de deux dixièmes de
centime par tour.

**Un faux pas, consigné parce qu'il peut se refaire :** le nettoyage
automatique des renvois de fichiers a emporté, en silence, deux étapes de la
création de personnage et la règle de montée de niveau. Une expression
régulière qui supprime des lignes doit être relue ligne à ligne, et elle l'a
été : les vingt coupes ont été listées et les trois mauvaises rétablies.

*Critère de B4 à moitié tenu :* le prompt est mesuré et gardé par un test.
« Aucune recherche à l'aveugle sur une séance d'essai » demande une vraie clé
et une vraie partie : à vérifier en même temps que le reste de la liste
« Ce qui reste à vérifier avec une vraie clé ».

---

**Fin de la phase B : D&D n'est pas encore jouable.** Les règles sont en base,
consultables, versionnées et épinglables, et l'hôte peut choisir le jeu. Mais
il n'y a ni fiche ni combat : c'est la phase C.

---

## Phase C : le moteur D&D 5e

La ligne retenue : **tout ce qui se compte est tenu par le serveur, tout ce qui
se place est tranché par le MJ.** Les données structurées rendent la première
moitié peu coûteuse ; c'est de la donnée, pas du code.

- [x] **C1. Schéma de fiche.** *(fait le 3 décembre 2026)* Caractéristiques et modificateurs, bonus de
      maîtrise, CA, PV et PV temporaires, dés de vie, maîtrises de compétences
      et de jets de sauvegarde, états en cours, concentration, emplacements de
      sorts. Validation serveur, comme pour la Terre du Milieu.
- [x] **C2. Création de personnage.** *(fait le 3 décembre 2026)* Race, classe, historique, caractéristiques.
      Les tables viennent de `Races.json`, `Classes.json`, `Backgrounds.json`,
      `Levels.json`. Décider la méthode de tirage (4d6 dont on retire le moindre,
      tableau standard, achat de points) : les règles de la Terre du Milieu
      n'admettent aucune relance, D&D en admet plusieurs.
- [x] **C3. Dés.** *(fait le 3 décembre 2026)* `DiceRoller` ne connaît que `1d20+3` : étendre à
      `2d20kh1` / `kl1` (avantage et désavantage) et `4d6dl1`. L'avantage est
      exactement le calcul qu'on ne doit pas laisser au MJ.
- [x] **C4. Combat.** *(fait le 3 décembre 2026)* Initiative, CA, PV des ennemis, les 15 états avec leur
      durée en rounds, concentration perdue sur dégâts. Le bloc `combat` de
      `cloturer_tour` existe déjà et sert de point d'accroche.
- [x] **C5. Sorts et repos.** *(fait le 3 décembre 2026)* Emplacements par classe et par niveau
      (`Levels.json` porte la table complète), repos court et long.
- [x] **C6. `cloturer_tour` et application.** *(fait le 3 décembre 2026)* Le schéma d'outil est par système :
      `ombre_lumiere`, `talents_ajoutes` et `langues_etudiees` disparaissent,
      les emplacements, états et repos apparaissent. C'est sans coût : les
      définitions d'outils sont le bloc 1 du préfixe en cache.
- [x] **C7. Montée de niveau.** *(fait le 3 décembre 2026)* XP ou paliers, aptitudes octroyées par niveau.

### Ce que la phase C a donné

**Les deux décisions ouvertes sont tranchées** (3 décembre 2026) :
caractéristiques en **4d6 dont on retire le moindre**, et montée de niveau
**aux paliers décidés par le MJ**, sans expérience comptée.

**La frontière du code et de la base**, parce qu'elle a demandé un arbitrage
et qu'elle gouverne tout le reste. Dans le code vit la **grammaire** du jeu :
la formule du modificateur, le bonus de maîtrise par niveau, les paliers, les
quinze états, les neuf races, les douze classes. En base vit le **contenu** :
les sorts, les monstres, les aptitudes, versionnés et épinglés.

Ces tables sont donc **recopiées**, et une copie qui dérive est un mensonge.
D'où `TablesAccordeesAuPackTest`, qui lit `08_donnees_json/fr-FR/` et vérifie
chaque ligne : les neuf races et leurs bonus, les quatre sous-races, les douze
dés de vie et leurs sauvegardes, les dix-huit compétences et la caractéristique
de chacune, les quinze états, et jusqu'aux libellés accentués. C'est la même
discipline que les citations du glossaire de la Terre du Milieu.

**Et il a servi tout de suite** : j'avais écrit « supercherie », le document dit
« Tromperie ». Le test l'a refusé.

**C3 — l'avantage.** `2d20kh1`, `2d20kl1`, `4d6dl1`. Les dés **écartés sont
conservés et affichés** : un « 14 » sorti de 4d6 ne se vérifie pas sans voir
les quatre dés, et les règles imposent de montrer le dé. Un 20 naturel obtenu
AVEC avantage reste un critique — c'est le dé gardé qui décide, et rien ne
serait plus faux que de le refuser.

Les **conventions de dés sont passées au contrat** : la Terre du Milieu compte
20 facile et 35 héroïque, D&D 10 facile et 25 très difficile. Les laisser dans
l'outil faisait annoncer au MJ de D&D des difficultés trois fois trop hautes,
et il les annonce AVANT le jet : l'erreur aurait été invisible et jouée.

**C4 à C7 — la différence à ne jamais transposer.** En Terre du Milieu, 0 PV
**tue**. En D&D, 0 PV rend **inconscient**, et la mort vient de trois
sauvegardes ratées ou de six niveaux d'épuisement. Reprendre la règle de
Tolkien ici aurait tué un personnage sur deux à son premier combat.

Le serveur compte : les emplacements dépensés, les dés de vie, le repos long
(tous les PV, tous les emplacements, la moitié des dés, un niveau
d'épuisement en moins), les points de vie gagnés à la montée. Un **saut de
plusieurs niveaux est refusé** : c'est presque toujours une faute de frappe, et
le laisser passer doublerait les PV d'une table sans que personne l'ait voulu.

Un piège attrapé en route : un repos long suivi d'un sort dans le **même** tour
doit décompter sur les emplacements rendus, pas sur l'ancien compte. Sinon le
personnage finissait avec plus d'emplacements qu'il n'en a.

**D1 et D2 — vérifié à l'écran.** Fiche et création ouvertes dans un
navigateur, zéro erreur de console : barres de PV et d'emplacements,
compétences maîtrisées en tête, sauvegardes, dés de vie, et les vingt-quatre
dés du tirage avec l'écarté barré. Les libellés accentués viennent du serveur,
qui les tient du document : la page n'en garde pas de copie.

*Critère de la phase :* un combat complet se résout sans que le MJ calcule un
seul modificateur. Les calculs sont tous côté serveur et testés ; **le combat
joué pour de vrai demande une clé**, comme le reste de la liste de vérification.

---

**Volontairement laissé au MJ**, et il faut l'assumer : économie d'action
stricte (action / action bonus / réaction), positionnement et portées en
mètres, couvert, attaques d'opportunité, harmonisation. Ces règles demandent une
grille tactique que le site n'a pas et dont il n'a pas besoin.

*Critère de la phase :* un combat complet se résout sans que le MJ calcule un
seul modificateur.

---

## Phase D : l'habillage

- [x] **D1. Fiche D&D à l'écran** *(fait le 3 décembre 2026)*, par-dessus les primitives de A4.
- [x] **D2. Glossaire et infobulles.** *(fait le 3 décembre 2026)* Même règle que pour la Terre du Milieu :
      des **citations littérales** du pack, avec leur source, et un test qui lit
      le document pour vérifier chaque fragment. Une glose approximative serait
      une réinterprétation qui ne dit pas son nom.
- [x] **D3. Filament.** *(fait le 3 décembre 2026)* Les douze ressources existantes acceptent un second
      système sans rien changer ; seul l'import de règles gagne le choix.

---

## Les trois derniers points, tranchés le 3 décembre 2026

### B5 — ce que la table possède ne se consulte plus

Le critère exigeait que le MJ ait le texte **sans appeler quoi que ce soit** :
un `consulter_fiche` reste un aller-retour. Les aptitudes et les sorts du
groupe sont donc résolus en texte et posés dans le **bloc système**, celui
qui est mis en cache.

Dans le bloc système, et pas dans la mémoire : c'est le bloc le plus
**stable** du prompt. Ce que le groupe possède ne change qu'à une montée de
niveau ou un repos long, quand les résumés changent à chaque compactage. Le
ranger plus bas ferait sauter le cache chaque fois que l'un des deux bouge.
Une montée de niveau fait donc sauter le préfixe entier — une fois, entre
deux séances, et `ai_calls.prompt_version` le montre.

Le système rend des **adresses**, le moteur les résout : une implémentation
ne lit toujours pas la base, et reste testable sans migration. La Terre du
Milieu n'en rend aucune, et c'est juste : ses talents tiennent en un mot, la
fiche les porte déjà, et les recopier ne serait que du bruit dans un préfixe
déjà payé.

**Un défaut ancien trouvé en route :** `blocSystemePublic` et `blocSysteme`
écrivaient le même préfixe DEUX FOIS, chacun de son côté. Le cache se pose
sur un préfixe : deux textes qui divergent d'un caractère ne partagent plus
rien, et l'ouverture de scène aurait fini par perdre le cache des tours sans
que rien ne le signale. Ils passent désormais par un seul `prefixeCommun()`.

### D3 — l'administration, et ce qu'elle détruisait

Le danger n'était pas qu'elle refuse une fiche de D&D : c'est qu'elle
l'**accepte** en lui appliquant les formules de Tolkien. Deux défauts, et le
second était bien pire que le premier.

1. `EditCharacter` recalculait « PV max = 10 + Endurance » et « Défense =
   12 + Dextérité ». Une fiche de D&D n'a pas d'Endurance : un guerrier de
   niveau 5 retombait à dix points de vie, puis était **tué**, parce qu'en
   Terre du Milieu zéro point de vie tue. La correction passe maintenant par
   la normalisation du système, et le statut par `destinImpose`.
2. Le formulaire ne porte **que les champs qu'il affiche** : tout le reste
   de la fiche était effacé à l'enregistrement. Invisible en Terre du Milieu,
   dont le formulaire couvre toute la fiche ; destructeur partout ailleurs,
   où le dé de vie, les maîtrises, les sorts et les aptitudes disparaissaient
   en silence à la première correction de nom. La saisie est désormais
   **fusionnée** sur la fiche existante.

Ce défaut-là existait avant ce chantier. Il ne s'était simplement jamais vu,
faute d'un second jeu pour le révéler.

Les champs propres à la Terre du Milieu (peuple, origine, rôle, Défense,
argent en pièces d'argent) ne s'affichent plus que pour elle : les montrer
vides sur un nain guerrier ferait croire à une fiche incomplète. Et la table
des règles montre désormais le **moteur** de chaque version, en rouge quand
il n'est pas installé — une version dont le moteur manque est injouable, et
ça doit se voir d'un coup d'œil.

### Le critère de la phase C, aussi loin que le code peut aller

« Un combat complet se résout sans que le MJ calcule un seul modificateur. »

J'avais dit qu'il fallait une vraie clé. C'était vrai pour une moitié
seulement. `CombatDnd5eTest` parcourt le **vrai moteur** — le job de
résolution, le constructeur de contexte, l'applicateur de clôture, la fiche
écrite en base — avec un MJ qui ne déclare que des **faits** : « il lance ce
dé », « elle tombe à zéro », « il dépense un emplacement », « ils se
reposent ». Le test vérifie que le serveur fait tout le reste : le dé gardé
sur un avantage, les emplacements décomptés, l'inconscience au lieu de la
mort, la mort à la troisième sauvegarde, le repos long qui rend tout.

Et il vérifie la dernière pièce : au moment où le MJ décide, ses sorts sont
**déjà dans son prompt**, en entier, sans qu'un seul outil ait été appelé.

**Ce qui reste hors de portée d'un test, et le restera :** que le vrai modèle
se comporte comme le faux. Cela demande une clé, et rien d'autre ne le dira.

---

## Dette du 3 décembre : le moteur parlait encore Tolkien

La phase A a déplacé les neuf appelants qu'elle visait. Sept autres endroits
du moteur portaient du vocabulaire de la Terre du Milieu, et ils n'étaient
dans la liste d'aucun lot. **Rien ne cassait** : les prompts restaient
cohérents en apparence et faux au fond, ce qui est exactement ce qu'une
suite de tests ne voit pas.

Mesuré sur un vrai prompt de création D&D, avant correction : « peuple » 5
fois, « race » 0, « Terre du Milieu » 1. Le MJ recevait la consigne de bâtir
un personnage de Tolkien, avec un schéma de sortie qui réclamait une race et
une classe. Il répondait à la question qu'on lui posait. Après : « peuple »
0, « race » 10, « classe » 12.

| Où | Ce qui fuyait | Conséquence |
|---|---|---|
| `SheetPromptBuilder` | toute la consigne de création | **la création D&D ne marchait pas** |
| `ToolRegistry` | `argent_pa` dans le schéma générique | le MJ ne pouvait pas noter l'argent d'une table D&D |
| `TurnOutcomeApplier` | `argent_pa` appliqué par le moteur | idem, côté écriture |
| `TurnOutcomeApplier` | le texte par défaut de Chronique annonçait un « rôle » | « aventurier » pour tout autre jeu |
| `ScenePromptBuilder` | les PJ décrits par peuple et origine | le MJ ouvrait sa scène sur des inconnus |
| `ConclusionPromptBuilder` | même description | un personnage sans race ni classe dans son propre épilogue |
| `ConclurePartieJob` | `people`, `era`, `rank` de la Chronique | trois colonnes vides, et la Chronique est ce qui doit faire reconnaître un personnage d'une partie à l'autre |
| `CharacterController` | le refus attaché au champ `age` | **invisible** : le formulaire D&D n'a pas ce champ, le joueur voyait son envoi refusé sans explication |
| `ContextBuilder` | la ligne d'état de repli en PV / XP / pa | « 0 pa » et aucune classe d'armure |

Quatre méthodes ont été ajoutées au contrat pour les fermer :
`consignesDeCreation()`, `briefDeCreation()`, `presentation()` et
`identiteDeChronique()`. Et `refusDeCreation()` rend désormais le **champ**
avec la phrase.

**La leçon, et elle vaut pour la suite :** chercher les appelants d'une
classe ne suffit pas. Ce qui fuyait ici n'appelait rien — c'étaient des
*mots*, écrits dans des gabarits de prompt. `CloisonnementDuMoteurTest` les
compte désormais, et c'est le seul test de ce dépôt qui vérifie une absence.

---

## Ce qui reste à décider

1. **Le pack est-il suivi par git ?** 11 Mo, et le fruit d'une nuit de
   traduction. Non suivi, un `git clean -fd` l'efface. Suivi, le dépôt grossit
   d'autant. Mon avis : le suivre, parce que c'est une source, pas un artefact.
2. **La méthode de tirage des caractéristiques** (lot C2). Elle change ce que
   le joueur vit à la création, pas seulement le code.
3. **Les PJ montent-ils de niveau à l'XP ou aux paliers ?** (lot C7). L'XP
   demande que le serveur compte les rencontres ; les paliers demandent que le
   MJ décide, et se branchent sur `cloturer_tour` presque sans code.
