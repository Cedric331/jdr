# En cours — reprise du 4 décembre 2026

Ce fichier est le point de reprise. Il dit ce qui **reste à faire**, avec ce
qu'on sait déjà, pour ne pas avoir à refouiller la conversation. Le compte
rendu du tour complet du 3 décembre reste dans `a-faire.md`, et les décisions
actées dans `CLAUDE.md` ; ici, uniquement le travail ouvert.

## 1. Les « petits bugs à droite à gauche » — à énumérer

Cédric en a relevé plusieurs pendant ses séances du 4 décembre sans les
détailler : **ils n'ont jamais été listés**. C'est le premier point à
reprendre, et il faut partir de sa liste, pas de suppositions.

À lui demander en reprenant : lesquels, sur quel écran, et à quel moment.

## 2. Ce qui est ouvert, et qu'on a constaté soi-même

### 2.1 Le coût des images n'est pas compté — à traiter en premier

Mesuré en production le 4 décembre : **12 images produites, `cost_usd`
cumulé à 0,00 $**. La ligne de tarif `openai | image` existe pourtant dans
`ai_prices`.

Ce n'est pas qu'un chiffre faux au tableau de bord : `ImageService::
budgetAtteint()` additionne ce même `cost_usd`. Tant qu'il vaut zéro, **le
garde-fou du budget images ne peut jamais se déclencher**, et seuls les
quotas en nombre retiennent la dépense. À vérifier dans cet ordre : la ligne
d'`ai_prices` porte-t-elle un prix par image, et que rend
`CostCalculator::cout(provider: 'openai', modele: 'image', images: 1)` ?

### 2.2 La voix gratuite de repli est tombée

`production.WARNING: Service de voix injoignable`, cURL 28, délai de 30 s
dépassé sur `http://tts:5000/synthese`. Le conteneur `tts` tourne et se dit
*healthy*, mais il ne répond pas dans les temps.

Sans conséquence tant que la voix passe par OpenAI (active et vérifiée le
4 décembre), mais **le repli gratuit n'existe plus** : si la clé OpenAI
tombe ou que le plafond mensuel est atteint, la table se retrouve sur la
voix du navigateur, la moins bonne des trois marches.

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
