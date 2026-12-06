<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import PreferencesLecture from './Partials/PreferencesLecture.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import { Head } from '@inertiajs/vue3';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

/**
 * La table des matières du compte : des ancres, pas des onglets.
 *
 * Quatre sections tiennent sur un écran et demi ; des onglets cacheraient
 * trois sections pour en montrer une, alors qu'une ancre descend et que
 * tout reste trouvable au défilement.
 */
const SECTIONS = [
    { ancre: 'profil', libelle: 'Profil' },
    { ancre: 'mot-de-passe', libelle: 'Mot de passe' },
    { ancre: 'lecture', libelle: 'Lecture et thème' },
    { ancre: 'quitter', libelle: 'Quitter la table', grave: true },
];
</script>

<template>
    <Head title="Mon compte" />

    <!-- Assez large pour que les formulaires posent leurs champs sur deux
         colonnes, sans retomber dans le max-w-7xl d'origine où trois
         feuilles étroites flottaient dans le vide. -->
    <AuthenticatedLayout largeur="max-w-5xl">
        <template #header>
            <h1 class="titre-ouvrage text-2xl">Mon compte</h1>
        </template>

        <div class="py-10">
            <div
                class="mx-auto grid max-w-5xl gap-10 px-4 sm:px-6 lg:grid-cols-[13rem,1fr] lg:px-8"
            >
                <!-- La table des matières. Collante sur grand écran ; sur
                     mobile elle devient une ligne d'ancres au-dessus des
                     feuilles. -->
                <nav
                    aria-label="Sections du compte"
                    class="max-lg:-mx-1 max-lg:flex max-lg:flex-wrap max-lg:gap-x-4 max-lg:gap-y-1 lg:sticky lg:top-6 lg:self-start"
                >
                    <a
                        v-for="section in SECTIONS"
                        :key="section.ancre"
                        :href="`#${section.ancre}`"
                        class="block rounded px-1 py-1.5 text-sm transition lg:border-l-2 lg:border-transparent lg:px-3 lg:hover:border-laiton-400"
                        :class="
                            section.grave
                                ? 'text-cire-600 hover:text-cire-500 dark:text-cire-400 dark:hover:text-cire-400'
                                : 'text-stone-500 hover:text-stone-800 dark:text-stone-400 dark:hover:text-stone-200'
                        "
                    >
                        {{ section.libelle }}
                    </a>
                </nav>

                <div class="min-w-0 space-y-8">
                    <section
                        id="profil"
                        class="feuille grain-papier scroll-mt-6 p-6 sm:p-9"
                    >
                        <UpdateProfileInformationForm
                            :must-verify-email="mustVerifyEmail"
                            :status="status"
                        />
                    </section>

                    <section
                        id="mot-de-passe"
                        class="feuille grain-papier scroll-mt-6 p-6 sm:p-9"
                    >
                        <UpdatePasswordForm />
                    </section>

                    <section
                        id="lecture"
                        class="feuille grain-papier scroll-mt-6 p-6 sm:p-9"
                    >
                        <PreferencesLecture />
                    </section>

                    <!-- La zone grave porte la cire dès sa bordure : on sait
                         où l'on met les pieds avant d'avoir lu. -->
                    <section
                        id="quitter"
                        class="feuille grain-papier scroll-mt-6 border-cire-500/50 p-6 dark:border-cire-600/50 sm:p-9"
                    >
                        <DeleteUserForm />
                    </section>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
