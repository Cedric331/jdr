<script setup>
import BasculeTheme from '@/Components/BasculeTheme.vue';
import Dropdown from '@/Components/Dropdown.vue';
import Logo from '@/Components/Logo.vue';
import BosquetDePins from '@/Components/Gravures/BosquetDePins.vue';
import DesSurTable from '@/Components/Gravures/DesSurTable.vue';
import EpeesCroisees from '@/Components/Gravures/EpeesCroisees.vue';
import RoseDesVents from '@/Components/Gravures/RoseDesVents.vue';
import TeteDeDragon from '@/Components/Gravures/TeteDeDragon.vue';
import TraceDeRoute from '@/Components/Gravures/TraceDeRoute.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavLink from '@/Components/NavLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

/**
 * La largeur du gabarit, barre de navigation comprise.
 *
 * Une page plus large que son bandeau de titre donne un contenu qui
 * déborde de son propre en-tête : la chrome suit donc la page, au lieu de
 * rester seule à sa largeur d'origine. Les pages qui ne disent rien
 * gardent la colonne de lecture habituelle.
 */
defineProps({
    largeur: { type: String, default: 'max-w-7xl' },
});

const menuOuvert = ref(false);

const page = usePage();

/** Les messages de confirmation et d'erreur passent par la session. */
const succes = computed(() => page.props.flash?.succes ?? null);
const erreur = computed(() => page.props.flash?.erreur ?? null);
</script>

<template>
    <div class="grain-papier min-h-screen bg-parchemin-100 dark:bg-encre-950">
        <!-- Le bord de la carte : les marges connectées sont UN SEUL
             dessin, comme le voyage de l'accueil mais dans l'écran et non
             dans la page, puisque ce calque est fixe. La route part de la
             rose des vents, descend la marge ouest en passant un bosquet,
             traverse les épées croisées, longe le bas de l'écran et
             s'achève aux dés ; la tête de dragon surveille l'est. Un jeu
             différent du voyage de l'accueil, en filigrane au trait,
             derrière tout, et seulement quand l'écran a de vraies marges.
             La salle de jeu a son propre gabarit et n'en reçoit rien : en
             séance, rien ne décore. -->
        <div
            class="pointer-events-none fixed inset-0 hidden overflow-hidden xl:block"
            aria-hidden="true"
        >
            <TraceDeRoute
                trace="M6 32 C3 42 8 52 5 62 C3 70 3 76 6 81 C10 89 24 93 42 95 C62 97 78 95 87 90"
                class="text-laiton-600/40 dark:text-laiton-400/25"
            />
            <RoseDesVents
                class="absolute left-8 top-24 w-28 text-laiton-600/[0.16] dark:text-laiton-400/[0.11]"
            />
            <BosquetDePins
                class="absolute left-5 top-[46%] w-16 text-laiton-600/[0.12] dark:text-laiton-400/[0.08]"
            />
            <EpeesCroisees
                class="absolute -left-4 bottom-16 w-44 text-laiton-600/[0.14] dark:text-laiton-400/[0.09]"
            />
            <TeteDeDragon
                class="absolute -right-4 top-32 w-44 text-laiton-600/[0.14] dark:text-laiton-400/[0.09]"
            />
            <DesSurTable
                class="absolute bottom-8 right-6 w-48 text-laiton-600/[0.12] dark:text-laiton-400/[0.07]"
            />
        </div>

        <nav
            class="linteau relative border-b border-parchemin-200 bg-parchemin-50/90 backdrop-blur dark:border-encre-700 dark:bg-encre-900/90"
        >
            <!-- Le filet de laiton sous la barre : un trait tire a la regle,
                 qui dit « document » la ou une simple bordure dit « bloc ». -->
            <span
                class="absolute inset-x-0 bottom-0 h-px bg-gradient-to-r from-transparent via-laiton-400/60 to-transparent dark:via-laiton-600/60"
                aria-hidden="true"
            ></span>
            <div class="mx-auto px-4 sm:px-6 lg:px-8" :class="largeur">
                <div class="flex h-16 justify-between">
                    <div class="flex">
                        <!-- La meme marque qu'a l'entree du site : un de,
                             et le nom. Une table de jeu de role n'a pas
                             besoin d'autre chose, mais elle a besoin que ce
                             soit le meme partout. -->
                        <Link
                            :href="route('parties.index')"
                            class="group flex shrink-0 items-center gap-2.5"
                        >
                            <Logo
                                class="h-6 w-6 text-laiton-500 transition group-hover:text-laiton-400 dark:text-laiton-400"
                            />
                            <span class="titre-ouvrage text-lg">
                                La table
                            </span>
                        </Link>

                        <div class="hidden sm:-my-px sm:ms-10 sm:flex sm:gap-8">
                            <NavLink
                                :href="route('parties.index')"
                                :active="route().current('parties.*')"
                            >
                                Mes parties
                            </NavLink>
                        </div>
                    </div>

                    <div
                        class="hidden sm:ms-6 sm:flex sm:items-center sm:gap-1"
                    >
                        <BasculeTheme />

                        <Dropdown align="right" width="48">
                            <template #trigger>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-stone-600 transition hover:bg-parchemin-100 hover:text-stone-900 focus:outline-none dark:text-stone-400 dark:hover:bg-encre-700 dark:hover:text-stone-100"
                                >
                                    {{ $page.props.auth.user.name }}
                                    <svg
                                        class="h-4 w-4"
                                        xmlns="http://www.w3.org/2000/svg"
                                        viewBox="0 0 20 20"
                                        fill="currentColor"
                                        aria-hidden="true"
                                    >
                                        <path
                                            fill-rule="evenodd"
                                            d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                            clip-rule="evenodd"
                                        />
                                    </svg>
                                </button>
                            </template>

                            <template #content>
                                <DropdownLink :href="route('profile.edit')">
                                    Mon compte
                                </DropdownLink>
                                <!-- Filament vit hors d'Inertia : une visite
                                     SPA recevrait sa page entiere et
                                     l'afficherait dans la modale d'erreur.
                                     Un vrai lien, et un nouvel onglet : on
                                     administre A COTE de la partie. -->
                                <a
                                    v-if="$page.props.auth.user.is_admin"
                                    href="/admin"
                                    target="_blank"
                                    rel="noopener"
                                    class="block w-full px-4 py-2 text-start text-sm leading-5 text-stone-700 transition hover:bg-parchemin-100 focus:bg-parchemin-100 focus:outline-none dark:text-stone-300 dark:hover:bg-encre-700"
                                >
                                    Administration
                                    <span aria-hidden="true">&nbsp;↗</span>
                                </a>
                                <DropdownLink
                                    :href="route('logout')"
                                    method="post"
                                    as="button"
                                >
                                    Se déconnecter
                                </DropdownLink>
                            </template>
                        </Dropdown>
                    </div>

                    <div class="-me-2 flex items-center gap-1 sm:hidden">
                        <BasculeTheme />

                        <button
                            type="button"
                            class="inline-flex items-center justify-center rounded-md p-2 text-stone-500 transition hover:bg-parchemin-100 hover:text-stone-800 focus:outline-none dark:text-stone-400 dark:hover:bg-encre-700 dark:hover:text-stone-200"
                            :aria-expanded="menuOuvert"
                            aria-label="Menu"
                            @click="menuOuvert = !menuOuvert"
                        >
                            <svg
                                class="h-6 w-6"
                                stroke="currentColor"
                                fill="none"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <path
                                    v-if="!menuOuvert"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M4 6h16M4 12h16M4 18h16"
                                />
                                <path
                                    v-else
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M6 18L18 6M6 6l12 12"
                                />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>

            <div v-show="menuOuvert" class="sm:hidden">
                <div class="space-y-1 pb-3 pt-2">
                    <ResponsiveNavLink
                        :href="route('parties.index')"
                        :active="route().current('parties.*')"
                    >
                        Mes parties
                    </ResponsiveNavLink>
                </div>

                <div
                    class="border-t border-parchemin-200 pb-1 pt-4 dark:border-encre-700"
                >
                    <div class="px-4">
                        <div
                            class="text-base font-medium text-stone-800 dark:text-stone-200"
                        >
                            {{ $page.props.auth.user.name }}
                        </div>
                        <div class="text-sm text-stone-500 dark:text-stone-400">
                            {{ $page.props.auth.user.email }}
                        </div>
                    </div>

                    <div class="mt-3 space-y-1">
                        <ResponsiveNavLink :href="route('profile.edit')">
                            Mon compte
                        </ResponsiveNavLink>
                        <!-- Meme raison qu'en haut : Filament vit hors
                             d'Inertia, le lien doit etre un vrai lien. -->
                        <a
                            v-if="$page.props.auth.user.is_admin"
                            href="/admin"
                            target="_blank"
                            rel="noopener"
                            class="block w-full border-l-4 border-transparent py-2 pe-4 ps-3 text-start text-base font-medium text-stone-600 transition hover:border-parchemin-200 hover:bg-parchemin-100 hover:text-stone-900 focus:outline-none dark:text-stone-400 dark:hover:bg-encre-700 dark:hover:text-stone-100"
                        >
                            Administration
                            <span aria-hidden="true">&nbsp;↗</span>
                        </a>
                        <ResponsiveNavLink
                            :href="route('logout')"
                            method="post"
                            as="button"
                        >
                            Se déconnecter
                        </ResponsiveNavLink>
                    </div>
                </div>
            </div>
        </nav>

        <header
            v-if="$slots.header"
            class="border-b border-parchemin-200 dark:border-encre-700"
        >
            <div class="mx-auto px-4 py-6 sm:px-6 lg:px-8" :class="largeur">
                <slot name="header" />
            </div>
        </header>

        <!-- Les retours d'action s'affichent ici, une fois pour toute
             l'application : sans cela, chaque page devait les gérer et la
             plupart ne le faisaient pas. -->
        <div
            v-if="succes || erreur"
            class="mx-auto px-4 pt-4 sm:px-6 lg:px-8"
            :class="largeur"
        >
            <p
                class="feuille animate-apparait border-l-[3px] px-4 py-3 text-sm"
                :class="
                    succes
                        ? 'border-l-lierre-600 text-lierre-700 dark:text-lierre-400'
                        : 'border-l-cire-500 text-cire-700 dark:text-cire-400'
                "
                role="status"
            >
                {{ succes ?? erreur }}
            </p>
        </div>

        <main>
            <slot />
        </main>

        <!-- Les pages légales n'étaient accessibles qu'aux visiteurs : un
             joueur connecté ne repasse jamais par l'accueil, il doit pouvoir
             relire ce qu'il a accepté sans se déconnecter. -->
        <footer class="relative mx-auto px-4 pb-6 pt-10 sm:px-6 lg:px-8">
            <p class="text-center text-xs text-stone-400 dark:text-stone-600">
                <Link
                    :href="route('mentions-legales')"
                    class="rounded underline-offset-2 transition hover:underline"
                >
                    Mentions légales
                </Link>
                <span class="px-1" aria-hidden="true">·</span>
                <Link
                    :href="route('confidentialite')"
                    class="rounded underline-offset-2 transition hover:underline"
                >
                    Confidentialité
                </Link>
                <span class="px-1" aria-hidden="true">·</span>
                <Link
                    :href="route('conditions-generales')"
                    class="rounded underline-offset-2 transition hover:underline"
                >
                    Conditions d'utilisation
                </Link>
                <span class="px-1" aria-hidden="true">·</span>
                <Link
                    :href="route('conditions-de-vente')"
                    class="rounded underline-offset-2 transition hover:underline"
                >
                    Conditions de vente
                </Link>
            </p>
        </footer>
    </div>
</template>
