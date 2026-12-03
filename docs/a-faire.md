# À faire — relevé du tour complet du 3 décembre 2026

Ce fichier est le compte rendu du tour de bout en bout joué ce jour en
local, **avec la vraie clé Anthropic** : deux parties réelles (une par jeu),
de l'invitation à l'épilogue. Coût total du tour : **0,85 $ en 9 appels**,
visibles dans `ai_calls`.

## Ce qui a été vérifié en réel, et qui marche

| Parcours | Constat |
|---|---|
| Création de partie, choix du jeu | les deux jeux proposés, version épinglée annoncée |
| Invitation → inscription → salle | lien suivi par un inconnu, compte créé, à la table |
| Création de fiche Terre du Milieu ×2 | la 2e fiche **relit le cache** de la 1re : 0,070 $ → 0,030 $ |
| Création de fiche D&D | permutation exacte des dés, bonus de race serveur, PV 13 = 10+3, CA calculée ; le MJ **signale** que « soldat des mines » n'existe pas dans le SRD et propose des alternatives |
| Scène d'ouverture, tours, Reverb | la narration arrive **en direct** chez l'autre joueur, sans recharger |
| Jets serveur | TdM : `1d20+18` (Dext 15 + talent Cuisine +3). D&D : **DD 15 / DD 12**, l'échelle du bon jeu |
| Journal auto | 5 PNJ, 1 lieu, 2 quêtes tirées des motivations des joueurs |
| Date de jeu | « Octobre 3015, Bree · soir · forte pluie » tenue par le serveur |
| Fiche D&D au panneau | 18 compétences, sauvegardes, dés de vie, aptitudes, CA |
| Voix | `voix-essai` rend un WAV de 276 ko (Piper), repli propre sans clé OpenAI |
| Fin de partie D&D | épilogue réel, statut `terminee`, **Chronique : systeme=dnd5e, Nain, Guerrier** |
| Admin | colonne « Jeu » sur les règles, bouton « Importer un pack », édition d'une fiche D&D sans destruction |
| Cache | 59 % de lecture dès le 2e tour ; bascule 5m/1h saine (5m ici car rythme de test) |

Les deux parties d'essai (`la-veillee-de-bree`, `la-crypte-de-pierregarde-2`)
restent en base locale : elles servent de matière de démonstration.

## Tâches, par ordre d'importance

### 1. Déployer (bloquant pour jouer en vrai)
- [ ] Pousser, puis sur le VPS : `migrate`, **redémarrer queue et scheduler**
      (processus longs, code chargé au démarrage), `make prod-build` si les
      `VITE_` ou le domaine ont bougé.
- [ ] Importer le pack D&D en production :
      `php artisan regles:importer-pack docs/regles-dnd5e --slug=dnd5e-srd
      --label="Donjons & Dragons 5e (SRD 5.1 FR)" --systeme=dnd5e
      --core-prompt=database/data/core-prompt-dnd5e-srd.md --brouillon`,
      puis publier depuis l'administration quand on veut l'ouvrir aux tables.
- [ ] Nettoyer le `.env` de production : les trois `VOIX_GEMINI_*` sont
      mortes (moteur retiré le 2 décembre), et `VOIX_MOTEUR` est absent.

### 2. Lot 0 — les trois signalements de production
- [ ] **0.1 voix en 500** : non reproduit en local (vérifié navigateur :
      200, WAV). Piste restante : `.env` prod incomplet ci-dessus. À
      re-tester après nettoyage, avec le message exact si ça persiste.
- [x] **0.2 invitation** *(traité le 3 décembre)* : la policy limitait déjà
      la fabrication au brouillon ; ce qui mentait, c'étaient les liens déjà
      distribués, affichés « Valides » après le lancement alors qu'ils ne
      pouvaient plus admettre personne. L'ouverture de la scène les
      **révoque** désormais (`OuvrirSceneJob`), la mise en place le dit
      (« les liens déjà envoyés cessent de fonctionner »), et c'est testé.
- [ ] **0.3 création de compte admin** : rien dans les journaux, deux
      comptes sains, le chemin passe en test et en navigateur. Il faut le
      message exact observé pour avancer.
- [x] **0.4 récap invisible** *(constaté pendant le tour du 3 décembre,
      traité le jour même)* : le récapitulatif demandé en pleine partie est
      écrit par un job, bien après que la page a répondu ; celui qui avait
      payé l'appel ne voyait rien avant de recharger. Un événement Reverb
      (`RecapPret`) prévient désormais toute la table à l'atterrissage, et
      c'est testé.

### 3. Affûter le MJ D&D (prompt, pas code)
- [x] *(traité le 3 décembre, par le code et non par le prompt)* :
      `lancer_des` **compose désormais les jets depuis la fiche**. Le MJ
      nomme la compétence, la sauvegarde ou la caractéristique, le serveur
      lit la fiche : maîtrise et expertise chez D&D, valeur + talent + malus
      de blessure grave et de surcharge en Terre du Milieu, avantage et
      désavantage posés par le serveur. Le détail du calcul est affiché aux
      joueurs avec le jet (« Discrétion +4 : DEX +2, maîtrise +2,
      désavantage »), parce qu'un modificateur sorti du serveur se vérifie
      comme un dé. Une compétence inventée ou un nom de personnage mal
      orthographié sont REFUSÉS au lieu de retomber sur un dé nu.
      À observer en vraie séance : que le MJ emprunte bien ce chemin.

### 4. À observer sur une vraie séance (critères non mesurables en test)
- [ ] B4 : « aucune recherche à l'aveugle » du MJ D&D sur une séance
      longue ; surveiller `consulter_entree` introuvables dans les logs.
- [ ] Taux de cache > 60 % sur une séance entière (59 % mesuré dès le
      2e tour, la cible sera dépassée en régime réel).
- [ ] Le récapitulatif en pleine partie (bouton hôte) : couvert par la
      suite de tests, pas encore déclenché en réel.
- [ ] Infobulles du glossaire D&D : servies (testées côté serveur), pas
      encore survolées en navigateur.

### 5. Confort, non bloquant
- [ ] `resources/js/Systemes/terre-du-milieu/CreationDePersonnage.vue` :
      965 lignes héritées du déménagement ; des sous-composants la
      rendraient plus lisible. Aucun changement de comportement attendu.
- [ ] Le catalogue de voix de l'essai (`?voix=`) n'est validé que contre le
      moteur actif ; si un jour deux moteurs coexistent par partie, revoir
      `VoixController::voixDemandee`.

## Repères mesurés (vraie clé, 3 décembre)

| Appel | Cache lu | Cache écrit | Sortie | Coût |
|---|---|---|---|---|
| Fiche TdM n°1 | 0 | 6 597 | 1 783 | 0,070 $ |
| Fiche TdM n°2 | 6 597 | 0 | 1 385 | 0,030 $ |
| Scène TdM | 0 | 5 585 | 2 610 | 0,082 $ |
| Tour 1 TdM | 0 | 12 522 | 742 | 0,083 $ |
| Tour 2 TdM (3 jets) | 29 008 | 14 504 | 3 355 | 0,211 $ |
| Fiche D&D | 0 | 10 358 | 1 891 | 0,091 $ |
| Scène D&D | 0 | 9 981 | 1 601 | 0,083 $ |
| Tour 1 D&D (2 jets) | 17 771 | 17 771 | 1 596 | 0,136 $ |
| Épilogue D&D | 0 | 9 703 | 509 | 0,059 $ |

La sortie reste le premier poste, comme prévu ; les allers-retours d'outils
relisent le préfixe dans le MÊME tour (tour 1 D&D : écrit 17 771 puis relu
17 771), ce que `jdr.prompt.allers_retours_estimes` modélise.
