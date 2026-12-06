import '../css/app.css';
import './bootstrap';

import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { createPinia } from 'pinia';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { hydraterDepuisLeCompte } from './Composables/reglagesDuCompte';

// Les reglages d'affichage du COMPTE ecrasent ceux du navigateur, et il
// faut le faire ICI, avant que le composant de page ne soit charge : les
// composables (theme, confort de lecture) lisent localStorage a leur
// initialisation, et une hydratation plus tardive leur arriverait apres.
const racine = document.getElementById('app');

if (racine?.dataset.page) {
    try {
        hydraterDepuisLeCompte(
            JSON.parse(racine.dataset.page).props?.auth?.user,
        );
    } catch {
        // Une page illisible ne doit pas empecher l'application de monter.
    }
}

// Echo est configure dans ./bootstrap : il n'est branche que si Reverb est
// renseigne, pour que l'application reste utilisable sans serveur WebSocket.

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(createPinia())
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});
