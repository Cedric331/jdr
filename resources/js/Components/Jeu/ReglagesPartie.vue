<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';

/**
 * Les réglages de la partie, aux mains de l'hôte, en pleine séance.
 *
 * Deux interrupteurs, et les deux dépensent : les illustrations et la voix
 * jouée. Ce sont des envies de table, pas des choix d'installation : elles
 * s'allument à la création comme au milieu d'une séance, et le MJ en tient
 * compte dès le tour suivant.
 *
 * Un interrupteur coupé par l'administration s'affiche grisé avec sa
 * raison : un réglage qui semble marcher mais ne fait rien userait la
 * confiance plus vite qu'un réglage absent.
 */
const props = defineProps({
    partie: { type: Object, required: true },
});

const ouvert = ref(false);

const surEchap = (e) => {
    if (e.key === 'Escape' && ouvert.value) ouvert.value = false;
};

onMounted(() => window.addEventListener('keydown', surEchap));
onUnmounted(() => window.removeEventListener('keydown', surEchap));

const reglages = computed(() => props.partie.reglages ?? null);

/**
 * Quelques thèmes pour amorcer, pas une liste fermée.
 *
 * Le champ reste libre : une table a le droit de vouloir une ambiance
 * que personne n'avait prévue, et c'est elle qui paie ses images.
 */
const THEMES = [
    'dark fantasy painting, cinematic lighting, muted earth tones',
    'arcane style, painterly, dramatic rim light, rich colours',
    'cartoon illustration, bold outlines, flat colours',
    'oil painting, classical, warm chiaroscuro',
    'gritty charcoal sketch, high contrast, monochrome',
    'watercolour storybook, soft edges, pastel palette',
];

const form = useForm({
    budget_seance_usd: props.partie.reglages?.budgetSeance ?? 5,
    images_enabled: props.partie.reglages?.images ?? false,
    images_quota_partie: props.partie.reglages?.imagesQuotaPartie ?? 40,
    style_visuel: props.partie.reglages?.styleVisuel ?? '',
    voix_openai_enabled: props.partie.reglages?.voixOpenai ?? true,
    indices_mj: props.partie.reglages?.indicesMj ?? false,
});

const enregistrer = () => {
    form.patch(route('parties.reglages', props.partie.slug), {
        preserveScroll: true,
        onSuccess: () => (ouvert.value = false),
    });
};
</script>

<template>
    <div v-if="reglages" class="relative">
        <button
            type="button"
            class="rounded border border-parchemin-200 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
            :aria-expanded="ouvert"
            title="Réglages de la partie : illustrations, voix payante et indices du MJ"
            @click="ouvert = !ouvert"
        >
            Partie
        </button>

        <div
            v-if="ouvert"
            class="fixed inset-0 z-10"
            @click="ouvert = false"
        ></div>

        <div
            v-if="ouvert"
            class="absolute right-0 z-20 mt-2 w-80 rounded-lg border border-parchemin-200 bg-parchemin-50 p-4 shadow-lg dark:border-encre-700 dark:bg-encre-800"
        >
            <h3 class="font-serif text-sm text-stone-900 dark:text-stone-100">
                Réglages de la partie
            </h3>
            <p
                class="mt-1 text-xs leading-relaxed text-stone-500 dark:text-stone-400"
            >
                Tout ici dépense, et vaut pour toute la table dès le prochain
                tour.
            </p>

            <!-- Le budget AVANT les interrupteurs : c'est le seul
                 réglage d'ici qui débloque une table arrêtée, et le
                 message de refus promet qu'il s'ajuste là. -->
            <label class="mt-4 block">
                <span class="text-xs text-stone-700 dark:text-stone-300">
                    Budget de la séance (USD)
                </span>
                <input
                    v-model="form.budget_seance_usd"
                    type="number"
                    step="0.5"
                    min="0"
                    max="100"
                    class="mt-1 block w-full rounded-md border-parchemin-200 text-sm shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                />
                <span
                    class="mt-1 block text-xs text-stone-500 dark:text-stone-400"
                >
                    Atteint, les appels sont refusés et le tour reste ouvert :
                    rien n'est perdu. Relevez-le, puis relancez la résolution
                    depuis le bandeau du tour. Le compteur repart à zéro à
                    chaque reprise après une pause.
                </span>
            </label>

            <label class="mt-3 flex items-start gap-2">
                <input
                    type="checkbox"
                    v-model="form.images_enabled"
                    :disabled="!reglages.imagesDisponibles"
                    class="mt-0.5 rounded border-parchemin-200 text-amber-600 focus:ring-amber-500 disabled:opacity-40 dark:border-encre-700"
                />
                <span
                    class="text-xs text-stone-700 dark:text-stone-300"
                    :class="{ 'opacity-50': !reglages.imagesDisponibles }"
                >
                    Illustrations des moments forts
                    <span class="block text-stone-500 dark:text-stone-400">
                        Le MJ propose une image aux grands moments, dans le
                        quota de la séance. Facturée à l'image.
                    </span>
                    <span
                        v-if="!reglages.imagesDisponibles"
                        class="block text-amber-800 dark:text-amber-300"
                    >
                        Indisponible : coupé par l'administration, ou aucune clé
                        OpenAI sur le serveur.
                    </span>
                </span>
            </label>

            <!-- Les réglages des images, sous leur interrupteur et
                 seulement quand il est allumé : les montrer éteints
                 ferait régler un module qui ne produit rien. -->
            <div
                v-if="form.images_enabled"
                class="mt-2 space-y-3 border-l-2 border-parchemin-200 pl-3 dark:border-encre-700"
            >
                <label class="block">
                    <span class="text-xs text-stone-700 dark:text-stone-300">
                        Illustrations pour toute la partie
                    </span>
                    <input
                        v-model="form.images_quota_partie"
                        type="number"
                        min="0"
                        max="500"
                        class="mt-1 block w-full rounded-md border-parchemin-200 text-sm shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                    />
                    <span
                        class="mt-1 block text-xs text-stone-500 dark:text-stone-400"
                    >
                        {{ reglages.imagesFaites }} déjà produite(s). À zéro,
                        plus aucun plafond pour la partie ; celui de la séance
                        s'applique toujours.
                    </span>
                </label>

                <label class="block">
                    <span class="text-xs text-stone-700 dark:text-stone-300">
                        Thème des illustrations
                    </span>
                    <input
                        v-model="form.style_visuel"
                        type="text"
                        list="themes-images"
                        placeholder="dark fantasy painting, cinematic lighting"
                        class="mt-1 block w-full rounded-md border-parchemin-200 text-sm shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                    />
                    <datalist id="themes-images">
                        <option
                            v-for="theme in THEMES"
                            :key="theme"
                            :value="theme"
                        />
                    </datalist>
                    <span
                        class="mt-1 block text-xs text-stone-500 dark:text-stone-400"
                    >
                        Ajouté à chaque demande du MJ, sans lui coûter un token.
                        En anglais de préférence, le modèle le comprend mieux.
                        Vide, c'est le style par défaut.
                    </span>
                </label>
            </div>

            <label class="mt-3 flex items-start gap-2">
                <input
                    type="checkbox"
                    v-model="form.voix_openai_enabled"
                    :disabled="!reglages.voixOpenaiDisponible"
                    class="mt-0.5 rounded border-parchemin-200 text-amber-600 focus:ring-amber-500 disabled:opacity-40 dark:border-encre-700"
                />
                <span
                    class="text-xs text-stone-700 dark:text-stone-300"
                    :class="{ 'opacity-50': !reglages.voixOpenaiDisponible }"
                >
                    Voix du MJ jouée (payante)
                    <span class="block text-stone-500 dark:text-stone-400">
                        La narration est jouée par OpenAI. Décochée, la voix
                        locale gratuite reprend la main pour toute la table.
                    </span>
                    <span
                        v-if="!reglages.voixOpenaiDisponible"
                        class="block text-amber-800 dark:text-amber-300"
                    >
                        Indisponible : la voix payante n'est pas servie par ce
                        serveur, la voix gratuite parle déjà.
                    </span>
                </span>
            </label>

            <label class="mt-3 flex items-start gap-2">
                <input
                    type="checkbox"
                    v-model="form.indices_mj"
                    class="mt-0.5 rounded border-parchemin-200 text-amber-600 focus:ring-amber-500 dark:border-encre-700"
                />
                <span class="text-xs text-stone-700 dark:text-stone-300">
                    Indices du MJ
                    <span class="block text-stone-500 dark:text-stone-400">
                        Décochée, le MJ ne suggère jamais quoi faire : chercher
                        fait partie du jeu. Cochée, il peut glisser une piste
                        dans le récit quand la table piétine, jamais une liste
                        d'options.
                    </span>
                    <span class="block text-stone-500 dark:text-stone-400">
                        Le changer fait réécrire le préfixe mis en cache une
                        fois, au tour suivant.
                    </span>
                </span>
            </label>

            <div class="mt-4 flex justify-end">
                <button
                    type="button"
                    class="rounded-md bg-stone-800 px-3 py-1.5 text-xs text-white transition hover:bg-stone-700 disabled:cursor-not-allowed disabled:opacity-40 dark:bg-parchemin-100 dark:text-encre-900 dark:hover:bg-parchemin-50"
                    :disabled="form.processing"
                    @click="enregistrer"
                >
                    Enregistrer
                </button>
            </div>
        </div>
    </div>
</template>
