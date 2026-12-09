<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps({
    jeux: Array,
    defauts: Object,
    modeles: Array,
    // L'économie tourne-t-elle, et ce compte est-il facturable ? Sinon le
    // choix du payeur n'a rien à régler et ne s'affiche pas.
    economieActive: { type: Boolean, default: false },
});

const form = useForm({
    title: '',
    systeme: props.jeux[0]?.cle ?? null,
    world_prompt: '',
    settings: {
        longueur_narration: props.defauts.longueur_narration,
        minuteur_secondes: props.defauts.minuteur_secondes,
        budget_seance_usd: props.defauts.budget_seance_usd,
        // Vide = on suit le défaut du registre. L'hôte n'impose un modèle
        // que s'il le choisit explicitement.
        modele_narration: props.modeles.find((m) => m.defaut)?.id ?? null,
        // Les deux options payantes, aux mains de l'hôte, modifiables en
        // cours de partie depuis la salle.
        images_enabled: false,
        images_quota_partie: props.defauts.images_quota_partie,
        style_visuel: '',
        voix_openai_enabled: true,
        // Éteint par défaut : chercher quoi faire fait partie du jeu.
        indices_mj: false,
        // Le tour de rôle par défaut : une table est une affaire commune.
        paiement: 'tour_de_role',
    },
});

/** Qui assume le coût des tours. Proposé seulement si l'économie tourne. */
const PAIEMENTS = [
    {
        valeur: 'tour_de_role',
        libelle: 'À tour de rôle',
        aide: 'Le coût passe d’un joueur à l’autre, en sautant ceux qui n’ont plus de tours. La table joue tant qu’un seul peut payer.',
    },
    {
        valeur: 'hote',
        libelle: 'Vous assumez tout',
        aide: 'Vous payez chaque tour. À choisir quand vous invitez des joueurs qui n’ont pas de bourse.',
    },
];

const submit = () => form.post(route('parties.store'));

/** Quelques thèmes pour amorcer, le champ reste libre. */
const THEMES = [
    'dark fantasy painting, cinematic lighting, muted earth tones',
    'arcane style, painterly, dramatic rim light, rich colours',
    'cartoon illustration, bold outlines, flat colours',
    'oil painting, classical, warm chiaroscuro',
    'gritty charcoal sketch, high contrast, monochrome',
    'watercolour storybook, soft edges, pastel palette',
];

const jeuChoisi = computed(
    () => props.jeux.find((j) => j.cle === form.systeme) ?? null,
);

// La version que la partie va épingler. L'hôte choisit un JEU, pas un
// numéro, mais il doit voir sur quoi il s'engage : une partie ne change
// plus de version ensuite sans qu'il le décide.
const reglesChoisies = computed(() => jeuChoisi.value?.regles ?? null);
</script>

<template>
    <Head title="Créer une partie" />

    <AuthenticatedLayout>
        <template #header>
            <h2
                class="text-xl font-semibold leading-tight text-stone-800 dark:text-stone-200"
            >
                Créer une partie
            </h2>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
                <form
                    @submit.prevent="submit"
                    class="feuille grain-papier space-y-8 p-6 sm:p-8"
                >
                    <div>
                        <InputLabel for="title" value="Titre de la partie" />
                        <TextInput
                            id="title"
                            v-model="form.title"
                            class="mt-1 block w-full"
                            required
                            autofocus
                        />
                        <InputError class="mt-2" :message="form.errors.title" />
                    </div>

                    <div>
                        <InputLabel for="jeu" value="Jeu" />
                        <select
                            id="jeu"
                            v-model="form.systeme"
                            class="mt-1 block w-full rounded-md border-parchemin-200 shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                        >
                            <option
                                v-for="jeu in jeux"
                                :key="jeu.cle"
                                :value="jeu.cle"
                            >
                                {{ jeu.nom
                                }}{{
                                    jeu.reservee
                                        ? ' (réservé à l’administration)'
                                        : ''
                                }}
                            </option>
                        </select>
                        <p
                            class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                        >
                            <template v-if="jeuChoisi?.reservee">
                                Ce jeu n’est proposé qu’aux comptes
                                administrateurs : vous le voyez parce que vous
                                en êtes un.
                            </template>
                            <template v-if="reglesChoisies">
                                Règles épinglées :
                                <strong>{{ reglesChoisies }}</strong>.
                            </template>
                            La partie reste accrochée à cette version. Une
                            évolution des règles ne la touchera pas : vous
                            déciderez de monter, entre deux séances.
                        </p>
                        <InputError
                            class="mt-2"
                            :message="form.errors.systeme"
                        />
                    </div>

                    <div>
                        <InputLabel for="monde" value="Univers et ton" />
                        <!-- L'exemple vient du jeu choisi : un exemple écrit
                             pour un autre jeu laisserait croire que le champ
                             ne concerne pas le sien. -->
                        <textarea
                            id="monde"
                            v-model="form.world_prompt"
                            rows="4"
                            class="mt-1 block w-full rounded-md border-parchemin-200 shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200 dark:placeholder:text-stone-500"
                            :placeholder="
                                jeuChoisi?.exempleUnivers
                                    ? `Par exemple : ${jeuChoisi.exempleUnivers}`
                                    : ''
                            "
                        ></textarea>
                        <p
                            class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                        >
                            Ce texte guide le MJ du premier au dernier tour :
                            époque, région, ambiance, place du merveilleux.
                            Vide, le MJ s'en tient à l'univers par défaut du
                            jeu.
                        </p>
                        <InputError
                            class="mt-2"
                            :message="form.errors.world_prompt"
                        />
                    </div>

                    <fieldset
                        class="border-t border-parchemin-200 pt-6 dark:border-encre-700"
                    >
                        <legend class="mention">Réglages de la table</legend>
                        <p
                            class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                        >
                            Ces réglages pilotent directement le coût d'un tour.
                            Ils restent modifiables plus tard.
                        </p>

                        <div class="mt-4 grid gap-6 sm:grid-cols-2">
                            <div>
                                <InputLabel
                                    for="longueur"
                                    value="Longueur de la narration"
                                />
                                <select
                                    id="longueur"
                                    v-model="form.settings.longueur_narration"
                                    class="mt-1 block w-full rounded-md border-parchemin-200 shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                                >
                                    <option value="sobre">Sobre</option>
                                    <option value="court">Court</option>
                                    <option value="moyen">Moyen</option>
                                    <option value="long">Long</option>
                                </select>
                            </div>

                            <div>
                                <InputLabel
                                    for="minuteur"
                                    value="Minuteur du tour (secondes)"
                                />
                                <TextInput
                                    id="minuteur"
                                    type="number"
                                    min="0"
                                    max="3600"
                                    v-model="form.settings.minuteur_secondes"
                                    class="mt-1 block w-full"
                                />
                                <p
                                    class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                                >
                                    Le décompte part de la première validation,
                                    pas de l'ouverture du tour : tant que
                                    personne n'a joué, rien n'est imposé. À
                                    zéro, on attend tout le monde indéfiniment.
                                </p>
                            </div>

                            <div>
                                <InputLabel for="modele" value="Modèle du MJ" />
                                <select
                                    id="modele"
                                    v-model="form.settings.modele_narration"
                                    class="mt-1 block w-full rounded-md border-parchemin-200 shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                                >
                                    <option
                                        v-for="modele in modeles"
                                        :key="modele.id"
                                        :value="modele.id"
                                    >
                                        {{ modele.nom }}
                                    </option>
                                </select>
                                <p
                                    class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                                >
                                    Modifiable à tout moment. Les modèles
                                    disponibles se gèrent dans l'administration.
                                </p>
                            </div>

                            <div>
                                <InputLabel
                                    for="budget"
                                    value="Budget par séance (USD)"
                                />
                                <TextInput
                                    id="budget"
                                    type="number"
                                    step="0.5"
                                    min="0"
                                    v-model="form.settings.budget_seance_usd"
                                    class="mt-1 block w-full"
                                />
                                <p
                                    class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                                >
                                    Au-delà, les appels sont refusés, le tour
                                    reste ouvert, rien n'est perdu. Modifiable à
                                    tout moment depuis l'administration, et le
                                    compteur repart à zéro à chaque reprise
                                    après une pause.
                                </p>
                            </div>
                        </div>

                        <!-- QUI PAIE. Le tour de rôle par défaut : une
                             table est une affaire commune, et faire porter
                             une campagne entière à l'hôte le ferait
                             renoncer à inviter. -->
                        <fieldset
                            v-if="economieActive"
                            class="mt-6 border-t border-parchemin-200 pt-5 dark:border-encre-700"
                        >
                            <legend class="mention">Qui paie les tours</legend>

                            <label
                                v-for="choix in PAIEMENTS"
                                :key="choix.valeur"
                                class="mt-2 flex items-start gap-2"
                            >
                                <input
                                    type="radio"
                                    :value="choix.valeur"
                                    v-model="form.settings.paiement"
                                    class="mt-1 border-parchemin-200 text-amber-600 focus:ring-amber-500 dark:border-encre-700"
                                />
                                <span
                                    class="text-sm text-stone-700 dark:text-stone-300"
                                >
                                    {{ choix.libelle }}
                                    <span
                                        class="block text-xs text-stone-500 dark:text-stone-400"
                                    >
                                        {{ choix.aide }}
                                    </span>
                                </span>
                            </label>
                        </fieldset>

                        <label class="mt-6 flex items-start gap-2">
                            <input
                                type="checkbox"
                                v-model="form.settings.indices_mj"
                                class="mt-0.5 rounded border-parchemin-200 text-amber-600 focus:ring-amber-500 dark:border-encre-700"
                            />
                            <span
                                class="text-sm text-stone-700 dark:text-stone-300"
                            >
                                Indices du MJ
                                <span
                                    class="block text-xs text-stone-500 dark:text-stone-400"
                                >
                                    Décochée, le MJ ne suggère jamais quoi faire
                                    : chercher fait partie du jeu. Cochée, il
                                    peut glisser une piste dans le récit quand
                                    la table piétine, jamais une liste
                                    d'options. Modifiable en cours de partie.
                                </span>
                            </span>
                        </label>

                        <div class="mt-6 space-y-4">
                            <label class="flex items-start gap-2">
                                <input
                                    type="checkbox"
                                    v-model="form.settings.images_enabled"
                                    class="mt-0.5 rounded border-parchemin-200 text-amber-600 focus:ring-amber-500 dark:border-encre-700"
                                />
                                <span
                                    class="text-sm text-stone-700 dark:text-stone-300"
                                >
                                    Illustrations des moments forts
                                    <span
                                        class="block text-xs text-stone-500 dark:text-stone-400"
                                    >
                                        Le MJ propose une image aux grands
                                        moments : nouveau lieu, rencontre,
                                        adversaire marquant. Générée par OpenAI,
                                        facturée à l'image, avec un quota par
                                        séance. Modifiable en cours de partie.
                                    </span>
                                </span>
                            </label>

                            <!-- Révélés par la case : demander un plafond
                                 et un thème pour un module éteint n'aurait
                                 aucun sens. Tous deux restent modifiables
                                 en pleine partie. -->
                            <div
                                v-if="form.settings.images_enabled"
                                class="ml-6 space-y-3 border-l-2 border-parchemin-200 pl-4 dark:border-encre-700"
                            >
                                <div>
                                    <InputLabel
                                        for="quota_images"
                                        value="Illustrations pour toute la partie"
                                    />
                                    <TextInput
                                        id="quota_images"
                                        type="number"
                                        min="0"
                                        max="500"
                                        v-model="
                                            form.settings.images_quota_partie
                                        "
                                        class="mt-1 block w-full"
                                    />
                                    <p
                                        class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                                    >
                                        Le total pour toute la campagne, en plus
                                        du quota de séance. À zéro, plus aucun
                                        plafond de partie.
                                    </p>
                                </div>

                                <div>
                                    <InputLabel
                                        for="style_visuel"
                                        value="Thème des illustrations"
                                    />
                                    <TextInput
                                        id="style_visuel"
                                        type="text"
                                        list="themes-images"
                                        v-model="form.settings.style_visuel"
                                        placeholder="dark fantasy painting, cinematic lighting"
                                        class="mt-1 block w-full"
                                    />
                                    <datalist id="themes-images">
                                        <option
                                            v-for="theme in THEMES"
                                            :key="theme"
                                            :value="theme"
                                        />
                                    </datalist>
                                    <p
                                        class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                                    >
                                        Ajouté à chaque image, sans coûter un
                                        token au MJ. En anglais de préférence.
                                        Modifiable en partie.
                                    </p>
                                </div>
                            </div>

                            <label class="flex items-start gap-2">
                                <input
                                    type="checkbox"
                                    v-model="form.settings.voix_openai_enabled"
                                    class="mt-0.5 rounded border-parchemin-200 text-amber-600 focus:ring-amber-500 dark:border-encre-700"
                                />
                                <span
                                    class="text-sm text-stone-700 dark:text-stone-300"
                                >
                                    Voix du MJ jouée (payante)
                                    <span
                                        class="block text-xs text-stone-500 dark:text-stone-400"
                                    >
                                        La narration est jouée par OpenAI, récit
                                        et répliques sur des tons différents.
                                        Décochée, la voix locale gratuite
                                        reprend la main pour toute la table.
                                        Modifiable en cours de partie.
                                    </span>
                                </span>
                            </label>
                        </div>
                    </fieldset>

                    <div class="flex justify-end">
                        <PrimaryButton
                            :class="{ 'opacity-25': form.processing }"
                            :disabled="form.processing"
                        >
                            Créer la partie
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
