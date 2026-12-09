# Registre des activités de traitement

Tenu au titre de l'article 30 du RGPD. Responsable du traitement :
l'éditeur du site (voir les mentions légales), joignable à l'adresse de
contact configurée (`JDR_CONTACT`). Pas de DPO désigné : la taille du
traitement ne l'exige pas. Dernière mise à jour : 9 décembre 2026.

Ce registre décrit ce que le code fait réellement ; quand le code change,
il doit changer aussi. La page publique `/confidentialite` en est le
reflet lisible par les joueurs, et les deux ne doivent jamais diverger.

## 1. Comptes des joueurs

| | |
|---|---|
| Finalité | Créer et gérer les comptes, authentifier les joueurs |
| Base légale | Exécution du contrat (CGU acceptées à l'inscription) |
| Données | Nom d'affichage, adresse électronique, mot de passe haché, dates d'acceptation des CGU et de déclaration d'âge, date de vérification de l'adresse, préférences de lecture et de notification |
| Personnes | Joueurs inscrits (quinze ans ou plus, déclaration à l'inscription) |
| Destinataires | Aucun tiers |
| Transferts | Aucun |
| Durée | Tant que le compte existe ; suppression en libre service, voir § suppression |

## 2. Contenu de jeu

| | |
|---|---|
| Finalité | Faire vivre les parties : messages, personnages, récits, journal, carnet |
| Base légale | Exécution du contrat |
| Données | Messages (trois canaux), fiches de personnages, réponses de création, carnet personnel, jets de dés, entrées de journal et de chronique |
| Destinataires | Les joueurs de la même table, selon les mêmes règles de visibilité que l'écran (policies) |
| Transferts | Voir traitement n° 3 pour ce qui part à l'IA |
| Durée | La vie de la partie ; corbeille de sept jours à la suppression d'une partie ; une partie terminée est conservée (garantie d'accès aux récits) |

## 3. Narration par IA (Anthropic)

| | |
|---|---|
| Finalité | Produire le récit du maître du jeu, les fiches, résumés et épilogues |
| Base légale | Exécution du contrat (c'est le cœur du service) |
| Données | Actions et messages `public` et `prive_mj`, fiches des personnages, résumés de mémoire. Ne partent JAMAIS : le canal hors-jeu, les carnets personnels, les messages privés entre autres joueurs |
| Destinataire | Anthropic (API Claude), États-Unis |
| Transferts | Clauses contractuelles types intégrées au DPA d'Anthropic. Pas de certification Data Privacy Framework (vérifié en décembre 2026). Les contenus API ne servent pas à l'entraînement selon les conditions commerciales |
| Durée | Chez nous : la vie de la partie. Les compteurs d'usage (`ai_calls` : tokens, coûts, latences) sont conservés sans texte ; le détail d'un appel en échec (`error_payload`) est purgé après 30 jours (`jdr:purger-journaux`) |

## 4. Voix et illustrations (OpenAI), si l'hôte les active

| | |
|---|---|
| Finalité | Lire les narrations à voix haute, illustrer les scènes |
| Base légale | Exécution du contrat ; fonctions activées table par table par l'hôte |
| Données | Le texte des narrations du MJ, les descriptions de scène. Jamais la voix des joueurs (la dictée reste dans le navigateur, API Web Speech) |
| Destinataire | OpenAI, États-Unis |
| Transferts | Clauses contractuelles types du DPA d'OpenAI. Pas de certification DPF (vérifié en décembre 2026) |
| Durée | Audio conservé sept jours sous empreinte du texte (`jdr:purger-voix`) ; images : la vie de la partie |

## 5. Courriels

| | |
|---|---|
| Finalité | Sécurité du compte (mot de passe, vérification d'adresse), vie des tables (invitation, récit commencé, relance, fin, corbeille) |
| Base légale | Exécution du contrat ; intérêt légitime pour les courriels de sécurité, qui ne se coupent pas |
| Données | Adresse, nom, titre de la partie |
| Destinataire | Le fournisseur SMTP de production (à inscrire ici au moment du choix, voir docs/deploiement.md) |
| Durée | Pas de conservation applicative ; préférences par famille et par table (`PreferencesDeNotification`) |

## 6. Journaux techniques et sessions

| | |
|---|---|
| Finalité | Sécurité, diagnostic des pannes |
| Base légale | Intérêt légitime |
| Données | Adresses IP et agent navigateur (sessions, journaux du serveur), événements applicatifs |
| Durée | Logs applicatifs : 14 jours (rotation quotidienne). Sessions : expiration à 7 jours d'inactivité (Redis en production, purge quotidienne de la table en pilote base). Sauvegardes de base : quelques jours |

## 7. Invitations

| | |
|---|---|
| Finalité | Faire entrer un joueur à une table |
| Base légale | Intérêt légitime (l'invité n'a pas encore de compte) |
| Données | Adresse de l'invité (le jeton ne vit en base qu'en empreinte SHA-256), nom de l'hôte |
| Durée | La vie de l'invitation ; les invitations portant l'adresse d'un compte supprimé partent avec lui |

## La suppression d'un compte, ce qu'elle fait vraiment

Documentée parce que c'est la promesse la plus engageante de la page
publique : nom, adresse, carnet et parties en solitaire disparaissent ;
le nom du joueur est retiré des messages système de ses tables ; ses
messages lus par d'autres restent, anonymisés (clé étrangère à NULL) ;
ses personnages deviennent des PNJ menés par le MJ ; ses tables passent à
un autre joueur ; les invitations à son adresse sont supprimées. Le tout
vit dans `HospitaliteService` et il est testé.

## 8. Paiement et facturation (boutique, construite le 9 décembre 2026)

| | |
|---|---|
| Finalité | Vendre les abonnements et recharges de tours, tenir la comptabilité |
| Base légale | Exécution du contrat (CGV) ; obligation légale pour la conservation des pièces comptables |
| Données | Chez Stripe : carte, adresse de facturation, courriel. Chez nous : identifiant client Stripe, état de l'abonnement, grand livre des jetons (`jeton_mouvements`, références de factures et sessions) |
| Destinataire | Stripe (Irlande / États-Unis), sous-traitant de paiement |
| Transferts | Clauses contractuelles types du DPA de Stripe |
| Durée | Grand livre et références : 10 ans (pièces comptables, art. L123-22 code de commerce) ; l'état d'abonnement, la vie du compte |

Le numéro de carte ne transite jamais par nos serveurs (Stripe Checkout).
Le renoncement au droit de rétractation est exigé avant chaque paiement
(case à cocher, validée côté serveur). Reste à faire à l'ouverture de la
boutique : clés Stripe, identité professionnelle dans les mentions légales
(`JDR_EDITEUR_*`), adhésion à un médiateur de la consommation
(`JDR_MEDIATEUR_*`).

## Ce qui n'existe pas, et qu'il faudra inscrire ici le jour venu

- **Transcription vocale côté serveur** : l'interface existe
  (`TranscriptionProvider`) mais seul le fournisseur nul est branché.
  Si un service payant est branché un jour, la page de confidentialité
  et ce registre doivent changer AVANT la mise en service.
- **Mesure d'audience** : aucune, et la page publique le promet.
