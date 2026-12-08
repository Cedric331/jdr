<script setup>
import { computed, ref } from 'vue';

/**
 * Le journal de la partie.
 *
 * Il était rangé par type, ce qui est un classement d'archive : bien
 * ordonné, mais il perdait ce qui fait un journal, la suite des
 * événements. On le rend donc dans l'ordre où l'histoire les a produits,
 * et le tri par type devient un FILTRE, qui se défait d'un clic.
 *
 * Le filtre est tenu ici et non envoyé au serveur : les entrées sont déjà
 * toutes là, les redemander ferait un aller-retour pour masquer des lignes
 * qu'on a sous les yeux, et couperait le fil pendant la requête.
 */
const props = defineProps({
    entrees: { type: Array, default: () => [] },
});

const LIBELLES = {
    pnj: 'PNJ',
    lieu: 'Lieux',
    objet: 'Objets',
    quete: 'Quêtes',
    evenement: 'Événements',
    faction: 'Factions',
};

/** Au singulier, pour l'étiquette d'une entrée. */
const SINGULIERS = {
    pnj: 'PNJ',
    lieu: 'Lieu',
    objet: 'Objet',
    quete: 'Quête',
    evenement: 'Événement',
    faction: 'Faction',
};

/**
 * Le filet de tranche, par type.
 *
 * Dans une liste chronologique, les types se mélangent : une couleur de
 * bord permet de retrouver tous les PNJ du coin de l'œil, sans défaire la
 * chronologie ni activer un filtre.
 */
const TRANCHES = {
    pnj: 'bg-laiton-400',
    lieu: 'bg-lierre-500',
    objet: 'bg-laiton-600',
    quete: 'bg-cire-400',
    evenement: 'bg-stone-400',
    faction: 'bg-lierre-700',
};

/**
 * Les six attitudes de la section 9, de la plus franche à la pire.
 *
 * La couleur n'est pas un ornement : l'attitude décide de l'accueil, des
 * prix et des jets de Charisme. On doit voir d'un coup d'œil qui nous
 * veut du mal.
 *
 * La palette est celle de la maison, et la grammaire celle des boutons du
 * courrier : LIERRE pour ce qui est vivant ou accompli, LAITON pour ce qui
 * hésite, CIRE pour ce qui est perdu ou hostile, parchemin/encre pour le
 * neutre. Les teintes d'usine (emerald, amber, sky) demandaient en plus
 * des nuances de cire qui n'existaient pas : « mort » se lisait rouge sur
 * rouge, et rien n'échouait à la compilation (bug du 8 décembre 2026).
 * Chaque paire fond/texte est vérifiée au contraste, >= 5:1 dans les deux
 * thèmes.
 */
const TONS_ATTITUDE = {
    'allié fidèle':
        'bg-lierre-200 text-lierre-700 dark:bg-lierre-700/50 dark:text-lierre-300',
    'allie fidele':
        'bg-lierre-200 text-lierre-700 dark:bg-lierre-700/50 dark:text-lierre-300',
    amical: 'bg-lierre-100 text-lierre-700 dark:bg-lierre-700/30 dark:text-lierre-300',
    neutre: 'bg-parchemin-200 text-stone-700 dark:bg-encre-700 dark:text-stone-300',
    méfiant:
        'bg-laiton-300/50 text-laiton-700 dark:bg-laiton-700/40 dark:text-laiton-300',
    mefiant:
        'bg-laiton-300/50 text-laiton-700 dark:bg-laiton-700/40 dark:text-laiton-300',
    hostile: 'bg-cire-100 text-cire-700 dark:bg-cire-700/40 dark:text-cire-300',
    'ennemi juré':
        'bg-cire-200 text-cire-700 dark:bg-cire-700/60 dark:text-cire-200',
    'ennemi jure':
        'bg-cire-200 text-cire-700 dark:bg-cire-700/60 dark:text-cire-200',
};

/** Les statuts qu'on rencontre, et ce qu'ils veulent dire d'un coup d'œil. */
const TONS_STATUT = {
    'en cours':
        'bg-laiton-300/50 text-laiton-700 dark:bg-laiton-700/40 dark:text-laiton-300',
    accomplie:
        'bg-lierre-200 text-lierre-700 dark:bg-lierre-700/50 dark:text-lierre-300',
    accompli:
        'bg-lierre-200 text-lierre-700 dark:bg-lierre-700/50 dark:text-lierre-300',
    réussie:
        'bg-lierre-200 text-lierre-700 dark:bg-lierre-700/50 dark:text-lierre-300',
    échouée: 'bg-cire-100 text-cire-700 dark:bg-cire-700/40 dark:text-cire-300',
    echouee: 'bg-cire-100 text-cire-700 dark:bg-cire-700/40 dark:text-cire-300',
    abandonnée:
        'bg-parchemin-200 text-stone-600 dark:bg-encre-700 dark:text-stone-400',
    mort: 'bg-cire-200 text-cire-700 dark:bg-cire-700/60 dark:text-cire-200',
    disparu:
        'bg-parchemin-200 text-stone-600 dark:bg-encre-700 dark:text-stone-400',
};

const NEUTRE =
    'bg-parchemin-200 text-stone-700 dark:bg-encre-700 dark:text-stone-300';

const ton = (table, valeur) =>
    table[
        String(valeur ?? '')
            .toLowerCase()
            .trim()
    ] ?? NEUTRE;

const typeChoisi = ref(null);

/**
 * La recherche, locale elle aussi, et pour la même raison que le filtre :
 * les entrées sont déjà toutes là. Sur une campagne de plusieurs séances,
 * retrouver « le forgeron de Bree » en faisant défiler quarante entrées
 * ne se fait pas en pleine partie.
 */
const recherche = ref('');

/**
 * Sans accents ni majuscules : un joueur qui tape « epee » doit trouver
 * « Épée ». La décomposition Unicode évite d'entretenir une table.
 */
const plat = (texte) =>
    String(texte ?? '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');

/** Tout ce qu'une entrée a de lisible : titre, texte, étiquettes, faits. */
const correspond = (entree, aiguille) =>
    [
        entree.title,
        entree.content,
        entree.attitude,
        entree.statut,
        ...(entree.faits ?? []).flatMap((f) => [f.libelle, f.valeur]),
    ].some((champ) => plat(champ).includes(aiguille));

/**
 * Les filtres proposés : seulement les types réellement présents.
 *
 * Offrir « Factions » à une table qui n'en a rencontré aucune donnerait un
 * bouton qui ne fait rien, et laisserait croire qu'il manque quelque chose.
 */
const typesPresents = computed(() => {
    const comptes = new Map();

    for (const e of props.entrees) {
        comptes.set(e.type, (comptes.get(e.type) ?? 0) + 1);
    }

    return [...comptes.entries()].map(([type, nombre]) => ({
        type,
        nombre,
        libelle: LIBELLES[type] ?? type,
    }));
});

/**
 * Une quête soldée n'est plus un fil ouvert : elle descend en bas de la
 * liste et s'estompe. Au dixième fil, le panneau devenait une pile où ce
 * qui reste à faire se noyait dans ce qui est fini.
 */
const STATUTS_SOLDES = new Set([
    'accomplie',
    'accompli',
    'reussie',
    'echouee',
    'abandonnee',
    'terminee',
    'resolue',
]);

const soldee = (entree) =>
    entree.type === 'quete' && STATUTS_SOLDES.has(plat(entree.statut).trim());

/** Du plus récent au plus ancien : c'est ce qu'on vient de vivre. */
const visibles = computed(() => {
    const aiguille = plat(recherche.value.trim());

    const filtrees = props.entrees.filter(
        (e) =>
            (!typeChoisi.value || e.type === typeChoisi.value) &&
            (aiguille === '' || correspond(e, aiguille)),
    );

    const recentes = [...filtrees].reverse();

    // Partition stable : les fils ouverts d'abord, les soldés en pied.
    return [...recentes.filter((e) => !soldee(e)), ...recentes.filter(soldee)];
});

const basculer = (type) => {
    typeChoisi.value = typeChoisi.value === type ? null : type;
};
</script>

<template>
    <div class="p-4">
        <p
            v-if="entrees.length === 0"
            class="text-sm text-stone-500 dark:text-stone-400"
        >
            Le journal se remplira au fil de l'aventure : PNJ rencontrés, lieux
            traversés, objets trouvés, quêtes en cours.
        </p>

        <template v-else>
            <!-- La recherche. `type="search"` donne la croix d'effacement
                 du navigateur : pas de bouton à dessiner ni à câbler. -->
            <input
                v-model="recherche"
                type="search"
                placeholder="Rechercher un nom, un lieu, une quête…"
                aria-label="Rechercher dans le journal"
                class="mb-2 w-full rounded border border-parchemin-200 bg-parchemin-50/60 px-2 py-1 text-sm text-stone-800 placeholder:text-stone-400 focus:border-laiton-400 focus:outline-none dark:border-encre-700 dark:bg-encre-800/60 dark:text-stone-200 dark:placeholder:text-stone-500 dark:focus:border-laiton-600"
            />

            <!-- Le filtre. Un second clic sur le même bouton le relâche :
                 pas de bouton « tout » qui prendrait une place de plus. -->
            <div class="mb-3 flex flex-wrap gap-1">
                <button
                    v-for="t in typesPresents"
                    :key="t.type"
                    type="button"
                    class="mention rounded border px-2 py-1 transition"
                    :class="
                        typeChoisi === t.type
                            ? 'border-laiton-400 bg-parchemin-50 text-stone-900 dark:border-laiton-600 dark:bg-encre-800 dark:text-stone-100'
                            : 'border-transparent text-stone-400 hover:text-stone-700 dark:text-stone-600 dark:hover:text-stone-300'
                    "
                    :aria-pressed="typeChoisi === t.type"
                    @click="basculer(t.type)"
                >
                    {{ t.libelle }}
                    <span class="opacity-60">{{ t.nombre }}</span>
                </button>
            </div>

            <p
                v-if="visibles.length === 0"
                class="text-sm text-stone-500 dark:text-stone-400"
            >
                Rien dans le journal ne correspond à cette recherche.
            </p>

            <ul class="space-y-3">
                <li
                    v-for="entree in visibles"
                    :key="entree.id"
                    class="feuille relative overflow-hidden py-2.5 pl-4 pr-3"
                    :class="soldee(entree) ? 'opacity-60' : ''"
                >
                    <!-- La tranche du dossier : on reconnaît un PNJ d'un
                         lieu sans avoir à lire, et sans défaire l'ordre. -->
                    <span
                        class="absolute inset-y-0 left-0 w-1 opacity-80"
                        :class="TRANCHES[entree.type] ?? 'bg-laiton-300'"
                        aria-hidden="true"
                    ></span>

                    <div class="flex items-baseline justify-between gap-2">
                        <p
                            class="text-sm font-medium text-stone-800 dark:text-stone-200"
                        >
                            {{ entree.title }}
                        </p>
                        <span class="mention shrink-0">
                            {{ SINGULIERS[entree.type] ?? entree.type }}
                        </span>
                    </div>

                    <!-- Les étiquettes : attitude et statut décident de
                         l'accueil, des prix et des jets. Noyées dans le
                         texte, il fallait les y chercher à chaque fois. -->
                    <div
                        v-if="
                            entree.attitude || entree.statut || entree.dateDeJeu
                        "
                        class="mt-1 flex flex-wrap items-center gap-1"
                    >
                        <span
                            v-if="entree.attitude"
                            class="rounded px-1.5 py-0.5 text-[11px] font-medium"
                            :class="ton(TONS_ATTITUDE, entree.attitude)"
                        >
                            {{ entree.attitude }}
                        </span>

                        <span
                            v-if="entree.statut"
                            class="rounded px-1.5 py-0.5 text-[11px] font-medium"
                            :class="ton(TONS_STATUT, entree.statut)"
                        >
                            {{ entree.statut }}
                        </span>

                        <span
                            v-if="entree.dateDeJeu"
                            class="text-[11px] italic text-laiton-600 dark:text-laiton-400"
                        >
                            {{ entree.dateDeJeu }}
                        </span>
                    </div>

                    <p
                        v-if="entree.content"
                        class="mt-1.5 whitespace-pre-line text-xs leading-relaxed text-stone-600 dark:text-stone-400"
                    >
                        {{ entree.content }}
                    </p>

                    <!-- Les faits, en colonnes alignées. Écrits en prose,
                         un rôle, des points de vie et un équipement se
                         lisent comme une phrase ; ici ils se consultent. -->
                    <dl
                        v-if="entree.faits?.length"
                        class="mt-1.5 space-y-0.5 border-t border-parchemin-200 pt-1.5 text-[11px] dark:border-encre-700"
                    >
                        <div
                            v-for="fait in entree.faits"
                            :key="fait.cle"
                            class="flex gap-2"
                        >
                            <dt
                                class="w-20 shrink-0 text-stone-400 dark:text-stone-500"
                            >
                                {{ fait.libelle }}
                            </dt>
                            <dd class="text-stone-600 dark:text-stone-400">
                                {{ fait.valeur }}
                            </dd>
                        </div>
                    </dl>
                </li>
            </ul>
        </template>
    </div>
</template>
