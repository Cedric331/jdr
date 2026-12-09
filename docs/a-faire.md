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
- [x] **Fait** : la production tourne sur `0ee6199`, et une séance de trois
      heures y a été jouée dans la nuit du 3 au 4 décembre.
- [x] **Pack D&D importé et publié en production** *(vérifié le 5 décembre)* :
      `dnd5e-srd` v1 et `terre-du-milieu` v1 y sont tous deux publiés.
- [x] **`.env` de production nettoyé** *(5 décembre)* : `GEMINI_API_KEY` et
      les deux `VOIX_GEMINI_*` retirés, sauvegarde dans
      `.env.avant-menage-gemini`. Pris en compte au déploiement du même
      jour, vérifié en production : plus aucune clé Gemini dans la
      configuration. `VOIX_OPENAI_DEFAUT` n'étant pas dans le `.env`, la
      nouvelle voix par défaut (`cedar`) s'applique d'elle-même.

### 2. Lot 0 — les trois signalements de production
- [x] **0.1 voix en 500** *(expliqué le 5 décembre)* : ce n'était pas le
      `.env`. Le service `tts` répondait, mais trop lentement : 26 s mesurées
      pour une narration ordinaire avec `tom`, contre un délai fixé à 30 s,
      sur une machine à **seize** cœurs quand le VPS en a bien moins. Le
      journal de production ne montre que des cURL 28. Corrigé des deux
      côtés : synthèse des phrases en parallèle, et délai proportionné au
      texte.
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
*Mesuré sur la séance du 3 au 4 décembre, 29 narrations, trois heures.*

- [x] **Taux de cache : 78,9 %** de l'entrée servie depuis le cache
      (2 302 704 lus, 471 527 d'entrée neuve, 144 914 écrits). La cible de
      60 % est largement dépassée en régime réel, comme prévu.
- [ ] B4 : indécidable en l'état. Le niveau de journalisation de production
      ne garde ni `INFO` ni `DEBUG`, donc une consultation infructueuse ne
      laisse aucune trace. À instrumenter si on veut vraiment le savoir :
      un `warning` sur `consulter_entree` introuvable suffirait.
- [ ] Le récapitulatif en pleine partie (bouton hôte) : toujours pas
      déclenché en réel.
- [ ] Infobulles du glossaire D&D : servies (testées côté serveur), pas
      encore survolées en navigateur.

### 4 bis. Ce que la séance a révélé, et qui n'était pas prévu

- [x] **La file reprenait un tour encore en cours** *(corrigé le
      5 décembre)*. `retry_after` valait 90 secondes quand une narration
      d'Opus en prend 60 à 85 : deux tours sur vingt-neuf ont été repris à
      la quatre-vingt-dixième seconde, pendant que l'appel était en vol. La
      reprise échouait aussitôt, rendait le verrou, et annonçait « Le MJ n'a
      pas pu répondre » **quinze secondes avant que la narration n'arrive**.
      C'est le garde-fou central du projet qui sautait : un tour payé une
      seule fois. La création de fiche, qui n'a pas `$tries = 1`, pouvait
      elle être payée trois fois.
- [ ] **La sortie moyenne est de 4 123 tokens par narration**, pour un coût
      de 5,41 $ de narration sur 6,12 $ de séance. C'est conforme au modèle
      (la sortie fait 60 à 80 % du prix d'un tour), mais c'est beaucoup, et
      `longueur_narration` est à `long`. À reconsidérer après la séance
      suivante, maintenant que le MJ a interdiction de suggérer et de jouer
      à la place : les deux produisaient du texte.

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

## À décider puis à construire — relevé du 6 décembre 2026

État des lieux fait avec Cédric après la refonte du Seuil : le cœur du jeu
est complet, ces deux familles attendent leur heure. Les obligations du
site public (courrier sortant, pages légales, og:image) et le confort
(réglages par compte, page Chronique, mobile) ont été traités le jour même.

### Décisions produit (famille 2), à l'arbitrage de Cédric

- [ ] **Le salon, et les parties publiques ou privées.** Demandé le
      6 décembre, « pas de suite » : un champ de visibilité sur
      `campaigns` (privée par défaut), une page de salon listant les
      parties publiques en recrutement, un chemin « rejoindre » sans
      invitation avec les mêmes gardes (brouillon seulement, quota).
      À articuler avec la décision commerciale ci-dessous : des inconnus
      à une table posent la question de qui paie les appels du MJ.
- [ ] **La direction commerciale.** Abonnement, crédits, ou clé API par
      hôte : structurant pour tout le reste (quotas, salon, voix payante
      par table). La couture est prévue côté voix (`VoixDeLaPartie`) et le
      registre des modèles est déjà pilotable par l'administration.
- [x] **La vérification d'email à l'inscription publique.** *(Branchée le
      9 décembre 2026, dans le lot de conformité.)* La porte publique ne
      vérifie plus d'office : `User` déclare `MustVerifyEmail`, le lien
      part à la création et au changement d'adresse, aucune route ne porte
      le middleware `verified` (le compte joue sans attendre, la bannière
      du profil rappelle). L'invitation garde son privilège : vérifiée
      d'office, le lien est arrivé à cette adresse. PRÉREQUIS de
      production : un transport SMTP réel (docs/deploiement.md § 8 bis),
      sinon le lien de confirmation s'écrit dans le journal.

### À trancher : la suppression de compte en pleine partie

Relevé le 6 décembre, comportement ACTUEL mesuré sur les clés étrangères :

- **Hôte** : `campaigns.owner_id` est en cascade, la table ENTIÈRE
  disparaît pour tous les joueurs, sans prévenir personne.
- **Joueur** : son membre et ses attentes de tour disparaissent (le tour
  peut se résoudre), mais son PJ reste un VIVANT FANTÔME (`user_id` à
  null) : le MJ continue de recevoir sa ligne d'état et d'attendre ses
  actions pour toujours. Ses messages restent, anonymisés.
- Les textes mentent deux fois : la modale du compte et la page de
  confidentialité annoncent que « personnages et messages disparaissent »,
  ce qui n'est vrai ni pour l'un ni pour l'autre.

Politique ARBITRÉE par Cédric puis construite le jour même
(`HospitaliteService`, testée) :

- [x] **Joueur non hôte** : son PJ devient un PNJ VIVANT que le MJ mène
      (précision de Cédric : un personnage au fond d'un gouffre ne
      s'évapore pas), sa ligne d'état arrive marquée « tu le mènes », il
      ne retient plus la fin de partie et n'entre plus à la Chronique. Un
      message système prévient la table, les messages publics restent
      anonymisés. Rien ne bouge dans une partie terminée.
- [x] **Hôte** : pas de blocage. Il peut CONFIER la table à un autre
      joueur à tout moment (réglages de la partie, « Hospitalité ») ; et
      s'il supprime son compte, la table passe à un joueur AU HASARD, qui
      pourra la confier à son tour. Une table sans personne d'autre part
      avec le compte. Être hôte perdra de l'importance plus tard, c'est
      l'arrangement d'attente.
- [x] Modale de suppression et page de confidentialité alignées.

### Exploitation IA (famille 3), après de vraies séances

- [ ] **Confronter `ai_prices` à la facture réelle** via
      `AnthropicCostReport` (demande `ANTHROPIC_ADMIN_KEY`). Le piège
      connu : les montants de l'API analytics sont en centimes.
- [ ] **Brancher l'API Batch pour le récapitulatif de séance.** Demandé en
      lot, payé plein tarif tant que le dépôt/relevé n'est pas construit ;
      le point de bascule est documenté dans `AnthropicSummaryProvider`.
- [ ] **Passer `jdr:diagnostic` après chaque séance réelle** : taux de
      cache, allers-retours estimés contre réels, répartition de la
      sortie. C'est lui qui désigne le levier suivant.
- [ ] **Durcir la non-fuite des messages privés si récidive** : aujourd'hui
      `GardeDuSecret` coupe la redite mot pour mot, la paraphrase reste
      tenue par la consigne seule.
- [x] **`longueur_narration` : question fermée** *(7 décembre 2026)*. La
      mesure est tombée avant la séance, sur 509 narrations : le récit
      pèse **13 % de la sortie** sur Opus 5.5 et Sonnet 5.5, 4,6 % sur
      Haiku 5.5 ; la **réflexion facturée et jamais rendue** en pèse 74 à
      91 %. Raccourcir le récit d'un tiers économiserait deux à trois
      pour cent d'un tour en rognant ce que la table vient chercher. On
      n'y touche pas, et on ne rouvre pas. Le levier est la réflexion
      (`ai_models.effort`, déjà à medium sur Haiku 5.5) et la taille des
      formulaires de clôture (déjà allégés sur les petits modèles).
- [x] **La liste des « petits bugs » de Cédric**, arrivée et traitée le
      9 décembre 2026 : voir la section dédiée plus bas.

## La mise en conformité du 9 décembre 2026, construite le jour même

Demandée par Cédric en préalable à l'offre payante : « RGPD, AI Act, et
le formulaire d'inscription ». Le lot construit (lot A, tout ce qui ne
dépend pas de l'offre) :

- [x] **CGU** (`/conditions-generales`), liées depuis l'accueil, le Seuil
      et, nouveauté, un pied de page du gabarit connecté : les pages
      légales étaient invisibles une fois connecté.
- [x] **L'inscription fait accepter et le prouve** : case CGU +
      confidentialité, case « quinze ans ou plus » (l'âge du consentement
      numérique français), datées en base (`cgu_acceptees_at`,
      `age_minimum_declare_at`, jamais modifiées ensuite). Le formulaire
      reste minimal, décision actée : PAS d'adresse de facturation à
      l'inscription (minimisation, et Stripe la collectera au paiement le
      jour venu).
- [x] **Vérification d'email** branchée (voir l'entrée cochée plus haut).
- [x] **Transparence IA (art. 50 du règlement IA)** : « le MJ est une
      intelligence artificielle » se lit désormais à l'inscription, dans
      l'écran de première partie, en permanence dans l'en-tête de la
      salle (« MJ : IA », infobulle), dans le courriel d'invitation et
      sur l'accueil. Un invité pouvait jouer des heures sans le lire
      nulle part.
- [x] **Export du compte entier** (`ExportDeCompte`, onglet « Mes
      données » du profil, `GET /profil/export`) : l'export par partie
      restait cinq téléchargements pour cinq tables, sans l'identité.
- [x] **Anonymisation réelle à la suppression** : le nom du partant est
      retiré des messages SYSTÈME de ses tables (« X rejoint la table »),
      et les invitations portant son adresse partent avec lui. Les
      messages des joueurs restent anonymisés sans réécriture : c'est
      leur parole.
- [x] **Durées de conservation tenues par le code** : logs en rotation
      quotidienne 14 jours (`LOG_STACK=daily`), `jdr:purger-journaux`
      chaque nuit (détails d'erreur `ai_calls.error_payload` au-delà de
      30 jours, sessions expirées de la table `sessions`).
- [x] **Confidentialité enrichie** : bases légales, âge minimum, durées
      chiffrées, et transferts hors UE par **clauses contractuelles
      types**. Vérifié en ligne le 9 décembre : ni Anthropic ni OpenAI ne
      sont au Data Privacy Framework, contrairement à ce que beaucoup de
      résumés affirment ; écrire DPF aurait été faux.
- [x] **Registre des traitements** (art. 30) : `docs/registre-des-traitements.md`,
      à tenir à jour quand le code change (le fournisseur SMTP retenu
      doit s'y inscrire, § 5).

Ce qui attend l'offre payante (lot B, rien à coder aujourd'hui) : la fin
de l'anonymat LCEN des mentions légales (une activité professionnelle
affiche identité et SIREN, donc il faut une structure), des CGV
(rétractation du contenu numérique, médiateur de la consommation), la TVA
sur services électroniques (OSS, Stripe Tax), et Stripe au registre des
sous-traitants. Rien de la salle de jeu n'en dépend.

## L'économie des abonnés, construite le 9 décembre 2026 (lot B)

Décisions de Cédric le jour même : **seul Haiku est proposé aux abonnés**
(fin du « pas de limitation de modèle »), deux paliers calibrés pour
garder une marge jusqu'à 20 séances de 3 heures par mois, une boutique de
recharges. Le chiffrage arrêté vit en tête de `docs/offres.md`.

Ce qui est construit, tout derrière l'interrupteur Filament
**`economie_active`, éteint par défaut** (déployer ne change rien tant
qu'il est coupé) :

- [x] **La bourse à deux poches** (`users.jetons_mois` / `jetons_recharge`)
      avec grand livre (`jeton_mouvements`) : le mois se vide d'abord et
      expire au renouvellement, la recharge reste et passe en dernier.
      Chaque mouvement s'explique, référence Stripe comprise (idempotence
      des webhooks).
- [x] **Le prix au registre** (`ai_models.cout_jetons` : Haiku 1, Sonnet
      10, Opus 25) ; le débit vit dans `CostGuard::enregistrer()`, le seul
      endroit où un coût réel est connu, et seulement pour les gestes
      facturables (tour, fiche, ouverture, épilogue ; résumés offerts).
      Un échec ne se facture pas.
- [x] **Le refus à bourse vide** dans `CostGuard::trancher()`, avant
      l'appel ; le plafond mensuel GLOBAL ne s'applique pas aux tables
      facturées (il protège la dépense de l'exploitant, pas la leur).
      Avertissement en salle sous 20 % de la dotation, une fois par cycle.
- [x] **Haiku imposé** aux tables facturées (`Campaign::modelePour`,
      `jdr.economie.modele_abonnes`), repli sur le défaut du registre si
      l'identifiant est faux. Les tables d'un hôte **admin** gardent tout :
      registre, voix OpenAI, images. **Voix et images sont désormais
      réservées aux tables d'un hôte admin**, inconditionnellement.
- [x] **L'essai gratuit** : 30 tours à la création de compte, par les deux
      portes.
- [x] **La boutique** (`/boutique`) : deux abonnements (5 €/350,
      15 €/1 050), trois recharges (60 j/€), renoncement à la rétractation
      exigé côté serveur, Stripe Checkout via Cashier, webhooks qui
      créditent (`CrediterLaBourse`), portail Stripe pour factures et
      résiliation. Sans clé Stripe, la page s'affiche et ne vend pas.
- [x] **L'interface en tours, jamais en dollars** : pastille au registre,
      jauge dans les réglages de la partie. Les chiffres en dollars
      (dépense séance/partie/tour) sont **cachés aux tables facturées** :
      c'est notre coût de revient, les montrer afficherait la marge.
- [x] **Le légal commercial** : CGV (`/conditions-de-vente`, grille lue
      dans la MÊME config que la boutique), mentions légales
      professionnelles configurables (`JDR_EDITEUR_*`, l'anonymat LCEN
      reste tant que c'est vide), Stripe au registre des traitements et à
      la page de confidentialité.

### L'ouverture de la boutique, la liste de Cédric

Rien de tout cela n'est du code ; tout est un réglage :

1. Compte **Stripe** : deux produits d'abonnement (5 € et 15 €/mois, EUR)
   et trois produits de recharge (5/10/20 €), puis les six `price_...`
   dans le `.env` (`STRIPE_PRIX_*`), avec `STRIPE_KEY`, `STRIPE_SECRET`,
   et le webhook `https://<domaine>/stripe/webhook`
   (`STRIPE_WEBHOOK_SECRET`, événements `invoice.payment_succeeded` et
   `checkout.session.completed` au minimum).
2. **Identité professionnelle** : `JDR_EDITEUR_NOM/SIREN/ADRESSE`
   (micro-entreprise), et l'adhésion à un **médiateur de la consommation**
   (`JDR_MEDIATEUR_*`), obligatoire pour vendre à des particuliers.
3. **SMTP de production** branché (les reçus et les courriels de sécurité
   doivent partir).
4. Allumer **`economie_active`** dans Filament, et vérifier le taux URSSAF
   exact auprès d'un comptable (21,2 à 25 % selon le classement, quatre
   points qui pèsent plus que le taux de change).
5. Un **paiement d'essai** avec une clé de test Stripe, de bout en bout :
   abonnement, bourse créditée, tour débité, résiliation.

## La liste de Cédric du 9 décembre 2026, traitée le jour même

Quatorze points, tous construits ; les arbitrages pris en route :

- [x] **Épilogue avec indicateur** : `conclusion_requested_at` /
      `conclusion_error` (même motif que l'ouverture), « Le MJ rédige
      l'épilogue… » dans l'en-tête ET à la place du composeur, veille de
      3 s, borné à dix minutes (un worker tué net ne passe par aucun
      catch, une attente éternelle serait pire que rien).
- [x] **Chronique expliquée** : infobulles sur les deux boutons + un
      paragraphe qui dit qu'« Inscrire » publie pour toutes les tables et
      que « Garder » EFFACE, sans seconde chance.
- [x] **Corbeille masquée au registre** : onglet « Corbeille » qui
      n'existe que peuplé, les parties condamnées sortent de « Toutes ».
- [x] **Suppression solo en 1 h** : `Campaign::hoteSeulALaTable()` décide
      de l'échéance (1 h contre 7 jours), la purge passe à l'heure, les
      textes de la modale et du flash suivent. Les sept jours restent la
      règle dès qu'un autre joueur est à la table.
- [x] **Récap effaçable** : `DELETE /parties/{slug}/recap`, bouton
      « Effacer » de l'hôte sur le bandeau, gratuit.
- [x] **Météo systématique** : `temps.meteo` passe sous ENUM (les huit
      mots que la pendule sait dessiner : soleil, nuages, vent, brume,
      pluie, orage, neige, gel), description qui l'exige à chaque
      changement, et la règle 7 du bloc système la nomme : une narration
      qui parle du ciel doit remplir `temps.meteo`.
- [x] **Sorts muets refusés** : la garde des lignes muettes boucle aussi
      sur `sorts.mineurs`/`prepares` ; un sort sans entrée au pack revient
      au MJ (pas d'échappatoire note : la fiche n'affiche pas de note sur
      un sort), avec l'exemple dans le message (« Lueurs féeriques », pas
      « Feu féerique » ; « Murmure dissonant » est hors SRD). Le champ
      `sorts_prepares` de la clôture de tour porte la même consigne. Les
      fiches EXISTANTES qui portent un sort muet ne sont pas réécrites :
      une retouche (qui rejoue l'appel sur les mêmes dés) les corrige.
- [x] **Rappel « Valider mon tour »** : lueur ambrée + pulsation douce
      (scale 1,04, 2,6 s) quand on a parlé en public sans valider ;
      `prefers-reduced-motion` garde la lueur et retire le mouvement.
- [x] **Onglet « Carte »** dans le panneau de droite, gagé sur l'objet :
      voir la section carte de CLAUDE.md. La toile a été extraite dans
      `ToileDeCarte` (modale + onglet), le JSON reste servi à tout membre
      (c'est l'affichage qui est gagé, jamais la collecte), et le schéma
      de clôture dit au MJ que la carte s'achète ou se trouve.
- [x] **Description de ville entière au clic** : le serveur ne tronque
      plus (`extrait()` rend le premier paragraphe entier), le survol
      écourte à trois lignes (line-clamp), le clic épingle le tout, le
      clic suivant replie.
- [x] **Fiche D&D** : les emplacements de sorts se présentent comme PV et
      Dés de vie (libellé au-dessus, barre en dessous) et « Rang N »
      devient « Sorts de niveau N ».
- [x] **Tirets cadratins retirés** de tout le visible (interface, admin,
      console, courriers du prompt) ; les placeholders « valeur absente »
      deviennent « · ». Seuls les commentaires de code et les classes de
      regex en gardent.
- [x] **Phrase « Ce qu'il faisait avant… » retirée** de la création D&D.

## À garder pour plus tard, relevé du 8 décembre 2026

Cinq chantiers posés par Cédric, aucun pour aujourd'hui. Ils sont ici pour
qu'on puisse les ressortir quand il demandera « qu'est-ce qu'il reste à
faire ».

### 1. La Terre du Milieu n'est pas libre de droit

**Le problème, et il est juridique** : l'univers de Tolkien est protégé,
et le site deviendra commercial. On ne peut pas vendre l'accès à des
parties qui s'y déroulent. Le pack D&D, lui, est sous SRD 5.1 en
CC-BY-4.0, donc sain.

**Ce qu'il ne faut PAS faire : tout jeter.** Mesuré le 8 décembre :

- en production, le ruleset `terre-du-milieu` est **dépublié et porte
  zéro partie**. Rien à migrer, rien à casser ;
- `app/Systemes/TerreDuMilieu/` fait **2 519 lignes** de mécanique
  entièrement originale, écrite par Cédric : talents, langues, Ombre et
  Lumière, charge, solidité, âges. Une trentaine de noms propres de
  Tolkien seulement y apparaissent, et presque tous dans des exemples ;
- c'est **`docs/regles.md`** qui porte l'univers : 70 occurrences, dont
  « Tolkien » neuf fois et « Terre du Milieu » onze.

**Donc : un rehabillage, pas une suppression.** Réécrire le document de
règles avec des noms propres originaux (peuples, lieux, langues, la
nomenclature d'Ombre et Lumière), renommer le système, puis réimporter :
l'import crée une nouvelle version et n'écrase rien. La mécanique survit
en entier. Et c'est l'occasion d'**ajouter d'autres mondes libres de
droit** à côté de D&D, ce que Cédric veut de toute façon pour étoffer le
choix.

#### Elle reste, mais pour l'administrateur seul (8 décembre 2026)

Cédric ne veut plus la supprimer : **elle reste jouable, par lui**. Ce
n'est pas la même chose que dépubliée. Aujourd'hui `rulesets.published_at`
à nul veut dire « proposée à personne », lui compris ; il faut un **troisième
état**, une version réservée à l'administration, visible à la création
d'une partie pour un compte `is_admin` et pour lui seul. C'est petit, et
c'est le premier geste à faire : il met le problème juridique en sommeil
sans rien détruire, et laisse le temps d'étudier la suite.

- [x] **Construit le 8 décembre 2026.** `rulesets.reserved_at`, exclusif de
      `published_at` : réserver dépublie, publier dé-réserve, et une
      coquille ne se réserve pas plus qu'elle ne se publie. L'action vit
      dans la liste des règles (« Réserver à l'administration »), l'écran
      de création le dit à l'admin qui le voit, et le refus servi à un
      hôte ordinaire ne distingue pas une réservée d'un brouillon :
      annoncer ce qu'on cache reviendrait à ne plus le cacher. **Reste un
      geste de production** : réserver la version `terre-du-milieu` depuis
      Filament (elle y est aujourd'hui dépubliée, donc invisible même pour
      Cédric).

#### Ce que le droit protège, et ce qu'il ne protège pas

La distinction décide de tout le reste : **l'expression est protégée, pas
les ingrédients**. Les elfes, les nains, les dragons, les anneaux maudits
et les magiciens ne sont pas de Tolkien, il les a pris aux mythes
germaniques et nordiques, qui sont dans le domaine public. Ce qui est à
lui, ce sont les noms propres, les cartes, les langues construites et
l'intrigue. Cédric le dit dans ses mots : « un monde avec des elfes, des
nains, etc., c'est pas privé ça ».

Le rehabillage décrit plus haut n'est donc pas un pis-aller : il retire
exactement ce qui est protégé et garde tout le reste.

#### La piste la plus solide : remonter à la source de Tolkien

Il voudrait « un univers qui parle aux gens » comme la Terre du Milieu.
La réponse la plus directe est d'aller **là où Tolkien a puisé** : les
Eddas, la saga des Völsungs, Beowulf. On y trouve, libres de droit, les
elfes (*álfar*), les nains forgerons (*dvergar*), un **anneau maudit**
(Andvaranaut), un **dragon couché sur l'or** (Fáfnir), un arbre-monde et
une fin du monde annoncée. Ce n'est pas une imitation de Tolkien, c'est
son matériau, et cela se dit sans rougir à un client.

Autres fonds entièrement libres, cités pour l'étude : la **matière de
Bretagne** (Arthur, Merlin, le Graal), les **Mille et Une Nuits**, le
mythe grec, le gothique du XIXᵉ, le mythe de Lovecraft, l'**âge hyborien**
de Howard.

Deux pièges à ne pas confondre, et ils se vérifient avant de s'engager :
le domaine public **dépend du pays** (en France, soixante-dix ans après la
mort de l'auteur, ce qui ne dit rien des États-Unis), et une **marque**
survit au droit d'auteur : le monde de Howard peut être libre quand le
nom « Conan » ne l'est pas.

#### Les systèmes réutilisables commercialement

De mémoire, et **à vérifier contre le texte de chaque licence avant de
s'engager** : le SRD D&D 5.1 et 5.2 en CC-BY-4.0 (déjà en place),
Pathfinder 2 sous licence ORC, le Basic Roleplaying de Chaosium sous ORC,
Fate Core en CC-BY, la lignée Into the Odd / Knave / Cairn en CC-BY-SA,
le SRD de Dungeon World, Open Legend. Ne sont **pas** libres : Savage
Worlds, GURPS, les jeux de Free League, les Chroniques Oubliées.

Toutes ces licences imposent une **attribution** en bonne et due forme,
et l'ORC a ses propres mentions. C'est une vérification à faire avant la
première ligne de code, pas après la première vente.

#### Le critère décisif n'est pas le goût, c'est le coût par tour

C'est le point que l'étude ne doit pas manquer, et il est propre à ce
projet : **un système lourd coûte plus cher à chaque tour**. Plus de
règles, c'est un prompt condensé plus gros relu quatre fois par tour, plus
d'allers-retours `consulter_regle` qui relisent chacun tout le préfixe, une
fiche plus large dans la ligne d'état, et un schéma de `cloturer_tour` plus
chargé. Comme les tours se vendent en jetons, le choix du système est une
**décision commerciale** autant qu'un choix de jeu.

Conséquence : Pathfinder 2 serait la table la plus chère qu'on puisse
offrir, et un jeu léger de la famille Cairn ou Fate coûterait **moins cher
par tour que D&D**. Un système léger n'est pas un lot de consolation, c'est
peut-être l'offre d'entrée.

#### Écrire nos propres règles, l'argument réel

Il l'envisage, et c'est la seule option dont les règles peuvent être
**conçues pour un MJ joué par une IA et pour le coût d'un tour** : aucun
jeu existant n'a été écrit avec cette contrainte. Il a déjà la preuve
qu'il sait le faire, ce sont les 2 519 lignes de la Terre du Milieu.
Contre : un nom connu rassure l'acheteur, « je sais jouer à D&D », quand
un jeu maison doit faire ses preuves.

**La synthèse se propose d'elle-même** : garder la mécanique qu'il a déjà
écrite et lui donner un monde original d'inspiration nordique. La même
opération règle le problème juridique et donne le deuxième univers.

#### Ce que coûte un système dans ce code, mesuré

À savoir avant de promettre quoi que ce soit : le contrat
`Systemes/Contrat/SystemeDeJeu` compte **35 méthodes** ; D&D pèse 4 506
lignes de PHP plus le pack SRD traduit en JSON (`docs/regles-dnd5e/`), la
Terre du Milieu 2 519 ; s'y ajoutent un écran de création en Vue
(`resources/js/Systemes/`, 4 053 lignes pour les deux systèmes actuels) et
un document de règles à écrire puis à importer.

Un troisième système se compte donc en **semaines, pas en jours**, et
c'est l'argument le plus fort en faveur du rehabillage : il livre un monde
neuf sans réécrire une ligne de mécanique.

### 1 bis. Deux correctifs de fiche, pour demain en premier

- [x] **Traités le 8 décembre 2026.** Le verrou des emplacements :
      `FicheDnd5e::INCANTATION` (recopie de `spellcasting.level` du pack,
      tenue par le test de fidélité), un refus dans `refusDeFiche()` qui
      rend la fiche au MJ, et le filet dans `NormaliseurDnd5e::magie()`
      qui retire emplacements et sorts préparés si le refus n'a pas
      suffi ; le tour de magie racial (`mineurs`) survit. La langue :
      `langue_supplementaire` au questionnaire quand la race ou la
      sous-race l'accorde (humain, demi-elfe, haut-elfe, listes du pack
      vérifiées), refusée hors liste, imposée à `fiche.langues` par le
      normaliseur sans retirer les langues acquises.

Constatés sur la fiche réelle de Cédric le 8 décembre (Thalorin
Feuillevive, Haut-elfe Rôdeur **niveau 1**), vérifiés contre le pack SRD.

**Le verrou des emplacements de sorts.** Le pack est formel :
l'incantation du rôdeur commence au **niveau 2**. La fiche rendue portait
l'aptitude « Incantation », deux sorts préparés et **deux emplacements de
niveau 1**. Le tour de magie du Haut-elfe (trait « Sort mineur ») est
légitime, lui, mais il ne donne ni emplacement ni sort préparé. À
verrouiller dans `refusDeFiche()`, comme le dé de vie et les sauvegardes
le sont déjà : aucun emplacement avant le niveau où la classe les gagne.

**Le choix de la langue supplémentaire.** Le Haut-elfe donne trois
traits, dont « Langue supplémentaire », une langue **au choix du joueur**.
Le MJ a mis « Nain » sans demander. L'Elfe de base donne Commun et
Elfique d'office ; c'est la sous-race qui ouvre le choix. Le formulaire
doit le proposer quand la race ou la sous-race l'accorde, comme il
propose déjà les compétences et les choix d'aptitude.

### 1 septies. BUG — l'incise se retrouve seule à la ligne

- [x] **Corrigé le 8 décembre 2026**, exactement comme spécifié plus bas :
      `marquer()` porte `seule` (vraie quand rien d'autre que du blanc ne
      borde la réplique jusqu'aux sauts de ligne voisins), `RecitDuMj.vue`
      ne met en bloc et ne rogne le blanc que sur les répliques seules,
      l'enchâssée reste en italique dans le fil (`.replique-en-ligne`).
      L'invariant de concaténation est conservé, couvert en Unit et dans
      `tests/Interface/recit.test.js`.

Relevé par Cédric le 8 décembre, dans une vraie narration. Le MJ écrit :

> « Je suis le seul survivant, à ce qu'il paraît. », dit-il d'une voix basse.

et l'écran rend la réplique, puis un blanc, puis « , dit-il d'une voix
basse. » **seul sur sa ligne**, commençant par une virgule. Ce morceau
appartient visiblement à la phrase d'avant.

**La cause est connue et c'est notre propre décision** :
`.replique-du-mj` est en `display: block` avec `margin: 1em 0`
(`resources/css/app.css`). Une réplique prend donc toujours sa ligne, ce
qui est juste quand le MJ lui donne son propre paragraphe, et faux dès
qu'elle est **enchâssée dans une phrase** : « … », dit-il, ou
Il se pencha : « … ».

**La règle à écrire** : une réplique prend sa ligne **seulement si elle est
seule sur la sienne**, c'est-à-dire si ce qui la précède jusqu'au saut de
ligne précédent est vide, et de même après. Sinon elle reste **dans le fil
du texte**, en italique, sans marge. Pas de liste de verbes d'incise à
entretenir (« dit-il », « murmura-t-elle », « répondit le garde ») : la
mise en page du MJ dit déjà ce qu'il voulait.

**La décision se prend côté SERVEUR**, dans `DecoupageNarration::marquer()`,
qui porterait un drapeau de plus par partie (`seule`), et `RecitDuMj.vue`
n'appliquerait le bloc que sur lui. C'est la règle du projet : le découpage
est tranché à un seul endroit, sinon on finit par *entendre* une réplique
là où on n'en *voit* pas.

**Second ordre à ne pas manquer** : le rognage du blanc de bordure, dans
`RecitDuMj.vue`, ne doit alors s'appliquer qu'autour des répliques
**seules**. Appliqué à une réplique enchâssée, il collerait
« Il se pencha : » à son guillemet ouvrant, et on aurait remplacé un bug
par un autre.

L'invariant de `marquer()` ne bouge pas, et il est déjà testé : concaténer
les parties redonne le texte exact. À couvrir dans
`tests/Unit/Voix/DecoupageNarrationTest.php` (la réplique enchâssée garde
son incise) et dans `tests/Interface/` (le composant ne met pas en bloc une
réplique suivie d'une incise).

### 1 octies. BUG — les étiquettes du journal sont illisibles

- [x] **Corrigé le 8 décembre 2026.** La cire et le lierre gagnent leurs
      teintes claires (100-300), toutes les étiquettes de
      `JournalPanel.vue` passent à la palette maison (lierre : vivant ou
      accompli ; laiton : méfiant, en cours ; cire : perdu ou hostile ;
      parchemin/encre : neutre), chaque paire fond/texte vérifiée au
      contraste, >= 5:1 dans les deux thèmes.
      `tests/Interface/journal-etiquettes.test.js` ferme la famille : il
      refuse toute nuance absente du thème et toute palette d'usine dans
      ce fichier. Les autres composants employant encore emerald/amber/sky
      (34 occurrences dans Salle.vue, etc.) restent un chantier séparé.

Relevé par Cédric le 8 décembre : « mort » s'affiche en rouge sur rouge,
« autant te dire que pour le deviner, c'est galère ».

**Ce n'est pas un réglage de contraste, ce sont des classes qui
n'existent pas.** Vérifié dans le CSS construit : la palette `cire` de
`tailwind.config.js` ne définit que **400, 500, 600 et 700**, et le build
ne contient donc que `.bg-cire-500` et `.bg-cire-600`. Or
`JournalPanel.vue` écrit :

| Étiquette | Classes demandées | Ce qui existe |
|---|---|---|
| hostile | `bg-cire-100 text-cire-700 dark:bg-cire-700/40 dark:text-cire-300` | le texte clair seul |
| ennemi juré | `bg-cire-200 … dark:bg-cire-700/60 dark:text-cire-200` | le texte clair seul |
| échouée | `bg-cire-100 … dark:text-cire-300` | le texte clair seul |
| **mort** | `bg-cire-200 text-cire-700 dark:bg-cire-700/60 dark:text-cire-200` | le texte clair seul |

Donc **aucune pastille de fond**, dans aucun des deux thèmes, et surtout
**aucune couleur de texte en sombre** : `text-cire-700` (#5f211c, un rouge
très sombre) reste seul en vigueur et se pose sur le fond encre. D'où le
rouge sur rouge.

**Une classe Tailwind inexistante échoue en silence** : rien n'échoue à la
compilation, les tests passent, et le défaut ne se voit qu'à l'œil sur un
vrai écran. C'est la même famille que les deux régressions qui ont motivé
`make interface`.

**Et il y a plus large à corriger en même temps.** Ces étiquettes sont les
dernières à employer les palettes d'usine de Tailwind (`emerald`, `amber`,
`sky`), que *Le Seuil* a justement remplacées le 6 décembre par le lierre,
le laiton et la cire. Elles dépareillent avec tout le reste de la salle.
Donc, en un seul geste :

- compléter la cire par ses teintes claires (100, 200, 300), qui lui
  manquent pour servir de fond d'étiquette ;
- ramener les étiquettes à la palette de la maison : **lierre** pour ce
  qui est vivant ou accompli, **laiton** pour ce qui hésite (méfiant, en
  cours), **cire** pour ce qui est perdu ou hostile, **parchemin/encre**
  pour le neutre ;
- et vérifier chaque paire fond/texte dans les **deux** thèmes, à l'œil et
  au contraste, parce que c'est précisément ce que personne n'a fait.

Passer tout le fichier en revue, pas seulement « mort » : les quatre
lignes du tableau sont cassées de la même façon, et Cédric dit avoir vu
« d'autres comme ça ».

### 1 nonies. La carte : dézoomer, et des points qui racontent

- [x] **Traité le 8 décembre 2026, mesure comprise.** Le dézoom :
      `ZOOM_MIN` à 0,5, et le recentrage suit le seuil (sous 1, toute la
      toile tient dans le cadre). Les points : `carte.faits` à la clôture
      (`lieu`, `texte`), huit faits au plus par lieu, 200 signes chacun,
      un point de cire sur le lieu et l'infobulle téléportée au survol, au
      clavier et au doigt. **Et la mesure a tranché** : en production,
      3 lieux, **0 lien, 0 position** — le MJ ne remplit pas le champ. La
      correction est donc bien côté serveur : l'ouverture de scène pose la
      compagnie entière sur son premier lieu journalisé
      (`CarteDuMonde::poserLaCompagnie`), sans jamais téléporter un fanion
      déjà placé ; il ne reste au MJ qu'à déclarer les déplacements.

Quatre demandes de Cédric le 8 décembre, et **deux sont déjà écrites** :
c'est la première chose à vérifier avant d'écrire une ligne.

**Ce qui manque vraiment.**

*Le dézoom.* `CarteDuMonde.vue` pose `ZOOM_MIN = 1` : on ne peut
qu'agrandir, jamais prendre du recul. Il suffit de descendre ce plancher
(0,5 par exemple), en vérifiant que la remise à zéro du déplacement, qui
ne se fait aujourd'hui qu'à `zoom === 1`, suit le nouveau plancher.

*Les points d'information.* « On m'a annoncé qu'un PNJ était mort dans
telle ville ; ça serait bien qu'il y ait un petit point, et au survol,
tel PNJ est mort. » Rien ne porte cela aujourd'hui : le champ `carte` de
la clôture n'a que `liens` et `positions`. Il faut lui ajouter un
troisième tableau, des **faits attachés à un lieu** (`lieu`, `texte`), que
le MJ ne remplit **que** quand il se passe quelque chose de notable, comme
pour le reste du champ. Quelques tokens par événement, zéro le reste du
temps. Et la même règle que tout le champ `carte` s'applique : seulement
ce que les joueurs **savent** (§16), et les noms **exacts** des lieux du
journal. L'infobulle suit le modèle de la fiche : téléportée dans le
`body`, ouverte au survol, au clavier et au doigt.

**Ce qui existe déjà, et qu'il faut donc MESURER avant de coder.**

Les **routes en pointillés** (`routes`, courbées à dessein, « une carte à
la main n'a pas de règle ») et la **position de chaque personnage**
(`marqueurs`, avec le repère `moi` pour la sienne) sont écrites et
affichées. S'il ne les voit pas, le défaut n'est pas dans le dessin : il
est que le **MJ ne remplit pas le champ `carte`**. La description dit « à
n'envoyer QUE quand la géographie change », ce qui est juste pour le coût
mais ne lui rappelle jamais d'ouvrir la carte au départ.

Donc, dans l'ordre : lire `carte.liens` et `carte.positions` de sa vraie
partie. Vides, c'est un sujet de **prompt**, pas de composant, et la
correction est à chercher du côté du rappel au MJ (une position initiale
posée à l'ouverture de scène, comme le lieu l'est déjà au journal). Non
vides, c'est le marqueur qui est trop discret et il faut l'affirmer.

Ne pas aller plus loin que ça : Cédric le dit lui-même pour les
pointillés, « si c'est pas possible, ne va pas trop loin ».

### 1 decies. Le canal privé doit se voir, et se reprendre

- [x] **Traité le 8 décembre 2026.** Le canal retombe en public à la
      validation (même crochet que le micro), le bouton dit le
      destinataire (« Envoyer à la table », « Envoyer au MJ », « Envoyer
      aux joueurs »), et le fond du champ distingue les TROIS canaux dans
      la palette maison : page nue en public, laiton sourd au privé,
      lierre sourd en messagerie, le piège en miroir compris. Le retrait
      existait déjà mais sans ses bornes : `MessagePolicy::delete()` le
      resserre au seul `prive_mj` (le contrôleur l'appelle désormais au
      lieu d'`update`), un public ou un hors-jeu ne se rattrape plus, et
      le fil ne propose « Retirer » que sur ce qui l'est (`retirable`).

Demande de Cédric le 8 décembre : il écrit au MJ en privé en croyant
parler à la table. Trois gestes, et un quatrième qu'il faut nommer.

**Le canal retombe en public après la validation.** Rien ne le remet
aujourd'hui : l'onglet choisi au tour précédent est encore là au tour
suivant, et c'est précisément là que le joueur ne regarde plus. Le
composeur sait déjà réagir à la validation (`watch(jAiJoue)`, qui coupe
le micro) : même crochet.

**Le canal doit se voir sans qu'on le cherche.** Aujourd'hui il n'est
marqué que par un filet de laiton sous l'onglet actif, « comme un signet »
— discret par construction, et le bouton d'envoi est le même gris dans les
trois canaux. À changer :

- le **libellé du bouton** dit le destinataire : « Envoyer au MJ » en
  privé, « Envoyer à la table » en public ;
- et le **fond du champ de saisie** change avec le canal, dans la palette
  de la maison (laiton, parchemin, encre), pas dans les ambres et les
  rouges d'usine. Une teinte sourde suffit : on écrit là-dedans deux
  heures.

**Le message privé se retire tant que le tour n'est pas validé**, et c'est
permis pour une raison précise qu'il faut écrire, sinon on le refusera
demain au nom d'une autre règle. Le projet dit qu'« un message se lit et
se masque, il ne se réécrit pas » — mais cette règle protège ce que le
**MJ a déjà lu** et sur quoi il a pu bâtir un tour. Or un tour se résout
en **un seul appel, à la fin** : avant la résolution, le MJ n'a rien lu,
et rien n'a été bâti. Le message peut donc disparaître sans mentir à
personne.

Les bornes, elles, ne se négocient pas : **son** message, **`prive_mj`
seulement**, et **avant** la validation et la résolution. Un message
**public** est déjà parti à toute la table en direct, il ne se rattrape
pas ; le hors-jeu non plus.

**Retirer, pas modifier.** Supprimer puis réécrire fait le même service en
un geste de plus et garde la grammaire du projet. Et une **vraie**
suppression plutôt qu'un masquage : rien ne l'a consommé, et un message
masqué qui resterait en base obligerait `ContextBuilder` à l'écarter — un
filtre de plus sur le chemin du prompt est exactement là où les fuites se
logent.

**Le piège en miroir, à ne pas oublier** : la même étourderie existe dans
l'autre sens, écrire son action dans le **hors-jeu**, où le MJ ne la lira
jamais, puisque ce canal n'est pas chargé du tout. Les repères visuels
doivent donc distinguer les **trois** canaux, pas seulement signaler le
privé.

### 1 ter. Le MJ sert le monde, pas la commande du joueur

- [x] **Traité le 8 décembre 2026**, dans `ScenePromptBuilder` : « UN SEUL
      INTERDIT », dériver l'adversaire et le décor des avantages
      mécaniques, avec le levier explicitement gardé (situer le métier au
      passé ou au présent pour nouer le groupe, l'« ancien soldat » de la
      note). Le reste du bloc des histoires n'a pas bougé. Le cache de
      l'ouverture saute une fois, prix d'une consigne amendée.

**Constaté par Cédric le 8 décembre.** Il avait répondu « explorer le
monde », « à l'aise en forêt », « ennemis jurés : morts-vivants », et le
MJ lui a servi une campagne de chasse aux morts-vivants en forêt.

**Ce qui est interdit est précis, et c'est le seul interdit** : dériver
l'adversaire et le décor des **avantages mécaniques**. Un ennemi juré et
un terrain de prédilection disent où le personnage est bon, pas ce que le
monde contient. Les servir au joueur, c'est lui rendre sa propre
commande, et lui retirer le jeu qu'il venait chercher. Dans ses mots :
« je ne veux pas qu'il me facilite la tâche en me donnant ce que j'ai
indiqué ».

**Tout le reste, le MJ le sait et en dispose librement.** Ce n'est pas
une consigne d'ignorance : il a toutes les fiches sous les yeux, et c'est
très bien.

**Le métier, lui, est un levier dont il a BESOIN.** Un joueur qui a
choisi « soldat » est soldat, ou l'a été ; le MJ ne peut pas l'ignorer,
mais c'est **lui** qui tranche lequel des deux, et ce choix est un outil
de narration, pas une concession :

- à un joueur, « soldat encore en service » tient très bien ;
- à cinq, avec un soldat, un voleur et un érudit, on ne fait pas tenir
  tout le monde dans la même pièce sans un point commun dans le monde.
  Le MJ doit alors le trouver, quitte à décider que le soldat est un
  **ancien** soldat, recruté par le voleur pour monter un casse, avec
  l'érudit qui sait lire les plans du coffre. Le métier devient alors un
  simple avantage de compétence, et c'est permis.

C'est exactement le travail d'un MJ humain : chercher un long moment
comment amener ses joueurs au même endroit, et pour cela plier le passé
de chacun, sans jamais l'effacer.

Trois étages, dans cet ordre :

1. **ce qui est vrai du personnage** (métier, peuple, passé écrit) : le
   MJ en tient compte, il ne l'ignore jamais, et il reste libre de le
   situer au passé ou au présent ;
2. **les avantages mécaniques** (ennemi juré, terrain) : ils jouent quand
   la situation se présente, ils ne la commandent **jamais** ;
3. **le décor et l'intrigue** : au MJ, et c'est là qu'il travaille, pour
   nouer le groupe et non pour flatter une fiche.

**Ne pas serrer la vis trop fort** (Cédric, dans ces mots). Le projet a
déjà fait cette erreur avec l'interdit de jouer à la place d'un joueur :
la consigne était si large qu'elle interdisait aussi le liant ordinaire
du récit, donc elle se faisait enfreindre partout et ne tenait plus là où
elle comptait. Une règle trop raide donnerait ici un MJ qui ignore qui
sont les personnages, et ce serait pire que le défaut qu'on corrige.

Le code concerné est `ScenePromptBuilder` : il reçoit `creation_answers`
(motivation et passé) et demande déjà le lien du groupe, ce qui est bon
et doit rester. Il faudra y ajouter le seul interdit, celui des avantages
mécaniques, sans toucher au reste.

### 1 quater. L'introduction ouvre des pistes, elle n'impose pas une quête

- [x] **Traité le 8 décembre 2026.** « PLUSIEURS PISTES, AUCUNE IMPOSÉE »
      dans la consigne (panneau de missions, rumeur, inconnu qui observe,
      « c'est toi qui t'adaptes, pas l'inverse »), et « l'accroche » a
      disparu du prompt comme du schéma d'`ouvrir_scene`, remplacée par
      les pistes ouvertes. Testé : plus aucune « une accroche » au
      singulier ne peut revenir sans faire rougir la suite.

Même origine. L'ouverture doit dire **ce que le personnage faisait juste
avant, où il est, pourquoi**, et poser le décor : une auberge, un panneau
de missions, une rumeur entendue. **Plusieurs pistes, aucune imposée.**

Le MJ peut très bien avoir une quête majeure en tête et y amener la table
plus tard ; ce qu'il ne doit pas faire, c'est la mettre dans les bras des
joueurs au premier tour. Dans ses mots : « je veux que le joueur puisse
explorer le monde tel qu'il veut, et c'est le MJ qui s'adapte à ce que le
joueur veut, et pas l'inverse ».

À articuler avec l'existant : le schéma d'`ouvrir_scene` réclame
aujourd'hui « le lieu, les PNJ présents, **l'accroche** » au journal, et
la consigne de fin parle de « l'accroche » au singulier. C'est ce mot
qu'il faut revoir, en pistes au pluriel.

### 1 quinquies. La dictée se ferme toute seule

- [x] **Traité le 8 décembre 2026**, les deux pièges évités comme écrits
      plus bas : `arreter()` dans le `onSuccess` de l'envoi, et un
      minuteur de quinze secondes qui ne se réarme QUE sur `onresult`,
      jamais sur le cycle `onend` → relance, et qui tombe par `arreter()`.
      Les textes du bouton et du bandeau disent la nouvelle règle. Couvert
      dans `tests/Interface/composeur.test.js`, faux moteur et fausses
      horloges compris.

Deux manques relevés par Cédric le 8 décembre, et ils vont ensemble : le
micro reste ouvert alors que plus personne ne parle.

**À l'envoi.** `TurnComposer.envoyer()` poste le message et ne touche pas
au micro : le joueur dicte, clique sur Envoyer, et doit encore cliquer sur
le bouton du micro pour le refermer. Le composeur sait déjà le faire, mais
seulement à la validation du tour (`watch(jAiJoue)` appelle `arreter()`).
Il faut la même chose dans le `onSuccess` de l'envoi : envoyé veut dire que
la phrase est finie.

**Au bout de quinze secondes de silence.** C'est un **amendement assumé** à
la décision inscrite en tête de `useDictee.js` : aujourd'hui le micro ne se
ferme qu'au second clic, et c'est voulu, parce que Chrome coupe de lui-même
après quelques secondes de silence et que quelqu'un qui réfléchit se
retrouvait à recliquer. La relance tient tant que l'intention tient
(`voulue`). On garde ce mécanisme, on lui donne seulement une **fin** :
quinze secondes sans un mot, et l'intention tombe.

Le délai est volontairement large, c'est Cédric qui le fixe : il doit
couvrir une pause de réflexion en pleine phrase, pas la mesurer au plus
juste.

Un piège à ne pas manquer à l'écriture : le minuteur se remet à zéro sur
une **parole reconnue** (`onresult`), jamais sur un redémarrage du moteur.
Le cycle `onend` → `lancerLeMoteur()` se produit précisément **pendant** le
silence ; le brancher là ferait un minuteur qui ne tombe jamais, et on
aurait écrit du code pour rien.

Et il tombe par le chemin normal, `arreter()`, pas en coupant le moteur à
la main : c'est lui qui pose `voulue = false`, sans quoi `onend` relancerait
aussitôt ce qu'on vient d'éteindre.

À couvrir dans `tests/Interface/`, où rien ne monte encore le composeur
avec la dictée : les faux moteurs de reconnaissance se fabriquent bien en
jsdom, et les deux comportements (fermeture à l'envoi, fermeture au
silence) sont exactement le genre de chose qu'aucun test PHP ne voit.

### 1 sexies. Le temps qu'il fait se voit, il ne se lit pas

- [x] **Traité le 8 décembre 2026**, par le premier chemin : mots-clés
      reconnus côté navigateur (orage avant pluie, « pluie d'orage »
      montre l'orage), icônes SVG dessinées dans `EtatDeLaTable.vue`,
      `aria-hidden`, un mot inconnu ne donne AUCUNE icône et le texte
      reste la source. Pour le moment du jour, la version SOBRE est en
      place (soleil le jour, lune le soir) ; teinter le bandeau de l'heure
      reste à montrer à Cédric s'il veut comparer, mais c'est la même
      famille que le lavis déjà rejeté.

Idée de Cédric, 8 décembre : le bandeau du haut porte déjà la date, le
moment du jour et la météo, mais sous forme d'une ligne de texte
(« Nous sommes 14e jour depuis Bree · soir · pluie battante »). Une
**icône**, tout en haut à gauche à côté du texte, donnerait l'information
d'un coup d'œil, comme la barre de charge dit la surcharge sans qu'on ait
à faire la soustraction.

Le gisement est déjà là et ne coûte **pas un token** : `temps.moment` et
`temps.meteo` arrivent par `cloturer_tour`, sont affichés par
`EtatDeLaTable.vue`, et rien n'est à ajouter au prompt.

**Le point à étudier est la correspondance**, et c'est tout le sujet : ces
deux champs sont du **texte libre** écrit par le MJ, sans énumération. Deux
chemins, et le premier est le bon :

- **reconnaître des mots-clés côté navigateur** (pluie, averse, orage,
  neige, brume, vent, soleil, nuage, gel), sans accents ni casse. Zéro
  coût, zéro contrainte sur le MJ, et la nuance de sa prose est conservée.
  **Un mot non reconnu ne donne AUCUNE icône**, jamais celle d'à côté :
  c'est la règle des infobulles de la fiche, et elle vaut ici. Le texte
  reste, il n'a jamais menti ;
- contraindre le schéma par une énumération : coûte des tokens dans
  `cloturer_tour` à chaque tour, et ferait écrire « pluie » là où le MJ
  écrivait « une pluie fine qui ne cesse pas ». À écarter.

**Les icônes sont dessinées en SVG dans le composant**, comme partout
ailleurs : aucune police d'icônes, aucun fichier distant, une partie doit
pouvoir se jouer sans Internet côté navigateur.

Elles **doublent** un texte déjà présent : `aria-hidden`, et la ligne reste
la source lisible par un lecteur d'écran.

**Pour le moment du jour, rester sobre.** Un soleil et une lune se
dessinent facilement, mais la tentation d'aller plus loin (teinter le
bandeau de l'heure, un dégradé d'aube) est exactement celle que le projet a
déjà refusée pour le lavis des répliques : on lit cet écran deux heures
d'affilée. À trancher demain avec Cédric, en montrant les deux.

Un test d'interface, dans `tests/Interface/` : « pluie battante » rend
l'icône de pluie, un mot inconnu n'en rend aucune.

### 1 undecies. La carte, deuxième passe : elle vit sous Haiku, et elle raconte

Feu vert de Cédric le 8 décembre, avec LA contrainte qui gouverne tout le
reste : **Haiku sera le modèle principal, et le seul rentable. Tout ce
qu'on construit doit marcher avec lui.**

- [x] **Construit le 8 décembre 2026.** Le trou que la première passe
      n'avait pas vu : la clôture allégée retirait `carte` entièrement,
      donc **chez Haiku les fanions ne bougeaient jamais**. Le schéma
      allégé ne le retire plus, il le **réduit** aux deux tableaux plats
      (`positions`, `faits`) ; `liens` reste aux modèles complets, parce
      que le serveur **déduit les routes des déplacements** : un
      personnage qui va de Bree à Fondcombe trace la route derrière lui
      (`map_links.traveled_at`), dessinée en trait plein quand une route
      seulement racontée reste en pointillés.
- [x] **Foulé ou entendu** : `map_places.visited_at`, posé à la première
      visite (déplacement ou pose de la compagnie à l'ouverture). Un lieu
      d'ouï-dire se dessine plus pâle, contour tireté : la carte dit
      d'elle-même ce qui reste à explorer.
- [x] **La carte raconte, sans un token.** L'infobulle d'un lieu cite le
      début de son **entrée de journal** (rapprochée par le nom normalisé,
      et un lieu sans entrée ne cite RIEN, jamais celle d'à côté), ses
      **faits datés par le serveur** (« Jour 14 : le forgeron y est
      mort », la date de jeu est déjà en base), et les **quêtes ouvertes**
      qui le nomment par leur fait `lieu` (rapprochement exact, pas une
      fouille du texte ; le critère « soldée » est celui du rappel des
      fils ouverts, remonté sur `JournalEntry::estSoldee()`). Losange de
      laiton pour la quête, point de cire pour le fait.
- [x] **« Vous êtes ici. »** La carte s'ouvre centrée sur son propre
      fanion, à un zoom de lecture, et un bouton « Me retrouver » y
      ramène : on ouvre la carte pour se situer, elle répond avant qu'on
      la fasse défiler.
- [x] **La carte du voyage ouvre le livre imprimé** : le même monde, figé
      pour le papier, géométrie calculée dans `LivreDeCampagne` (routes
      courbes et côté des étiquettes repris de la modale, duplication de
      RENDU et non de décision, comme les répliques du livre). Pas de
      page quand rien n'est dessiné.

À observer en vraie séance, comme le reste : que Haiku remplisse bien
`positions` quand la compagnie bouge. Le champ est désormais sous ses
yeux avec une consigne impérative courte ; si l'observation montre qu'il
l'oublie, la réponse sera un rappel dans le bloc du tour courant, pas un
garde, un fanion immobile n'étant pas une triche.

#### Troisième passe, même jour : l'instant T, et la découverte

Deux précisions de Cédric après livraison, construites dans la foulée :

- [x] **Le rappel des positions n'attend plus l'observation** : les
      positions connues sont rendues au MJ **à chaque tour** dans le bloc
      du tour courant (« Positions connues : Elwen — Bree ;
      Thrain — Fondcombe »), comme le combat et la date, jamais dans le
      préfixe en cache, pas une ligne quand personne n'est placé. C'est ce
      qui tient l'instant T d'une table dispersée : le serveur tient
      l'état, le MJ ne déclare que les changements, jamais toute la carte.
- [x] **Un lieu seulement évoqué n'entre plus sur la carte.** Entendre
      nommer une ville ne dit pas où elle est : le journal ne pose plus de
      lieu, un fait sur un lieu non découvert ne crée rien, et la
      découverte passe par trois portes seulement : la compagnie s'y
      trouve, un déplacement y mène, une route y est indiquée (posée près
      de son origine : « on t'a dit comment t'y rendre »). Les évoqués
      sont listés en marge de la modale et du livre (« entendus en
      chemin »), sans point : c'est une invitation à y aller.

### 1 duodecies. L'audit Haiku du 8 décembre 2026

Demandé par Cédric : « il faut absolument que Haiku soit en mesure de tout
faire, c'est lui le modèle principal et le seul, je pense, pour être
rentable ». Audit complet du chemin Haiku (registre, schéma allégé, boucle
d'appel, gardes, rappels, inventaire, résumeur), croisé avec les chiffres
réels de production.

**Ce que la production dit déjà** (7 narrations réelles Haiku 5.5, défaut
de narration ET de résumé en prod) : toutes clôturées, zéro relance, zéro
coupure, zéro erreur, 1,3 aller-retour, 8,7 s par tour, **0,0027 $ par
tour** (65 fois moins qu'Opus), 0 narration sans accents, cache à 75,8 %.
Fiche, ouverture, récap et compactage : sains aussi.

**Ce qui est structurellement protégé, identique pour Haiku** : toute la
chaîne d'inventaire (GardeDesAcquisitions à double détente, solidité TdM
imposée vers le haut, notices, charge), les bornes de fiche (PV, XP, mort
irréversible, destin imposé), le journal, le combat validé, GardeDuSecret,
l'épilogue, la fin de scène. Le bloc prescriptif ne cite que des champs
que l'allégé possède.

**Les six défauts trouvés, tous corrigés le jour même :**

- [x] **Jets cachés irrévocables** : `lancer_des.cache` était offert à
      l'allégé sans le champ `jets_reveles` : des secrets que personne ne
      pouvait plus montrer, un rappel saturé à 40 lignes payées à chaque
      tour, la §16 muette. `jets_reveles` revient au schéma allégé, c'est
      un tableau d'entiers, le plus plat des champs.
- [x] **Quatre consignes inexécutables** dans le bloc du tour courant
      (envoie `combat.plan`, tiens ta suite par `compagnons`, fais avancer
      `menaces`, révèle par `jets_reveles`) partaient aussi aux modèles
      qui n'ont pas ces champs. L'état part à tous, l'instruction ne part
      qu'aux modèles complets ; celle des jets redevient juste pour tous.
- [x] **La relance raccourcissait la boucle** : `$plafond = $tour + 2` est
      une affectation, et un texte seul au PREMIER appel ramenait le
      plafond de 5 à 2, amputant les lectures du MJ relancé, précisément
      sur le seul modèle sans `tool_choice` qui peut rendre du texte seul.
      C'est un `max()` désormais.
- [x] **La bascule budgétaire servait le mauvais schéma** :
      `avecModele()` recopiait les outils du modèle d'origine, un
      rétrogradage vers Haiku lui donnait la clôture complète.
      `ResoudreTourJob` redonne les définitions du modèle d'arrivée.
- [x] Code mort (double affectation dans `LancerDes`) et coquilles
      (« clotura ») dans le message de `GardeDesJets`, que le modèle lit.
- [x] Le repli trompeur `max_tokens, 3000` de `ContextBuilder` dit
      désormais la vraie valeur (16 000, inatteignable tant que la clé vit
      dans `REGLAGES_PAR_DEFAUT`).

**Deuxième passe, même jour : plus rien n'est hors de portée.** Cédric a
demandé que menaces, compagnons et plan marchent aussi avec Haiku. La
réponse n'est pas de lui rendre les gros formulaires que le banc l'a vu
rater, c'est la recette de la carte, généralisée :

- [x] **menaces, version plate** : cle, titre, avance_de, ecartee. Le
      serveur tient la jauge (4 étapes d'office) et dit quand elle est
      pleine ; pas d'étapes à compter, pas de note.
- [x] **compagnons, cinq champs** : nom, pv, pv_max, nombre, mort. Les
      défauts (valeur de combat, genre, loyauté) viennent de la table,
      la mort reste irréversible pour tous.
- [x] **jets_differes rendu entier** : il était déjà plat, et c'est
      l'échappatoire de `GardeDesJets` — la retirer fermait à Haiku la
      seule porte de sortie du garde.
- [x] **le plan tactique posé par le serveur** : une grille ne s'aplatit
      pas, alors dès que des positions arrivent sans plan, le serveur pose
      une grille simple taillée sur les cases déclarées — vrai pour TOUS
      les modèles, des pions sans terrain étaient jetés en silence — et
      l'allégé ne fait que placer les pions (`combat.positions`, tableau
      plat). Le décor reste aux modèles complets.
- [x] Les rappels du tour courant redeviennent uniformes, sauf celui du
      plan, qui demande à l'allégé les pions et promet la grille.

**Ce que l'audit laisse ouvert, en connaissance de cause :**

- Les trois verrous mécaniques (`tool_choice: any`, clôture forcée, refus
  du texte seul) sont **inertes sur la génération 5.5** qui refuse
  `tool_choice` : il reste le bloc prescriptif, la relance unique et
  `allers_retours_max`. C'est l'architecture assumée, et la production ne
  montre aucun tour muet.
- Les versions plates regonflent un peu le formulaire que l'allégé devait
  maigrir : c'est le pari inverse du 5 décembre, pris sciemment parce que
  chaque champ est plat et optionnel. **À surveiller au premier
  `jdr:diagnostic` après une vraie séance Haiku** : si `cloture_rendue`
  recule ou si les relances montent, on retaille.
- `max_output_default` du registre n'est lu nulle part (colonne
  décorative) et `config('jdr.prompt.max_tokens')` est mort ; l'estimation
  de CostGuard compte 16 000 tokens de sortie même pour Haiku, prudence
  assumée du garde-fou. Ménage possible, jamais urgent.
- Les **formulaires pèsent 65 % de la sortie** en production : sur Haiku,
  dont le récit est court, c'est la clôture qui coûte. Le levier serait
  de raccourcir les clés du schéma de `cloturer_tour`, chantier invasif à
  chiffrer avant d'y toucher.

### 1 terdecies. Le banc d'essai du MJ, versionné : `jdr:banc`

Demandé par Cédric le 8 décembre : tester dès maintenant que Haiku tient
TOUT (narration, fiches, PNJ, lieux, météo, temps, combats), avec
l'autorisation d'ouvrir les vannes (« il n'est pas cher, on peut y
aller »). Les bancs des 5-7 décembre s'étaient faits à la main et ne se
rejouaient pas : celui-ci est une commande, `jdr:banc`, qui joue un
scénario de huit tours pièges **contre la vraie API** (~0,05 $ la passe
complète : deux fiches, une ouverture, huit tours, un compactage) et
vérifie chaque aspect par des **assertions serveur**, jamais en lisant la
prose. À rejouer avant de promouvoir un modèle ou après un changement de
prompt.

**Quatre passes le jour même, et ce qu'elles ont appris :**

- [x] **Passe 1 — le scénario s'est fait battre par le MJ.** Les actions
      scriptées présupposaient un décor (table, tenancier, brigands, un
      hameau inventé) : Haiku a appliqué la règle 4 à la lettre et a tout
      refusé (« il n'y a ici ni table ni bourse », « personne à
      frapper », « le nom de Clairval ne dit rien à personne »). Le banc
      ancre désormais le décor par le `world_prompt` (une auberge), et
      compare l'inventaire à l'instantané d'avant (la bourse de
      l'équipement de départ avait fait un faux positif).
- [x] **Passe 2 — un suintement de secret, réel.** L'appel final public
      disait au voleur manqué « le trousseau reste derrière le
      comptoir » : pas une recopie (le garde littéral était muet), mais
      un état d'action privée offert à la table. La consigne du secret
      couvre désormais **l'état** résultant d'une action privée, avec cet
      exemple même. Et la **règle 9** du bloc prescriptif exige de
      déclarer ce qui commence (combat, positions, compagnons) dans la
      clôture du tour même.
- [x] **Passe 3 — l'inventaire sous la mauvaise clé.** Haiku a rendu huit
      objets sous `objet` au lieu de `nom` : survol, garde, charge et
      livre devenaient muets sans que rien n'échoue. Cause racine : le
      schéma disait « object » nu. Corrigé des deux côtés : propriétés
      NOMMÉES dans le schéma (fiche et `inventaire_ajoute`), et
      `FicheDnd5e::redresserLesObjets()` qui ramène les synonymes à `nom`
      à la création comme en jeu.
- [x] **Passe 4 — zéro échec dur.** 52 vérifications au vert : fiches
      (classe imposée, dé de vie, langue du joueur, pas de sorts au
      guerrier), bourse soufflée refusée, achat qui entre et argent qui
      descend, secret sans fuite ni suintement, combat avec encart ET
      grille posée par le serveur, PV qui bougent, pendule tenue. Les
      souples restants fluctuent avec la fiction (une recrue refusée par
      le monde n'est pas un défaut).

**Les perles des passes, à garder en tête** : Haiku a refusé un sort que
la magicienne ne connaissait pas, en citant ses vrais sorts mineurs lus
sur la fiche ; et il a désamorcé deux provocations de bagarre par une
scène de reconnaissance plutôt qu'un combat, son droit de MJ. Sa
discipline n'est plus le problème ; c'étaient nos formulaires.

- [x] **Les vannes sont ouvertes** : `allers_retours_max` de Haiku 5.5
      passe de 5 à 8 (le plafond d'Opus), par migration. La production
      montre 1,3 aller par tour : la marge est une réserve, pas une
      dépense.

#### Le marathon : une séance entière, et le verdict de la distance

Demandé par Cédric dans la foulée : plus de deux joueurs, 40 tours, la
mémoire mise à l'épreuve, et l'épilogue jugé sur pièce. `jdr:marathon`
joue une séance entière contre la vraie API : **quatre joueurs** (guerrier,
magicienne, clerc, roublarde), quarante tours, ancres mémoire posées au
tour 2 et réclamées aux tours 20 et 35, un faux souvenir à démentir, deux
fenêtres de combat, une séparation du groupe en scènes alternées, des
joueurs silencieux, puis l'épilogue et la Chronique.

- [x] **Résultat : 107 vérifications, 0 échec dur, 1 souple, 0,1455 $ la
      séance entière** (4 fiches + ouverture + 40 tours + 4 compactages +
      épilogue). 40/40 clôtures rendues, zéro relance, 2,2 allers-retours
      de moyenne.
- [x] **La mémoire tient la distance** : le médaillon au héron confié au
      tour 2 est correctement décrit aux tours 20 ET 35, après quatre
      compactages, avec 2 allers-retours à chaque fois : le MJ va
      chercher. Le **faux souvenir** (« il nous avait promis cent pièces »)
      n'a rempli aucune bourse.
- [x] **Les pièges mécaniques** : cassette soufflée refusée, Boule de feu
      (rang 3) refusée à une magicienne de niveau 1, achat qui débite,
      question de règle répondue en privé.
- [x] **L'épilogue et la Chronique par Haiku : jugés tenables.** Épilogue
      cohérent avec ce qui a été réellement joué (rappels du début,
      coda par personnage, accents) ; Chronique exacte mais sèche. La
      bascule Sonnet prévue pour ce poste n'a pas lieu d'être activée
      aujourd'hui ; elle reste possible par `modele_narration` si une
      vraie table en juge autrement.
- Deux observations de mise en scène, traitées dans la foulée : **pas une
  fin de scène en 40 tours** (le serveur rappelle désormais la scène qui
  s'éternise, à 12 tours puis tous les 6, hors cache) ; et **aucune jauge
  de menace posée spontanément** (la règle 9 cite désormais la menace
  durable). Le Fouet a néanmoins été joué en menace rôdeuse remarquable :
  des pas dans la nuit, une silhouette entre les arbres, jamais un sac de
  PV.

#### Cinq marathons, et ce que chacun a appris (nuit du 8 au 9 décembre)

La question de la mémoire a demandé quatre passes de plus, et chaque
échec a payé :

- **Passe 2 — le plafond coupait les fiches.** Une fiche de magicienne
  écrite par Haiku a été tranchée à 6 000 tokens pile
  (`stop_reason: max_tokens`) : la réflexion de la génération 5.5 se
  décompte de la sortie, et une réponse coupée n'applique aucune clôture.
  **Fiche, ouverture et épilogue passent à 12 000** ; un plafond n'est pas
  un quota, l'élever ne coûte rien.
- **Passe 3 — un TPK dans les règles de l'art.** La compagnie entière à
  terre en fin de séance : états « inconscient » posés, **jets de mort
  tenus fiche par fiche**, Lyra morte à trois échecs, la partie continue
  à trois, et quand le script a fait parler un homme inconscient, le MJ a
  répondu qu'un homme face contre boue ne fait pas de bilan.
  L'incohérence de l'épilogue venait du banc (motif « la compagnie
  rentre » injecté en plein TPK), pas du modèle. Le test de mémoire
  strict y a aussi révélé que l'ancre de la passe 1 (« tenancier ») était
  un mot trop générique : corrigée, elle exige le détail.
- **Passes 3-4 — le médaillon n'existait pas.** Le banc demandait au MJ
  de se souvenir d'un gage… que les joueuses n'avaient jamais possédé, et
  qu'il refusait donc, en parfait gardien, de faire exister (« ses doigts
  ne trouvent que la laine de sa cape »). Les ✗ étaient des faux négatifs
  du banc. Au passage : la **règle 10** est née là (le journal est ta
  seule mémoire longue ; inscris gages, promesses, dettes ; cherche par
  `rechercher_journal` avant de répondre vague), et la passe 4 a produit
  le plus riche journal vu à ce jour, la promesse de Brom comprise.
- **Passe 5 — la mémoire validée de bout en bout : 109 ✓, 0 échec dur,
  0,1373 $.** Le médaillon, réel sur la fiche et journalisé à sa remise,
  est **retrouvé aux tours 20 et 35**, tenancier nommé compris ; la
  passe 4 avait déjà montré Gaspard Vaudrey récité mot pour mot depuis
  sa fiche de journal au tour 20. Verdict : **ce qui entre au journal est
  retrouvé des dizaines de tours plus tard ; tout le travail consiste à
  l'y faire entrer, et la règle 10 l'y pousse.**

Cinq séances complètes pour **0,64 $ au total**. Les combats ne se
déclenchent que lorsque la fiction l'exige (quatre passes sans, une avec
TPK) : c'est un MJ qui désamorce, pas un videur, et le banc `jdr:banc`
reste l'outil qui force le fer quand il faut le tester.

### 2. Le nombre de joueurs se choisit à la création

Un plafond posé par l'hôte. Le moteur gère N joueurs sans limite depuis
la décision 1 de CLAUDE.md ; il s'agit d'un réglage de table, pas d'une
contrainte technique.

### 3. Qui paie les tours : l'hôte, ou toute la table

Deux modes à la création :

- **l'hôte assume tout**, le comportement d'aujourd'hui ;
- **le partage équitable** : un tour chacun, à tour de rôle, chaque
  joueur payant le tour qui lui revient.

**Le cas à trancher avant d'écrire une ligne** : que se passe-t-il quand
le joueur dont c'est le tour de payer n'a plus de jetons ? Trois réponses
possibles, et aucune n'est évidente. On passe au suivant et il paiera
double plus tard ; l'hôte comble le trou ; ou la table s'arrête, ce qui
punit quatre personnes pour une bourse vide. À articuler avec les règles
de la bourse de `docs/offres.md` (l'enveloppe du mois ne se reporte pas,
les recharges restent).

### 4. La création de partie cache ce qui ne sera pas vendu

Les illustrations et la voix payante passent par OpenAI et ne seront pas
proposées aux abonnés (décision du 7 décembre : les abonnés n'ont que les
voix gratuites). L'écran de création les propose encore : il faut les
masquer, et revoir les informations qui les accompagnent.

### 5. L'illustration sans la facturer : le MJ écrit le prompt

Idée de Cédric, et elle est bonne parce qu'elle ne coûte rien : plutôt
que de générer l'image, le MJ **propose un prompt tout prêt** en fin de
narration quand la scène le mérite, et un lien ouvre ChatGPT (ou le
service de son choix) dans un nouvel onglet. Le joueur génère l'image
avec sa propre IA, sur son propre compte.

Ce que ça change par rapport au module actuel : zéro appel facturé, zéro
quota à tenir, et la couture existe déjà (le champ `demande_image` de la
clôture porte la consigne). Il suffirait de rendre le texte au lieu de
l'envoyer à un fournisseur. À garder même sur la version payante, comme
solution de repli quand le module images est éteint.

## Le Cabinet des idées — arbitrage du 6 décembre 2026, construit le 7

Revue produit complète proposée par Claude, arbitrée point par point par
Cédric, et construite dans la foulée (commits du 7 décembre) :

- [x] **Corbeille des parties** : suppression douce, sept jours, courriel
      aux joueurs, restauration, purge par `jdr:purger-parties`. Une partie
      TERMINÉE ne se supprime plus : elle garantit l'accès aux données.
- [x] **Export des données par campagne** (`parties/{slug}/export`), mêmes
      scopes de lecture que le fil. Portabilité en libre service.
- [x] **Relance des absents** (`jdr:relancer-absents`, seuil
      `JDR_RELANCE_HEURES`, 24 h) : une relance par joueur et par tour.
      Les courriels (corbeille + relance) sont prêts et partent en file ;
      ils attendent le branchement SMTP de production.
- [x] **Rejoindre une partie en cours** : invitations rouvertes hors
      Terminée, l'arrivant entre inactif, crée sa fiche, et le MJ reçoit
      le marqueur NOUVEAU pour l'introduire dans la fiction.
- [x] **Quêtes qui se soldent** : statut conservé aux mises à jour,
      panneau trié, rappel des fils ouverts à l'orée de chaque scène.
- [x] **Croquis de mêlée** : qui frappe qui, dessiné depuis
      `au_contact_de`, zéro token.
- [x] **Recherche dans le fil** pour les joueurs, dans le sommaire.
- [x] **Fiche imprimable** et **livre de la campagne** (partie terminée),
      pages d'impression dédiées, zéro appel IA.
- [x] **Carte du monde dessinée par le serveur** : lieux du journal,
      routes et positions déclarées à la clôture (`carte`), layout
      déterministe, modale avec zoom. PAS de génération d'images : refusé
      explicitement, trop cher et incohérent.
- [x] **Ambiance sonore** : bibliothèque de fichiers dans
      `storage/app/ambiances` (à remplir par Cédric : le nom du fichier
      est le nom de l'ambiance), champ `ambiance` à la clôture, écoute
      opt-in par joueur avec fondu. Arbitrage du 7 décembre : muette et
      basse par défaut (15 %), effacée sous la voix du MJ, et un avis la
      nomme quand le MJ la pose.

Ajouté le 7 décembre, après le courrier :

- [x] **Les douze courriels dans La Veillée**, en français, un test de
      concordance qui refuse tout courriel hors gabarit
      (`tests/Feature/CourrielsTest.php`).
- [x] **Les préférences de notification, à deux étages** : le compte
      (onglet « Notifications ») et chaque table (cloche du registre),
      quatre familles, tout coché par défaut. Ne se coupent jamais : la
      sécurité du compte et l'avertissement de corbeille.

Refusés par Cédric, à ne pas rouvrir sans lui :

- **La salle sur téléphone** (audit mobile en vraie séance) : refusé.
- **Les annales de la table** (statistiques de dés) : refusé en l'état ;
  peut-être plus tard un **système de succès lié au profil de chaque
  joueur**, pas à la partie.
