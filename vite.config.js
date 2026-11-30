import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            input: 'resources/js/app.js',
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],

    // Le serveur de developpement tourne dans un conteneur : il doit ecouter
    // sur toutes les interfaces, mais annoncer `localhost` au navigateur, qui
    // lui est sur la machine hote. Sans `hmr.host`, le rechargement a chaud
    // tente de joindre un nom de conteneur introuvable depuis le navigateur.
    server: {
        host: '0.0.0.0',
        port: 5275,
        strictPort: true,
        hmr: {
            host: 'localhost',
        },
        // Le partage de fichiers Docker ne propage pas toujours les evenements
        // inotify ; le scrutin est plus lent mais fiable.
        watch: {
            usePolling: process.env.VITE_USE_POLLING === '1',
        },
    },
});
