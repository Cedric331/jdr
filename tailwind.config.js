import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    // Pilote par une classe sur <html> et non par la preference systeme
    // seule : le joueur doit pouvoir choisir, et son choix doit survivre au
    // rechargement.
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
        // Les .js aussi : le registre des systemes y choisit des largeurs
        // de page. Sans cette ligne, une classe qui n'existe nulle part
        // dans un .vue n'est jamais generee, et la page s'affiche sans
        // elle, en silence, uniquement apres compilation.
        './resources/js/**/*.js',
    ],

    theme: {
        extend: {
            fontFamily: {
                // Aucune police distante : l'application tourne en local, et
                // une partie peut se jouer sans accès à Internet côté
                // navigateur. Ces piles n'ont rien à télécharger, donc rien
                // à attendre et aucun saut de mise en page au chargement.
                sans: [
                    'ui-sans-serif',
                    'system-ui',
                    '-apple-system',
                    'Segoe UI',
                    'Roboto',
                    'Helvetica Neue',
                    'Arial',
                    ...defaultTheme.fontFamily.sans.slice(-4),
                ],
                // La narration se LIT. Une serif de lecture change tout sur
                // deux paragraphes ; sans elle, `font-serif` retombait sur
                // Times New Roman.
                serif: [
                    'Iowan Old Style',
                    'Palatino Linotype',
                    'Palatino',
                    'Book Antiqua',
                    'Georgia',
                    'Cambria',
                    ...defaultTheme.fontFamily.serif,
                ],
            },

            colors: {
                // Le fond de page : un stone-50 réchauffé. Du blanc pur
                // fatigue sur une soirée de lecture.
                parchemin: {
                    50: '#fdfbf7',
                    100: '#f8f4ec',
                    200: '#efe7d9',
                },

                // Le pendant sombre : une encre chaude, pas un gris bleute.
                // Une veillee se joue a la lumiere d'une bougie, pas sous un
                // ecran de terminal.
                encre: {
                    700: '#2b2724',
                    800: '#201d1b',
                    900: '#171412',
                    950: '#100e0d',
                },

                // Le laiton des filets et des ornements. Il ne sert JAMAIS a
                // un texte courant : c'est la ligne tiree a la regle sur une
                // feuille de personnage, pas une couleur de lecture. L'ambre
                // reste la seule couleur d'accent, celle qui dit « ici ».
                laiton: {
                    300: '#d8c7a4',
                    400: '#bda270',
                    500: '#9c8350',
                    600: '#7a653c',
                    700: '#584829',
                },

                // La cire a cacheter. Reservee a ce qui ne se defait pas :
                // supprimer une partie, clore une histoire. Une couleur qui
                // ne sert qu'a cela garde son pouvoir d'arret.
                cire: {
                    400: '#b4493f',
                    500: '#9a3a31',
                    600: '#7e2d26',
                    700: '#5f211c',
                },
            },

            boxShadow: {
                // Un filet interieur d'un pixel, double du bord : c'est le
                // trait a l'encre d'une feuille imprimee, et c'est ce qui
                // distingue une carte dessinee d'un rectangle gris.
                feuille:
                    'inset 0 0 0 1px rgba(255,255,255,0.55), 0 1px 2px rgba(60,46,28,0.06), 0 8px 24px -12px rgba(60,46,28,0.18)',
                'feuille-sombre':
                    'inset 0 0 0 1px rgba(255,255,255,0.035), 0 1px 2px rgba(0,0,0,0.3), 0 10px 30px -14px rgba(0,0,0,0.6)',
            },

            maxWidth: {
                // Largeur de lecture confortable pour la narration : au-delà,
                // l'œil perd sa ligne en revenant à gauche.
                lecture: '68ch',
            },

            keyframes: {
                apparait: {
                    '0%': { opacity: '0', transform: 'translateY(4px)' },
                    '100%': { opacity: '1', transform: 'translateY(0)' },
                },

                // Un de qui roule, pas une roue qui tourne : il hesite au
                // quart de tour, comme un de qui retombe sur une arete avant
                // de basculer. Une rotation reguliere se lit comme un
                // chargement de navigateur, pas comme un jet.
                roule: {
                    '0%': { transform: 'rotate(0deg) scale(1)' },
                    '25%': { transform: 'rotate(105deg) scale(0.94)' },
                    '50%': { transform: 'rotate(180deg) scale(1)' },
                    '75%': { transform: 'rotate(285deg) scale(0.94)' },
                    '100%': { transform: 'rotate(360deg) scale(1)' },
                },
            },

            animation: {
                apparait: 'apparait 0.35s ease-out',
                // Plus lent que `animate-pulse` : un curseur qui clignote
                // vite donne une impression d'urgence pendant que le MJ
                // écrit, alors qu'il faut au contraire inviter à lire.
                'pulse-slow': 'pulse 2.4s cubic-bezier(0.4, 0, 0.6, 1) infinite',
                roule: 'roule 2.8s cubic-bezier(0.45, 0, 0.55, 1) infinite',
            },
        },
    },

    plugins: [forms],
};
