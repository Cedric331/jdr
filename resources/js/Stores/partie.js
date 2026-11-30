import { defineStore } from 'pinia';

/**
 * État d'une partie côté navigateur.
 *
 * Tout ce qui arrive par Reverb passe ici : le reste de l'interface ne fait
 * que lire. Un seul store par partie, créé à l'entrée dans la salle et
 * détruit à la sortie.
 */
export const usePartieStore = defineStore('partie', {
    state: () => ({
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
        fiches: {},
    }),

    getters: {
        /**
         * Le fil principal, dans l'ordre où les choses se sont produites.
         *
         * Messages, jets de dés et illustrations sont trois flux distincts
         * côté serveur, mais une seule histoire côté joueur. Les règles
         * demandent que chaque jet soit affiché : il doit donc apparaître
         * à sa place, entre l'action qui l'a provoqué et la narration qui
         * en découle — pas dans un panneau à côté.
         *
         * Le hors-jeu a son propre onglet : il n'entre pas ici.
         */
        fil: (state) => {
            const entrees = [
                ...state.messages
                    .filter((m) => m.canal !== 'hors_jeu')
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

                // À la même seconde, l'ordre d'arrivée fait foi : un jet et
                // la narration qui le commente portent souvent le même
                // horodatage.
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
        initialiser({ partieId, messages, tour, joueurs, jets, images }) {
            this.partieId = partieId;
            this.messages = messages ?? [];
            this.tour = tour ?? null;
            this.joueurs = joueurs ?? [];
            this.jets = jets ?? [];
            this.images = images ?? [];
        },

        ajouterMessage(message) {
            // La diffusion temps réel peut doubler un message déjà rendu
            // par la réponse Inertia : on dédoublonne sur l'identifiant.
            if (this.messages.some((m) => m.id === message.id)) {
                return;
            }

            this.messages.push(message);
        },

        majTour(tour) {
            this.tour = tour;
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
            if (!image?.url || this.images.some((i) => i.id === image.id)) {
                return;
            }

            this.images.push(image);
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
                    if (e.message.auteurType === 'mj') {
                        this.narrationEnCours = '';
                        this.mjEcrit = false;
                    }

                    this.ajouterMessage(e.message);
                })
                .listen('.tour.change', (e) => this.majTour(e.tour))
                .listen('.joueur.pret', (e) => this.majTour(e.tour))
                .listen('.narration.morceau', (e) => this.ajouterMorceau(e))
                .listen('.des.lances', (e) => this.ajouterJet(e.jet))
                .listen('.image.prete', (e) => this.ajouterImage(e.image))
                .listen('.fiche.modifiee', (e) => this.majFiche(e.personnage));

            window.Echo.private(`${this.canalEcoute}.user.${userId}`).listen(
                '.message.prive',
                (e) => this.ajouterMessage(e.message),
            );
        },

        arreter() {
            if (!window.Echo || !this.canalEcoute) {
                return;
            }

            window.Echo.leave(this.canalEcoute);
            this.canalEcoute = null;
        },
    },
});
