<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import MesDonnees from './Partials/MesDonnees.vue';
import PreferencesLecture from './Partials/PreferencesLecture.vue';
import PreferencesNotifications from './Partials/PreferencesNotifications.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
    /** Familles de courriels, choix du compte, et ce qui ne se coupe pas. */
    notifications: {
        type: Object,
        default: () => ({ familles: [], choix: {}, incompressibles: [] }),
    },
});

/**
 * Le compte en onglets : une section à la fois.
 *
 * La version en ancres empilait tout sur une colonne, et elle se lisait
 * comme une page sans fin (retour de Cédric, 6 décembre 2026). L'onglet
 * montre une seule chose, à hauteur d'écran. Les sections cachées restent
 * MONTÉES (v-show) : un mot de passe à moitié saisi ne doit pas s'effacer
 * parce qu'on est allé voir un autre onglet.
 *
 * L'ancre suit l'onglet dans l'URL : un lien vers #lecture ouvre la bonne
 * section, et F5 ne ramène pas au début.
 */
const SECTIONS = [
    { ancre: 'profil', libelle: 'Profil' },
    { ancre: 'mot-de-passe', libelle: 'Mot de passe' },
    { ancre: 'lecture', libelle: 'Lecture et thème' },
    { ancre: 'notifications', libelle: 'Notifications' },
    { ancre: 'donnees', libelle: 'Mes données' },
    { ancre: 'quitter', libelle: 'Quitter la table', grave: true },
];

const depuisLAncre = window.location.hash.slice(1);

const ongletActif = ref(
    SECTIONS.some((s) => s.ancre === depuisLAncre) ? depuisLAncre : 'profil',
);

const choisir = (ancre) => {
    ongletActif.value = ancre;
    // replaceState plutôt que location.hash : changer le hash ferait
    // défiler la page vers un élément du même nom.
    window.history.replaceState(null, '', `#${ancre}`);
};
</script>

<template>
    <Head title="Mon compte" />

    <AuthenticatedLayout largeur="max-w-5xl">
        <template #header>
            <h1 class="titre-ouvrage text-2xl">Mon compte</h1>
        </template>

        <div class="py-10">
            <div
                class="mx-auto grid max-w-5xl gap-10 px-4 sm:px-6 lg:grid-cols-[13rem,1fr] lg:px-8"
            >
                <!-- Les onglets. Verticaux sur grand écran, en ligne sur
                     mobile ; le filet de laiton marque l'actif, comme les
                     canaux du composeur en salle. -->
                <nav
                    role="tablist"
                    aria-label="Sections du compte"
                    class="max-lg:flex max-lg:flex-wrap max-lg:gap-x-2 max-lg:gap-y-1 max-lg:border-b max-lg:border-parchemin-200 max-lg:pb-2 max-lg:dark:border-encre-700 lg:sticky lg:top-6 lg:space-y-0.5 lg:self-start"
                >
                    <button
                        v-for="section in SECTIONS"
                        :key="section.ancre"
                        type="button"
                        role="tab"
                        :aria-selected="ongletActif === section.ancre"
                        :aria-controls="`section-${section.ancre}`"
                        class="block rounded px-3 py-1.5 text-start text-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 max-lg:rounded-md lg:w-full lg:border-l-2 lg:py-2"
                        :class="[
                            ongletActif === section.ancre
                                ? 'bg-parchemin-50 font-medium shadow-feuille dark:bg-encre-800 dark:shadow-feuille-sombre max-lg:bg-parchemin-50 lg:border-laiton-500 lg:bg-parchemin-50 lg:dark:bg-encre-800'
                                : 'border-transparent hover:bg-parchemin-50/60 dark:hover:bg-encre-800/60',
                            section.grave
                                ? 'text-cire-600 dark:text-cire-400'
                                : ongletActif === section.ancre
                                  ? 'text-stone-900 dark:text-stone-100'
                                  : 'text-stone-500 hover:text-stone-800 dark:text-stone-400 dark:hover:text-stone-200',
                        ]"
                        @click="choisir(section.ancre)"
                    >
                        {{ section.libelle }}
                    </button>
                </nav>

                <div class="min-w-0">
                    <section
                        v-show="ongletActif === 'profil'"
                        id="section-profil"
                        role="tabpanel"
                        class="feuille grain-papier p-6 sm:p-9"
                    >
                        <UpdateProfileInformationForm
                            :must-verify-email="mustVerifyEmail"
                            :status="status"
                        />
                    </section>

                    <section
                        v-show="ongletActif === 'mot-de-passe'"
                        id="section-mot-de-passe"
                        role="tabpanel"
                        class="feuille grain-papier p-6 sm:p-9"
                    >
                        <UpdatePasswordForm />
                    </section>

                    <section
                        v-show="ongletActif === 'lecture'"
                        id="section-lecture"
                        role="tabpanel"
                        class="feuille grain-papier p-6 sm:p-9"
                    >
                        <PreferencesLecture />
                    </section>

                    <section
                        v-show="ongletActif === 'notifications'"
                        id="section-notifications"
                        role="tabpanel"
                        class="feuille grain-papier p-6 sm:p-9"
                    >
                        <PreferencesNotifications
                            :familles="props.notifications.familles"
                            :choix="props.notifications.choix"
                            :incompressibles="
                                props.notifications.incompressibles
                            "
                        />
                    </section>

                    <section
                        v-show="ongletActif === 'donnees'"
                        id="section-donnees"
                        role="tabpanel"
                        class="feuille grain-papier p-6 sm:p-9"
                    >
                        <MesDonnees />
                    </section>

                    <!-- La zone grave porte la cire dès sa bordure : on sait
                         où l'on met les pieds avant d'avoir lu. -->
                    <section
                        v-show="ongletActif === 'quitter'"
                        id="section-quitter"
                        role="tabpanel"
                        class="feuille grain-papier border-cire-500/50 p-6 dark:border-cire-600/50 sm:p-9"
                    >
                        <DeleteUserForm />
                    </section>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
