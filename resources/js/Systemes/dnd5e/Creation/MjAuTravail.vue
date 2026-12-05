<script setup>
/**
 * Le MJ travaille : l'écran entier le dit, le formulaire a cédé la place.
 *
 * Même rôle que son homonyme de la Terre du Milieu, avec les étapes de ce
 * jeu-ci. En dessous, une relecture de ce que le joueur a demandé, avec les
 * descriptions du document : c'est la lecture d'attente, et c'est aussi la
 * dernière occasion de remarquer qu'on s'est trompé de classe.
 */
import IndicateurAttente from '@/Components/Jeu/IndicateurAttente.vue';

const props = defineProps({
    /** Les réponses envoyées au MJ. */
    reponses: { type: Object, required: true },

    /** Les choix proposés, avec leurs descriptions : la matière à relire. */
    choix: { type: Object, required: true },
});

const parNom = (liste, nom) =>
    (liste ?? []).find(
        (c) => c.nom.toLowerCase() === (nom ?? '').trim().toLowerCase(),
    );

const race = parNom(props.choix?.races, props.reponses?.race);
const sousRace = parNom(race?.sous_races, props.reponses?.sous_race);
const classe = parNom(props.choix?.classes, props.reponses?.classe);
const alignement = (props.choix?.alignements ?? []).find(
    (a) => a.nom === props.reponses?.alignement,
);

/** Les réponses libres, montrées telles qu'envoyées. */
const libres = [
    ['Historique', props.reponses?.historique],
    ['Nom voulu', props.reponses?.nom],
    ['Ce qui le pousse', props.reponses?.motivation],
    ['Ambiance', props.reponses?.ambiance],
].filter(([, valeur]) => (valeur ?? '').trim() !== '');
</script>

<template>
    <div
        class="animate-apparait rounded-lg border border-parchemin-200 bg-parchemin-50 p-6 dark:border-encre-700 dark:bg-encre-800 sm:p-8"
    >
        <IndicateurAttente
            titre="Le maître du jeu écrit votre fiche"
            detail="Il répartit vos six valeurs selon ce que vous avez décrit, applique vos bonus de race et choisit l'équipement de votre classe. Comptez une poignée de secondes."
        />

        <ol class="mt-6 space-y-3 text-sm">
            <li
                class="flex items-center gap-2 text-emerald-800 dark:text-emerald-300"
            >
                <span aria-hidden="true">✓</span>
                Vingt-quatre dés lancés par le serveur, six fois 4d6
            </li>
            <li
                class="flex items-center gap-2 text-emerald-800 dark:text-emerald-300"
            >
                <span aria-hidden="true">✓</span>
                Bonus de race figés avec les dés
            </li>
            <li
                class="flex items-center gap-2 text-stone-500 dark:text-stone-400"
            >
                <span
                    class="inline-block h-3 w-3 animate-pulse-slow rounded-full border-2 border-amber-600"
                    aria-hidden="true"
                ></span>
                Répartition et habillage par le maître du jeu
            </li>
        </ol>

        <!-- La relecture : qui a été demandé, dans les mots du document. -->
        <div
            v-if="race || classe || alignement || libres.length"
            class="mt-6 border-t border-parchemin-200 pt-5 dark:border-encre-700"
        >
            <h3 class="mention">Ce que vous avez demandé</h3>

            <dl class="mt-3 space-y-3">
                <div v-if="race">
                    <dt
                        class="font-semibold text-stone-800 dark:text-stone-200"
                    >
                        {{ race.nom
                        }}<template v-if="sousRace">
                            ({{ sousRace.nom }})</template
                        >
                        <span
                            v-if="race.bonus"
                            class="font-normal text-stone-500 dark:text-stone-400"
                        >
                            · {{ race.bonus
                            }}<template v-if="sousRace?.bonus">
                                puis {{ sousRace.bonus }}</template
                            >
                        </span>
                    </dt>
                    <dd
                        v-if="race.description"
                        class="mt-0.5 text-sm text-stone-600 dark:text-stone-400"
                    >
                        {{ race.description }}
                    </dd>
                </div>

                <div v-if="classe">
                    <dt
                        class="font-semibold text-stone-800 dark:text-stone-200"
                    >
                        {{ classe.nom }}
                        <span
                            class="font-normal tabular-nums text-stone-500 dark:text-stone-400"
                        >
                            · {{ classe.de_de_vie }} ·
                            {{ classe.sauvegardes.join(' ') }}
                        </span>
                    </dt>
                    <dd
                        v-if="classe.description"
                        class="mt-0.5 text-sm text-stone-600 dark:text-stone-400"
                    >
                        {{ classe.description }}
                    </dd>
                </div>

                <div v-if="alignement">
                    <dt
                        class="font-semibold text-stone-800 dark:text-stone-200"
                    >
                        {{ alignement.nom }}
                    </dt>
                    <dd
                        v-if="alignement.description"
                        class="mt-0.5 text-sm text-stone-600 dark:text-stone-400"
                    >
                        {{ alignement.description }}
                    </dd>
                </div>

                <div v-for="[titre, valeur] in libres" :key="titre">
                    <dt
                        class="text-xs uppercase tracking-wide text-stone-400 dark:text-stone-500"
                    >
                        {{ titre }}
                    </dt>
                    <dd class="text-sm text-stone-700 dark:text-stone-300">
                        {{ valeur }}
                    </dd>
                </div>
            </dl>
        </div>
    </div>
</template>
