<script setup>
import BasculeTheme from '@/Components/BasculeTheme.vue';
import Dropdown from '@/Components/Dropdown.vue';
import Logo from '@/Components/Logo.vue';
import DesSurTable from '@/Components/Gravures/DesSurTable.vue';
import EpeesCroisees from '@/Components/Gravures/EpeesCroisees.vue';
import TeteDeDragon from '@/Components/Gravures/TeteDeDragon.vue';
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
        <!-- Les marges des pages connectées : la tête de dragon, les épées
             croisées et les dés, un jeu différent du voyage de l'accueil
             pour ne pas resservir les mêmes figures. En filigrane au trait,
             derrière tout, et seulement quand l'écran a de vraies marges.
             La salle de jeu a son propre gabarit et n'en reçoit pas : en
             séance, rien ne décore. -->
        <div
            class="pointer-events-none fixed inset-0 hidden overflow-hidden xl:block"
            aria-hidden="true"
        >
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
    </div>
</template>
