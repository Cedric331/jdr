import { router } from '@inertiajs/vue3';
import { defineStore } from 'pinia';

// Gestionnaire d'état de connexion, hors du store : une fonction n'a rien à
// faire dans un état réactif, et il faut la même référence pour se détacher.
let surEtatConnexion = null;

/**
 * État d'une partie côté navigateur.
 *
 * Tout ce qui arrive par Reverb passe ici : le reste de l'interface ne fait
 * que lire. Un seul store par partie, créé à l'entrée dans la salle et
 * détruit à la sortie.
 */
export const usePartieStore = defineStore('partie', {
    state: () => ({
        // Le dernier récapitulatif arrivé par Reverb, qui prime sur
        // celui que la page portait à son chargement.
        recapRecu: null,
        partieId: null,
        canalEcoute: null,

        messages: [],
        tour: null,
        joueurs: [],
        enLigne: [],

        // Narration diffusée au fil de l'écriture (phase 2).
        narrationEnCours: '',
        mjEcrit: false,

        jets: [],
        images: [],

        // Une illustration ratée : la seule dépense du jeu dont l'échec
        // n'avait aucun porteur, et qui laissait donc la table attendre.
        incidentImage: null,

        // LA FENÊTRE du fil. Le serveur ne sert que les dix derniers
        // tours : il faut savoir où elle s'arrête pour demander la suite,
        // et s'il reste quelque chose au-dessus.
        filPremierTour: null,
        filDernierTour: null,
        filPlusAncien: false,

        // La fenêtre s'arrête-t-elle AVANT le présent ? Vrai seulement
        // après un saut du sommaire. Sans cette borne, le tour visé
        // devenait un cul-de-sac : il passait pour le dernier de la
        // partie, et redescendre ne menait nulle part.
        filPlusRecent: false,
        filEnChargement: false,

        // Les entrées de journal qui viennent d'arriver, en attente d'être
        // annoncées. Le panneau n'était rafraîchi qu'au chargement de la
        // page : une table a joué trois heures sans voir qu'un carnet se
        // remplissait à côté d'elle.
        journalRecu: null,
        fiches: {},

        // Ce que le serveur tient à la place du MJ. `combat` est nul la
        // plupart du temps : on ne se bat que quelques tours par séance.
        combat: null,
        temps: null,

        // L'ambiance sonore posée par le MJ sur la scène. L'écoute reste
        // un choix par joueur : le store ne dit que le décor.
        ambiance: null,

        // La partie est close : plus de composeur, plus de tour.
        terminee: false,

        // Le temps réel est coupé. Une séance dure deux heures : une
        // micro-coupure Wi-Fi est quasi certaine, et les événements émis
        // pendant la coupure sont PERDUS. Ce drapeau affiche le bandeau,
        // et la salle resynchronise tout au retour.
        connexionPerdue: false,
    }),

    getters: {
        /**
         * Le fil principal, dans l'ordre où les choses se sont produites.
         *
         * Messages, jets de dés et illustrations sont trois flux distincts
         * côté serveur, mais une seule histoire côté joueur. Les règles
         * demandent que chaque jet soit affiché : il doit donc apparaître
         * à sa place, entre l'action qui l'a provoqué et la narration qui
         * en découle, pas dans un panneau à côté.
         *
         * Le hors-jeu a son propre onglet : il n'entre pas ici. Le PRIVÉ
         * non plus, et pour une meilleure raison : noyé entre deux
         * narrations publiques, il ne se distinguait que par une bordure,
         * et rien ne disait assez fort que personne d'autre ne le lisait.
         * Il a sa messagerie, où le secret se voit.
         */
        /** L'échange privé avec le maître du jeu, dans l'ordre. */
        filPrive: (state) =>
            state.messages
                .filter((m) => m.canal === 'prive_mj')
                .sort((a, b) => new Date(a.date) - new Date(b.date)),

        fil: (state) => {
            const entrees = [
                ...state.messages
                    .filter(
                        (m) => m.canal !== 'hors_jeu' && m.canal !== 'prive_mj',
                    )
                    .map((m) => ({
                        type: 'message',
                        cle: `m${m.id}`,
                        date: m.date,
                        donnee: m,
                    })),
                ...state.jets.map((j) => ({
                    type: 'jet',
                    cle: `j${j.id}`,
                    date: j.date,
                    donnee: j,
                })),
                ...state.images
                    .filter((i) => i.url)
                    .map((i) => ({
                        type: 'image',
                        cle: `i${i.id}`,
                        date: i.date,
                        donnee: i,
                    })),
            ];

            return entrees.sort((a, b) => {
                const ecart = new Date(a.date) - new Date(b.date);

                // Les horodatages portent les millisecondes : c'est ce qui
                // remet un jet de dés APRÈS l'action qui l'a provoqué et
                // AVANT la narration qui le commente, alors que les trois
                // tombent dans la même seconde. Le départage par clé n'est
                // plus qu'un garde-fou de déterminisme.
                return ecart !== 0 ? ecart : a.cle.localeCompare(b.cle);
            });
        },

        /** Les seuls messages, pour la lecture à voix haute. */
        messagesDuFil: (state) =>
            state.messages.filter((m) => m.canal !== 'hors_jeu'),

        horsJeu: (state) =>
            state.messages.filter((m) => m.canal === 'hors_jeu'),

        attendus: (state) => state.tour?.attendus ?? [],

        jAiValide: (state) =>
            state.tour?.monStatut === 'valide' ||
            state.tour?.monStatut === 'passe',
    },

    actions: {
        initialiser({
            partieId,
            messages,
            tour,
            joueurs,
            jets,
            images,
            combat,
            temps,
            ambiance,
            terminee,
            filPremierTour,
            filPlusAncien,
        }) {
            this.partieId = partieId;
            this.messages = messages ?? [];
            this.tour = tour ?? null;
            this.joueurs = joueurs ?? [];
            this.jets = jets ?? [];
            this.images = images ?? [];
            this.combat = combat ?? null;
            this.temps = temps ?? null;
            this.ambiance = ambiance ?? null;
            this.terminee = terminee ?? false;
            this.filPremierTour = filPremierTour ?? null;
            this.filPlusAncien = filPlusAncien ?? false;
            this.filDernierTour = null;
            this.filPlusRecent = false;
            this.filEnChargement = false;
        },

        /**
         * REMPLACE la fenêtre du fil, pour un saut du sommaire.
         *
         * On ne préfixe pas : sauter au tour 12 d'une partie qui en compte
         * cent ne doit pas charger les quatre-vingt-huit autres. Le fil
         * montre alors la fenêtre du tour visé, et on remonte ou redescend
         * à partir de là comme partout ailleurs.
         */
        remplacerLeFil({
            messages,
            jets,
            images,
            premierTour,
            dernierTour,
            plusAncien,
            plusRecent,
        }) {
            this.messages = messages ?? [];
            this.jets = jets ?? [];
            this.images = images ?? [];
            this.filPremierTour = premierTour ?? null;
            this.filDernierTour = dernierTour ?? null;
            this.filPlusAncien = plusAncien ?? false;
            this.filPlusRecent = plusRecent ?? false;
        },

        /**
         * Les tours SUIVANTS, quand on redescend après un saut.
         *
         * Symétrique de `prefixerLeFil`, et nécessaire pour la même
         * raison qu'elle : une fenêtre ouverte au milieu de la partie se
         * complète dans les deux sens, sinon elle est une impasse.
         */
        suffixerLeFil({ messages, jets, images, dernierTour, plusRecent }) {
            const neufs = (liste, deja) => {
                const vus = new Set(deja.map((e) => e.id));

                return [...deja, ...liste.filter((e) => !vus.has(e.id))];
            };

            this.messages = neufs(messages ?? [], this.messages);
            this.jets = neufs(jets ?? [], this.jets);
            this.images = neufs(images ?? [], this.images);

            // Nul veut dire qu'il n'y avait plus rien à descendre : on
            // garde la borne, sans quoi le fil redemanderait la même page
            // indéfiniment.
            if (dernierTour != null) this.filDernierTour = dernierTour;

            this.filPlusRecent = plusRecent ?? false;
        },

        /**
         * Les tours PRÉCÉDENTS, arrivés par la route du fil.
         *
         * On préfixe au lieu d'ajouter, et on dédoublonne : un message
         * peut avoir été reçu entre-temps par Reverb, et le fil le trie de
         * toute façon sur l'horodatage.
         */
        prefixerLeFil({ messages, jets, images, premierTour, plusAncien }) {
            const neufs = (liste, deja) => {
                const vus = new Set(deja.map((e) => e.id));

                return [...liste.filter((e) => !vus.has(e.id)), ...deja];
            };

            this.messages = neufs(messages ?? [], this.messages);
            this.jets = neufs(jets ?? [], this.jets);
            this.images = neufs(images ?? [], this.images);

            // `premierTour` nul veut dire qu'il n'y avait plus de tour à
            // remonter : on garde la borne précédente, sans quoi le fil
            // redemanderait la même page indéfiniment.
            if (premierTour != null) this.filPremierTour = premierTour;

            this.filPlusAncien = plusAncien ?? false;
        },

        /**
         * Le combat et la date ne sont pas des messages : ils REMPLACENT ce
         * qui était affiché au lieu de s'empiler dans le fil.
         */
        /**
         * Les entrées qui viennent d'être écrites, empilées.
         *
         * Un tour peut poser un lieu et trois PNJ : ils arrivent dans un
         * seul événement, et la salle en fait un seul avis. L'horodatage
         * donne une clé stable pour l'animation de sortie.
         */
        annoncerLeJournal({ entrees }) {
            if (!entrees?.length) return;

            this.journalRecu = { entrees, recuA: Date.now() };

            // L'événement ne porte que le type et le titre, assez pour
            // l'avis en bas d'écran : le contenu se redemande au serveur.
            // Sans ce rechargement, l'onglet Journal restait figé sur
            // l'état du chargement de la page, et l'avis annonçait des
            // entrées introuvables avant de recharger soi-même.
            router.reload({ only: ['journal'], preserveScroll: true });
        },

        majEtatDeJeu({ combat, temps, ambiance }) {
            this.combat = combat ?? null;
            this.temps = temps ?? null;
            this.ambiance = ambiance ?? null;
        },

        ajouterMessage(message) {
            // La diffusion temps réel peut doubler un message déjà rendu
            // par la réponse Inertia : on dédoublonne sur l'identifiant.
            if (this.messages.some((m) => m.id === message.id)) {
                return;
            }

            // Le récit du MJ arrive en segments et SANS son texte entier :
            // l'envoyer deux fois faisait dépasser la taille maximale d'un
            // message Reverb, qui le refusait alors tout entier, et la
            // table ne voyait rien arriver. On le recolle ici, une fois,
            // pour que plus rien en aval n'ait à savoir d'où il vient.
            this.messages.push(
                message.contenu == null && message.segments?.length
                    ? {
                          ...message,
                          contenu: message.segments
                              .map((part) => part.texte)
                              .join(''),
                      }
                    : message,
            );
        },

        /**
         * Les diffusions temps réel ne portent pas `monStatut` : il est
         * propre à chaque joueur et n'a rien à faire dans un canal partagé.
         * On le conserve donc tant qu'il s'agit du MÊME tour, sinon la
         * validation d'un voisin ferait repasser mon bouton à « pas encore
         * joué » alors que le serveur me sait validé.
         */
        majTour(tour) {
            if (!tour) {
                this.tour = null;
                return;
            }

            const memeTour = this.tour && this.tour.id === tour.id;

            // On FUSIONNE au lieu de remplacer : la page Inertia porte des
            // champs que la diffusion n'a pas (`jAiEcrit`,
            // `jAiParlePublic`, propres a chacun). Remplacer les perdait a
            // la premiere validation d'un voisin : le bouton « Valider »
            // se grisait chez un joueur qui avait pourtant parle.
            this.tour = {
                ...(memeTour ? this.tour : {}),
                ...tour,
                monStatut: memeTour ? this.tour.monStatut : 'en_attente',
            };
        },

        /** Ma propre validation, qui elle me concerne. */
        majMonStatut({ joueur, statut, tour }, moi) {
            this.majTour(tour);

            if (joueur?.id === moi && this.tour) {
                this.tour.monStatut = statut;
            }
        },

        /**
         * Narration diffusée au fil de l'écriture.
         *
         * Le message définitif arrive ensuite par `message.poste` : on vide
         * alors le tampon pour ne pas afficher le texte deux fois.
         */
        ajouterMorceau({ morceau, termine }) {
            if (termine) {
                this.mjEcrit = false;
                this.narrationEnCours = '';
                return;
            }

            this.mjEcrit = true;
            this.narrationEnCours += morceau;
        },

        ajouterJet(jet) {
            if (this.jets.some((j) => j.id === jet.id)) {
                return;
            }

            this.jets.push(jet);
        },

        ajouterImage(image) {
            // Une illustration ratée ne s'affiche pas, mais elle se dit :
            // le joueur vient de lire qu'elle arriverait, et sans ce mot
            // il attendrait indéfiniment une image qui ne viendra pas.
            if (image?.echouee) {
                this.incidentImage =
                    "L'illustration n'a pas pu être produite. La partie continue.";

                return;
            }

            if (!image?.url || this.images.some((i) => i.id === image.id)) {
                return;
            }

            this.incidentImage = null;
            this.images.push(image);
        },

        oublierIncidentImage() {
            this.incidentImage = null;
        },

        majFiche(personnage) {
            this.fiches[personnage.id] = personnage;
        },

        majPresence(utilisateurs) {
            this.enLigne = utilisateurs.map((u) => u.id);
        },

        estEnLigne(userId) {
            return this.enLigne.includes(userId);
        },

        /**
         * Branche les canaux Reverb.
         *
         * Le canal privé ne porte que ce qui est destiné à CE joueur : un
         * message privé du MJ ne transite jamais par le canal partagé.
         */
        ecouter(userId) {
            if (!window.Echo || this.canalEcoute) {
                return;
            }

            this.canalEcoute = `campaign.${this.partieId}`;

            window.Echo.join(this.canalEcoute)
                .here((utilisateurs) => this.majPresence(utilisateurs))
                .joining((u) => this.enLigne.push(u.id))
                .leaving((u) => {
                    this.enLigne = this.enLigne.filter((id) => id !== u.id);
                })
                .listen('.message.poste', (e) => {
                    // Le texte définitif remplace le tampon de diffusion.
                    // Un message SYSTÈME le vide aussi : quand la résolution
                    // échoue en plein flux, c'est lui qui arrive à la place
                    // du texte du MJ, et sans cela « Le maître du jeu
                    // écrit... » restait affiché sous le bandeau d'échec.
                    if (
                        e.message.auteurType === 'mj' ||
                        e.message.auteurType === 'systeme'
                    ) {
                        this.narrationEnCours = '';
                        this.mjEcrit = false;
                    }

                    this.ajouterMessage(e.message);
                })
                .listen('.tour.change', (e) => this.majTour(e.tour))
                .listen('.joueur.pret', (e) => this.majMonStatut(e, userId))
                .listen('.narration.morceau', (e) => this.ajouterMorceau(e))
                .listen('.des.lances', (e) => this.ajouterJet(e.jet))
                .listen('.image.prete', (e) => this.ajouterImage(e.image))
                .listen('.fiche.modifiee', (e) => this.majFiche(e.personnage))
                .listen('.etat.jeu', (e) => this.majEtatDeJeu(e))
                // Le journal s'enrichit sans rien dire. L'événement ne
                // porte que type et titre : le contenu reste au panneau,
                // qui ira le chercher.
                .listen('.journal.enrichi', (e) => this.annoncerLeJournal(e))
                // Le récap est écrit par un job, bien après la réponse de la
                // page : sans ce signal, celui qui l'a demandé ne voyait
                // rien avant de recharger.
                .listen('.recap.pret', (e) => (this.recapRecu = e.recap))
                // L'épilogue est écrit. La salle surveille ce drapeau et
                // redemande la page : c'est le serveur qui décide du reste,
                // composeur coupé, Chronique à confirmer, bandeau de fin.
                .listen('.partie.terminee', () => {
                    this.terminee = true;
                });

            window.Echo.private(`${this.canalEcoute}.user.${userId}`).listen(
                '.message.prive',
                (e) => this.ajouterMessage(e.message),
            );

            this.surveillerLaConnexion();
        },

        /**
         * Suit l'état de la socket.
         *
         * pusher-js retente tout seul : on ne reconnecte rien ici. Mais les
         * événements émis pendant la coupure sont perdus, et sans indicateur
         * le joueur restait devant « le MJ réfléchit... » pour toujours. Le
         * drapeau affiche le bandeau ; la salle, qui le surveille, redemande
         * l'état complet au serveur dès le retour.
         */
        surveillerLaConnexion() {
            const connexion = window.Echo?.connector?.pusher?.connection;

            if (!connexion || surEtatConnexion) {
                return;
            }

            surEtatConnexion = ({ current }) => {
                if (current === 'connected') {
                    this.connexionPerdue = false;
                } else if (
                    ['unavailable', 'failed', 'disconnected'].includes(current)
                ) {
                    this.connexionPerdue = true;
                }
            };

            connexion.bind('state_change', surEtatConnexion);
        },

        arreter() {
            if (!window.Echo || !this.canalEcoute) {
                return;
            }

            if (surEtatConnexion) {
                window.Echo.connector?.pusher?.connection?.unbind(
                    'state_change',
                    surEtatConnexion,
                );
                surEtatConnexion = null;
            }

            window.Echo.leave(this.canalEcoute);
            this.canalEcoute = null;
            this.connexionPerdue = false;
        },
    },
});
