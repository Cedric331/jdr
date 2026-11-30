<script setup>
import BasculeTheme from '@/Components/BasculeTheme.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavLink from '@/Components/NavLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const menuOuvert = ref(false);

const page = usePage();

/** Les messages de confirmation et d'erreur passent par la session. */
const succes = computed(() => page.props.flash?.succes ?? null);
const erreur = computed(() => page.props.flash?.erreur ?? null);
</script>

<template>
    <div class="min-h-screen bg-parchemin-100 dark:bg-encre-900">
        <nav
            class="border-b border-parchemin-200 bg-parchemin-50 dark:border-encre-700 dark:bg-encre-800"
        >
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="flex h-16 justify-between">
                    <div class="flex">
                        <!-- Le nom tient lieu de logo : une table de jeu de
                             rôle n'a pas besoin d'une marque. -->
                        <Link
                            :href="route('parties.index')"
                            class="flex shrink-0 items-center gap-2"
                        >
                            <span
                                class="inline-block h-2 w-2 rounded-full bg-amber-600"
                                aria-hidden="true"
                            ></span>
                            <span
                                class="font-serif text-lg tracking-tight text-stone-900 dark:text-stone-100"
                            >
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
                                    class="inline-flex items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-stone-600 transition hover:bg-stone-100 hover:text-stone-900 focus:outline-none dark:text-stone-400 dark:hover:bg-encre-700 dark:hover:text-stone-100"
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
                                <DropdownLink
                                    v-if="$page.props.auth.user.is_admin"
                                    href="/admin"
                                >
                                    Administration
                                </DropdownLink>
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
                            class="inline-flex items-center justify-center rounded-md p-2 text-stone-500 transition hover:bg-stone-100 hover:text-stone-800 focus:outline-none dark:text-stone-400 dark:hover:bg-encre-700 dark:hover:text-stone-200"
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
                        <ResponsiveNavLink
                            v-if="$page.props.auth.user.is_admin"
                            href="/admin"
                        >
                            Administration
                        </ResponsiveNavLink>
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
            <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                <slot name="header" />
            </div>
        </header>

        <!-- Les retours d'action s'affichent ici, une fois pour toute
             l'application : sans cela, chaque page devait les gérer et la
             plupart ne le faisaient pas. -->
        <div
            v-if="succes || erreur"
            class="mx-auto max-w-7xl px-4 pt-4 sm:px-6 lg:px-8"
        >
            <p
                class="animate-apparait rounded-md border px-4 py-3 text-sm"
                :class="
                    succes
                        ? 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-200'
                        : 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200'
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
