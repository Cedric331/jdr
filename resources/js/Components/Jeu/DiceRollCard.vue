<script setup>
import { computed } from 'vue';
import De from '@/Components/Jeu/De.vue';

const props = defineProps({
    jet: { type: Object, required: true },
});

/**
 * Les règles (section 1) demandent que tout jet soit affiché avec son
 * détail : les dés, le modificateur, le total, et la difficulté annoncée.
 * Un jet dont on ne verrait que le résultat ne serait pas vérifiable.
 */
const detail = computed(() => {
    const des = (props.jet.des ?? []).join(' + ');
    const mod = props.jet.modificateur ?? 0;

    if (!des) return String(props.jet.total);

    return mod === 0 ? des : `${des} ${mod > 0 ? '+' : '−'} ${Math.abs(mod)}`;
});

const verdict = computed(() => {
    if (props.jet.critique)
        return { texte: 'Réussite critique', ton: 'critique' };
    if (props.jet.echecCritique)
        return { texte: 'Échec critique', ton: 'echec-critique' };
    if (props.jet.reussi === true)
        return { texte: 'Réussite', ton: 'reussite' };
    if (props.jet.reussi === false) return { texte: 'Échec', ton: 'echec' };

    // Sans difficulté annoncée, il n'y a rien à réussir ou à rater : c'est
    // un jet de quantité (dégâts, soins, butin).
    return null;
});

/** Ce qu'un lecteur d'ecran annonce : le jet, pas sa mise en page. */
const resume = computed(() => {
    const qui = props.jet.personnage ? `${props.jet.personnage}, ` : '';
    const contre =
        props.jet.difficulte !== null && props.jet.difficulte !== undefined
            ? ` contre ${props.jet.difficulte}`
            : '';

    return `Jet de dés. ${qui}${props.jet.expression} : ${props.jet.total}${contre}.${
        verdict.value ? ' ' + verdict.value.texte + '.' : ''
    }`;
});

const couleurs = {
    critique:
        'border-emerald-400 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-900 dark:text-emerald-200',
    reussite:
        'border-emerald-200 dark:border-emerald-900/60 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-900 dark:text-emerald-200',
    echec: 'border-parchemin-200 dark:border-encre-700 bg-parchemin-100 dark:bg-encre-800 text-stone-700 dark:text-stone-300',
    'echec-critique':
        'border-red-400 bg-red-50 dark:bg-red-950/40 text-red-900 dark:text-red-200',
};
</script>

<template>
    <!-- Un jet n'est pas un message : c'est un fait verifiable, qui tombe
         entre deux repliques. Il garde la police de l'interface meme quand
         le recit passe en serif, parce que c'est un tableau de chiffres et
         non de la prose, et il est plus etroit que le recit pour se
         reconnaitre sans se lire. -->
    <!-- Un jet révélé après coup porte un filet à gauche : il n'est pas
         arrivé au moment où il a été lancé, et la table doit le savoir.
         C'est ce qui rend le secret vérifiable plutôt qu'opaque. -->
    <!-- Les coins de laiton du jeton : c'est le cadre qui dit « pièce
         frappée par le serveur », pas la couleur du verdict. -->
    <div
        class="texte-jet jeton mx-auto max-w-lg rounded-lg border px-4 py-3"
        :class="[
            verdict
                ? couleurs[verdict.ton]
                : 'border-parchemin-200 bg-parchemin-100 text-stone-800 dark:border-encre-700 dark:bg-encre-800 dark:text-stone-200',
            jet.revele ? 'border-l-[3px] border-l-laiton-500' : '',
        ]"
        role="status"
        :aria-label="resume"
    >
        <div class="flex items-baseline gap-2">
            <De class="h-4 w-4 shrink-0 self-center opacity-70" />

            <span class="text-[11px] font-semibold uppercase tracking-[0.14em]">
                {{ jet.revele ? 'Jet caché, révélé' : 'Jet de dés' }}
            </span>

            <span v-if="jet.personnage" class="truncate font-medium">
                · {{ jet.personnage }}
            </span>

            <span
                v-if="verdict"
                class="ml-auto shrink-0 rounded px-2 py-0.5 text-[11px] font-bold uppercase tracking-wide"
                :class="
                    jet.critique || jet.echecCritique
                        ? 'bg-parchemin-50 dark:bg-encre-900'
                        : 'bg-parchemin-50/70 dark:bg-encre-900/70'
                "
            >
                {{ verdict.texte }}
            </span>
        </div>

        <!-- La raison, ENTIERE et a taille de lecture.

             Le MJ y met souvent la table des issues (« 1-20 : rien avant
             une semaine ; 21-70 : une offre dans deux jours »). C'est elle
             qui donne son sens au resultat : la tronquer ou la reduire
             laisse le joueur devant un nombre muet. -->
        <p v-if="jet.raison" class="mt-2">
            {{ jet.raison }}
        </p>

        <!-- Le detail entier, comme les regles l'exigent (section 1) : un
             jet dont on ne verrait que le resultat ne serait pas
             verifiable. -->
        <div
            class="mt-2 flex items-center justify-between gap-3 border-t pt-2"
            :class="
                verdict
                    ? 'border-current/20'
                    : 'border-parchemin-200 dark:border-encre-700'
            "
        >
            <span class="font-mono text-xs opacity-80">
                {{ jet.expression }} = {{ detail }}
                <template
                    v-if="
                        jet.difficulte !== null && jet.difficulte !== undefined
                    "
                >
                    · seuil {{ jet.difficulte }}
                </template>
            </span>

            <!-- Le chiffre qu'on cherche des yeux. -->
            <span class="font-mono text-3xl font-bold leading-none">
                {{ jet.total }}
            </span>
        </div>
    </div>
</template>
