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
                // Le fond de page : un vrai parchemin, pas un blanc casse.
                // La refonte « La Veillee » (6 decembre 2026) a assume la
                // teinte : c'est elle qui donne la matiere que l'ancien
                // fond, trop proche du blanc, laissait vide.
                parchemin: {
                    50: '#fbf6ea',
                    100: '#f0e7d3',
                    200: '#e2d4b6',
                    300: '#d2bf98',
                },

                // Le pendant sombre : une encre BRUNE, celle d'une veillee a
                // la bougie. Jamais de gris bleute, c'est la regle de la
                // direction artistique.
                encre: {
                    700: '#3a2e21',
                    800: '#241c13',
                    900: '#1a140e',
                    950: '#120d08',
                },

                // Le laiton des filets et des ornements. Il ne sert JAMAIS a
                // un texte courant : c'est la ligne tiree a la regle sur une
                // feuille de personnage, pas une couleur de lecture. A la
                // veillee, il devient chandelle : plus clair, plus dore.
                laiton: {
                    300: '#e8cd92',
                    400: '#d8a54e',
                    500: '#b8842e',
                    600: '#8f6320',
                    700: '#6b4a1a',
                },

                // Le gris de l'application n'est pas un gris : c'est une
                // encre delavee. `stone` est remappe en entier vers la gamme
                // chaude, parce que c'est lui que tous les composants
                // emploient pour le texte : un seul point de verite, et
                // toute l'application se rechauffe d'un coup, reglages et
                // pages de compte comprises.
                stone: {
                    50: '#faf5e9',
                    100: '#f1e8d4',
                    200: '#e3d6ba',
                    300: '#d9cbae',
                    400: '#a5916c',
                    500: '#82704f',
                    600: '#67553a',
                    700: '#4d3e29',
                    800: '#35291a',
                    900: '#271e12',
                    950: '#1a1309',
                },

                // La cire a cacheter. Reservee a ce qui ne se defait pas :
                // supprimer une partie, clore une histoire. Une couleur qui
                // ne sert qu'a cela garde son pouvoir d'arret.
                //
                // Les teintes claires (100-300) servent de FOND d'etiquette
                // (« mort », « hostile ») : elles manquaient, les classes
                // echouaient en silence, et « mort » se lisait rouge sur
                // rouge (bug du 8 decembre 2026). Chaque paire fond/texte
                // des etiquettes a ete verifiee au contraste, >= 5:1 dans
                // les deux themes.
                cire: {
                    100: '#f2dcd8',
                    200: '#e5bcb5',
                    300: '#cd8277',
                    400: '#b4493f',
                    500: '#9a3a31',
                    600: '#7e2d26',
                    700: '#5f211c',
                },

                // Le lierre : ce qui est en cours, enregistre, vivant. Les
                // verts d'usine (emerald, green) etaient les dernieres
                // couleurs froides de l'application ; celui-ci est un vert
                // de tapisserie, assourdi, qui tient sur le parchemin comme
                // sur l'encre (Le Seuil, 6 decembre 2026). Les teintes
                // claires portent les fonds d'etiquette, comme pour la cire.
                lierre: {
                    100: '#e6ecdf',
                    200: '#cdd9c2',
                    300: '#abbf9c',
                    400: '#8aa07b',
                    500: '#6b8459',
                    600: '#52673f',
                    700: '#3f5030',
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

                // La flamme de la chandelle. Elle penche et se tasse de
                // facon irreguliere : une oscillation symetrique se lirait
                // comme un metronome, pas comme un feu.
                vacille: {
                    '0%, 100%': { transform: 'scaleY(1) translateX(0)' },
                    '28%': {
                        transform:
                            'scaleY(0.93) translateX(0.6px) rotate(-1.4deg)',
                        opacity: '0.92',
                    },
                    '54%': { transform: 'scaleY(1.05) translateX(-0.5px)' },
                    '76%': {
                        transform:
                            'scaleY(0.96) translateX(0.4px) rotate(1.1deg)',
                        opacity: '0.95',
                    },
                },

                // La lueur autour de la flamme. Elle respire plus lentement
                // que la flamme ne vacille : deux rythmes desynchronises,
                // c'est ce qui fait croire a une vraie lumiere.
                'halo-respire': {
                    '0%, 100%': { opacity: '0.85' },
                    '50%': { opacity: '1' },
                },
            },

            animation: {
                apparait: 'apparait 0.35s ease-out',
                // Plus lent que `animate-pulse` : un curseur qui clignote
                // vite donne une impression d'urgence pendant que le MJ
                // écrit, alors qu'il faut au contraire inviter à lire.
                'pulse-slow': 'pulse 2.4s cubic-bezier(0.4, 0, 0.6, 1) infinite',
                roule: 'roule 2.8s cubic-bezier(0.45, 0, 0.55, 1) infinite',
                vacille: 'vacille 3.4s ease-in-out infinite',
                'halo-respire': 'halo-respire 5s ease-in-out infinite',
            },
        },
    },

    plugins: [forms],
};
