<script setup>
import axios from 'axios';
import { nextTick, onMounted, ref } from 'vue';
import ToileDeCarte from '@/Components/Jeu/ToileDeCarte.vue';

/**
 * L'onglet « Carte » du panneau de droite.
 *
 * La carte est un OBJET du jeu : un personnage qui n'en possède pas dans
 * son inventaire ne la consulte pas, elle s'achète chez un marchand ou se
 * trouve en chemin. Le serveur continue de la dresser en arrière-plan
 * dans tous les cas : elle est cachée, jamais figée, et le jour où une
 * carte entre dans le sac, tout l'exploré est déjà dessiné.
 *
 * Le composant est monté à l'ouverture de l'onglet (v-if) : chaque visite
 * recharge la carte du moment, sans peser sur la salle.
 */
const props = defineProps({
    partie: { type: String, required: true },
    // Le joueur possède-t-il une carte ? Tranché par le serveur, sur
    // l'inventaire de SA fiche.
    enMain: { type: Boolean, default: false },
    monPersonnage: { type: String, default: null },
});

const carte = ref(null);
const enChargement = ref(false);
const toile = ref(null);

onMounted(async () => {
    if (!props.enMain) return;

    enChargement.value = true;

    try {
        const reponse = await axios.get(route('parties.carte', props.partie));
        carte.value = reponse.data;
    } catch {
        carte.value = null;
    } finally {
        enChargement.value = false;
    }

    await nextTick();
    toile.value?.meRetrouver();
});
</script>

<template>
    <div class="p-3">
        <template v-if="enMain">
            <p class="mention">La carte du monde</p>
            <p class="mt-0.5 text-xs text-stone-500 dark:text-stone-400">
                Dressée au fil de l'exploration : elle ne porte que ce que la
                compagnie sait.
            </p>

            <ToileDeCarte
                ref="toile"
                :carte="carte"
                :en-chargement="enChargement"
                :mon-personnage="monPersonnage"
            />
        </template>

        <!-- Pas de carte dans le sac : l'onglet existe, la carte non. On
             dit quoi faire plutôt que de griser sans explication. -->
        <div v-else class="py-10 text-center">
            <p class="font-serif text-stone-600 dark:text-stone-400">
                Vous ne possédez pas de carte dans votre inventaire.
            </p>
            <p class="mt-2 text-xs text-stone-500 dark:text-stone-400">
                Une carte s'achète chez un marchand ou se trouve au fil de
                l'aventure. Le monde continue de se dessiner en silence : le
                jour où vous en tiendrez une, tout ce que la compagnie a exploré
                y figurera.
            </p>
        </div>
    </div>
</template>
