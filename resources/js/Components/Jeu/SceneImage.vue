<script setup>
import { computed, ref } from 'vue';

/**
 * Une illustration de la scène, et la consigne qui l'a produite.
 *
 * La consigne est REPLIÉE par défaut, et c'est le point. Le serveur ajoute
 * au texte du MJ le style visuel de la partie et l'apparence des
 * personnages présents : ce qui part au fournisseur d'images fait
 * facilement dix lignes, en anglais, pleines de « cinematic lighting » et
 * de « muted earth tones ». Dépliée sous chaque image, elle prenait plus de
 * place que l'image elle-même et coupait le fil en deux.
 *
 * Elle reste accessible d'un clic, parce qu'elle a une vraie utilité : elle
 * dit pourquoi l'image ressemble à ça, et c'est elle qu'on relit quand on
 * veut changer le thème de la partie.
 */
const props = defineProps({
    image: { type: Object, required: true },
});

const agrandie = ref(false);
const consigneOuverte = ref(false);

/** De quoi reconnaître la consigne sans la déplier. */
const apercu = computed(() => {
    const texte = (props.image.prompt ?? '').trim();

    return texte.length > 70 ? `${texte.slice(0, 70).trimEnd()}…` : texte;
});
</script>

<template>
    <figure
        class="overflow-hidden rounded-lg border border-parchemin-200 bg-parchemin-100 dark:border-encre-700 dark:bg-encre-800"
    >
        <img
            :src="image.url"
            :alt="image.prompt ?? 'Illustration de la scène'"
            loading="lazy"
            class="w-full cursor-zoom-in object-cover transition"
            :class="agrandie ? 'max-h-none' : 'max-h-72'"
            @click="agrandie = !agrandie"
        />

        <figcaption v-if="image.prompt" class="px-3 py-2">
            <button
                type="button"
                class="flex w-full items-baseline gap-1.5 text-left text-xs text-stone-400 transition hover:text-stone-700 dark:text-stone-500 dark:hover:text-stone-300"
                :aria-expanded="consigneOuverte"
                :title="
                    consigneOuverte
                        ? 'Replier la consigne'
                        : 'Voir la consigne envoyée au dessinateur'
                "
                @click="consigneOuverte = !consigneOuverte"
            >
                <span
                    class="inline-block shrink-0 text-[10px] transition-transform"
                    :class="consigneOuverte ? 'rotate-90' : ''"
                    aria-hidden="true"
                >
                    ▸
                </span>

                <!-- Replié, on garde le début : « Consigne » tout seul
                     n'apprend rien, et la table ne saurait pas s'il vaut
                     la peine d'ouvrir. -->
                <span v-if="!consigneOuverte" class="truncate italic">
                    {{ apercu }}
                </span>
                <span v-else class="mention">Consigne</span>
            </button>

            <p
                v-show="consigneOuverte"
                class="mt-1.5 text-xs italic leading-relaxed text-stone-500 dark:text-stone-400"
            >
                {{ image.prompt }}
            </p>
        </figcaption>
    </figure>
</template>
