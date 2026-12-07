<script setup>
import ChoixDeNotifications from '@/Components/ChoixDeNotifications.vue';
import axios from 'axios';
import { ref, watch } from 'vue';

/**
 * Les courriels que ce compte accepte, pour TOUTES ses tables.
 *
 * C'est l'étage général : couper ici coupe partout, et aucune table ne
 * peut rallumer ce qui est éteint là. L'étage du dessous vit dans le
 * registre, sous la cloche de chaque partie.
 *
 * S'enregistre tout seul, en JSON : une case à cocher ne doit pas faire
 * rendre toute la page, et une panne de réseau ne doit rien casser
 * (le prochain changement repartira).
 */
const props = defineProps({
    /** `[{ cle, libelle, aide }]`, servi par le serveur. */
    familles: { type: Array, required: true },
    choix: { type: Object, required: true },
    /** Ce qui ne se coupe pas, et pourquoi. */
    incompressibles: { type: Array, default: () => [] },
});

const valeurs = ref({ ...props.choix });
const enregistre = ref(false);

let minuterie = null;

watch(valeurs, (notifications) => {
    axios
        .patch(route('profile.notifications'), { notifications })
        .then(() => {
            enregistre.value = true;

            clearTimeout(minuterie);
            minuterie = setTimeout(() => (enregistre.value = false), 2000);
        })
        .catch(() => {});
});
</script>

<template>
    <section>
        <header>
            <p class="mention">Notifications</p>
            <h2 class="titre-ouvrage mt-1 text-lg">Ce qu'on vous écrit</h2>

            <p class="mt-2 text-sm text-stone-600 dark:text-stone-400">
                Une partie se joue sur des jours : le courriel est ce qui vous
                dit qu'elle avance pendant que vous faites autre chose. Ce
                réglage vaut pour toutes vos tables ; chacune peut être affinée
                depuis son registre.
            </p>
        </header>

        <div class="mt-7">
            <ChoixDeNotifications v-model="valeurs" :familles="familles" />
        </div>

        <p
            class="mt-4 h-4 text-xs text-lierre-600 transition dark:text-lierre-400"
            :class="enregistre ? 'opacity-100' : 'opacity-0'"
            aria-live="polite"
        >
            Enregistré.
        </p>

        <!-- Un réglage qui cacherait ceux-là laisserait croire qu'on peut
             tout éteindre, et c'est faux. -->
        <div
            v-if="incompressibles.length"
            class="mt-6 border-t border-parchemin-200 pt-4 dark:border-encre-700"
        >
            <p class="mention text-stone-500 dark:text-stone-400">
                Ce qui partira toujours
            </p>
            <ul
                class="mt-2 space-y-1.5 text-xs leading-relaxed text-stone-500 dark:text-stone-400"
            >
                <li v-for="(ligne, i) in incompressibles" :key="i">
                    {{ ligne }}
                </li>
            </ul>
        </div>
    </section>
</template>
