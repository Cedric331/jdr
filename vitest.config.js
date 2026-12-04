import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';

/**
 * Les tests qui VOIENT l'interface.
 *
 * Deux regressions sont parties en production en passant le build et les
 * 993 tests PHP : un panneau rogne par un `overflow-hidden`, et un
 * identifiant absent du script d'un composant. Aucun des deux n'echoue a
 * la compilation, aucun des deux ne touche le serveur.
 *
 * On monte donc les composants pour de vrai et on clique dessus. Pas de
 * capture d'ecran : une image demande un oeil humain, une assertion non.
 */
export default defineConfig({
    plugins: [vue()],
    resolve: { alias: { '@': '/var/www/html/resources/js' } },
    test: {
        environment: 'jsdom',
        include: ['tests/Interface/**/*.test.js'],
        // Un avertissement de Vue (propriete inconnue, rendu rate) est la
        // signature exacte du bug qu'on cherche : il doit FAIRE ECHOUER.
        onConsoleLog: (log, type) =>
            !(type === 'stderr' && log.includes('[Vue warn]')),
    },
});
