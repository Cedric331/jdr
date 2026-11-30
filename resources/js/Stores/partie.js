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
    }),

    getters: {
        /** Messages du fil principal : le hors-jeu a son propre onglet. */
        fil: (state) =>
            state.messages.filter((m) => m.canal !== 'hors_jeu'),

        horsJeu: (state) => state.messages.filter((m) => m.canal === 'hors_jeu'),

        attendus: (state) => state.tour?.attendus ?? [],

        jAiValide: (state) =>
            state.tour?.monStatut === 'valide' || state.tour?.monStatut === 'passe',
    },

    actions: {
        initialiser({ partieId, messages, tour, joueurs }) {
            this.partieId = partieId;
            this.messages = messages ?? [];
            this.tour = tour ?? null;
            this.joueurs = joueurs ?? [];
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
                .listen('.message.poste', (e) => this.ajouterMessage(e.message))
                .listen('.tour.change', (e) => this.majTour(e.tour))
                .listen('.joueur.pret', (e) => this.majTour(e.tour));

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
