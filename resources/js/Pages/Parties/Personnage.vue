<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import IndicateurAttente from '@/Components/Jeu/IndicateurAttente.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useDictee } from '@/Composables/useDictee';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onUnmounted, ref, watch } from 'vue';

const props = defineProps({
    partie: Object,
    personnage: Object,
    retouchesRestantes: Number,
    choix: Object,
    enAttente: Array,
});

const CARACS = [
    ['force', 'Force'],
    ['endurance', 'Endurance'],
    ['dexterite', 'Dextérité'],
    ['intelligence', 'Intelligence'],
    ['perception', 'Perception'],
    ['charisme', 'Charisme'],
];

const etat = computed(() => props.personnage?.etat ?? null);
const fiche = computed(() => props.personnage?.fiche ?? null);
const echanges = computed(() => props.personnage?.echanges ?? []);

const reponses = props.personnage?.reponses ?? {};

/**
 * Les sept questions de création des règles (section 2.1).
 *
 * Elles proposent des choix sans jamais les imposer : les règles disent
 * « choix proposés, réponse libre possible ». D'où des champs avec
 * suggestions plutôt que des listes fermées.
 */
const form = useForm({
    peuple: reponses.peuple ?? '',
    role: reponses.role ?? '',
    origine: reponses.origine ?? '',
    epoque: reponses.epoque ?? '',
    lieu_depart: reponses.lieu_depart ?? '',
    motivation: reponses.motivation ?? '',
    ambiance: reponses.ambiance ?? '',
    nom: reponses.nom ?? '',
    age: reponses.age ?? '',
    talents: reponses.talents ?? ['', ''],
    description: reponses.description ?? props.personnage?.brief ?? '',
});

/** Le bonus du peuple choisi, s'il figure au tableau des règles. */
const bonusDuPeuple = computed(
    () =>
        props.choix.peuples.find(
            (p) => p.nom.toLowerCase() === form.peuple.trim().toLowerCase(),
        )?.bonus ?? null,
);

/**
 * Le multiplicateur de fortune du rôle saisi.
 *
 * Le rôle n'est pas qu'une étiquette : il décide de la fortune de départ
 * (règles, section 6). Le joueur doit le voir au moment de choisir.
 */
const multiplicateurDuRole = computed(() => {
    const saisi = form.role.trim().toLowerCase();
    if (!saisi) return null;

    for (const [mult, roles] of Object.entries(props.choix.roles)) {
        if (roles.some((r) => saisi.includes(r.toLowerCase()))) {
            return mult;
        }
    }

    return null;
});

/**
 * Les bornes d'âge du peuple saisi.
 *
 * « Un âge au-delà du maximum de son peuple, ou en dessous de la majorité,
 * est refusé. » Autant les montrer : se faire refuser un âge qu'on ne
 * pouvait pas deviner n'apprend rien au joueur.
 */
const agesDuPeuple = computed(() => {
    const saisi = form.peuple.trim().toLowerCase();
    if (!saisi) return null;

    return (
        (props.choix.ages ?? []).find((a) => saisi.includes(a.peuple)) ?? null
    );
});

const bornesDAge = computed(() => {
    const t = agesDuPeuple.value;
    if (!t) return null;

    const majorite = `majeur à ${t.majorite} ans`;
    const max = t.max > 0 ? `, vit jusqu'à ${t.max}` : ', immortel';
    const venerable = t.venerable ? `, vénérable à ${t.venerable}` : '';

    return majorite + max + venerable + '.';
});

/** Tous les talents du document, à plat, pour les suggestions. */
const tousLesTalents = computed(() =>
    Object.values(props.choix.talents ?? {}).flat(),
);

/**
 * Cliquer un exemple le pose dans le premier champ encore vide.
 *
 * Le catalogue est long : le recopier à la main invite à la faute de
 * frappe, et un talent mal orthographié ne sera reconnu ni par le MJ ni
 * par les jets.
 */
const choisirTalent = (talent) => {
    const libre = form.talents.findIndex((t) => !t || !t.trim());

    form.talents[libre === -1 ? 0 : libre] = talent;
};

const retouche = useForm({ precisions: '' });

const champ = ref(null);

/**
 * Dictée : le texte s'ajoute au champ, il n'est jamais envoyé tout seul.
 * Décrire son personnage à voix haute est plus naturel que de l'écrire.
 */
let socle = '';

const dictee = useDictee({
    surTexteFinal: (texte) => {
        socle = (socle + ' ' + texte).trim();
        form.description = socle;
    },
});

watch(dictee.enEcoute, (actif) => {
    if (actif) socle = form.description;
});

// Le texte reconnu s'écrit dans le champ au fil de la parole : on voit sa
// phrase se former là où on la corrigera.
watch(dictee.transcriptionPartielle, (partiel) => {
    if (!dictee.enEcoute.value) return;

    form.description = (socle + ' ' + partiel).trim();
});

const soumettre = () =>
    form.post(route('parties.personnage.store', props.partie.slug), {
        preserveScroll: true,
    });

const demanderAutreVersion = () => {
    if (retouche.precisions.trim() === '') return;

    retouche.post(route('parties.personnage.retoucher', props.partie.slug), {
        preserveScroll: true,
        onSuccess: () => retouche.reset(),
    });
};

/**
 * Le joueur accepte sa fiche.
 *
 * Il repart directement à la table : c'est la seule sortie de la création,
 * et elle ne doit pas demander de chercher un lien de retour.
 */
const validerLaFiche = () =>
    router.post(route('parties.personnage.valider', props.partie.slug));

/**
 * Tant que le MJ travaille, on redemande la page.
 *
 * Un simple rafraîchissement suffit : la génération dure quelques secondes
 * et ne concerne qu'un joueur. Ouvrir une connexion temps réel pour cela
 * serait disproportionné.
 */
let minuteur = null;

const surveiller = () => {
    clearInterval(minuteur);

    if (etat.value !== 'en_attente') return;

    minuteur = setInterval(() => {
        router.reload({
            only: ['personnage', 'retouchesRestantes', 'enAttente'],
        });
    }, 3000);
};

watch(etat, surveiller, { immediate: true });
onUnmounted(() => clearInterval(minuteur));
</script>

<template>
    <Head title="Votre personnage" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-baseline justify-between">
                <h2
                    class="text-xl font-semibold leading-tight text-stone-800 dark:text-stone-200"
                >
                    Votre personnage
                </h2>
                <Link
                    :href="route('parties.show', partie.slug)"
                    class="text-sm text-stone-600 underline hover:text-stone-900 dark:text-stone-400 dark:hover:text-stone-100"
                >
                    {{ partie.titre }}
                </Link>
            </div>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-3xl space-y-6 px-4 sm:px-6 lg:px-8">
                <!-- L'echec d'abord. Au pied du formulaire, il passait
                     inapercu derriere sept champs a relire. -->
                <IndicateurAttente
                    v-if="etat === 'echec' && personnage?.erreur"
                    titre="Création du personnage"
                    :erreur="personnage.erreur"
                >
                    <template #actions>
                        <p class="text-xs text-rose-800 dark:text-rose-300">
                            Vos dés sont conservés : renvoyer le formulaire
                            rejoue l'interprétation sur les mêmes valeurs, il
                            n'y a rien à retirer.
                        </p>
                    </template>
                </IndicateurAttente>
                <!-- Le formulaire ne reste que tant que rien n'est lancé :
                     dès la soumission, il cède la place à l'attente. -->
                <form
                    v-if="etat === null || etat === 'echec'"
                    @submit.prevent="soumettre"
                    class="feuille grain-papier space-y-6 p-6 sm:p-8"
                >
                    <div>
                        <h3 class="titre-ouvrage text-lg">
                            Qui voulez-vous incarner ?
                        </h3>
                        <p
                            class="mt-1 text-sm leading-relaxed text-stone-600 dark:text-stone-400"
                        >
                            Ce sont les questions que pose le maître du jeu
                            avant toute partie. Seuls le peuple et le rôle sont
                            obligatoires : ils décident de vos bonus et de votre
                            fortune. Laissez le reste vide et le MJ tranchera
                            pour vous.
                        </p>
                    </div>

                    <!-- Les deux réponses qui ont un effet chiffré. -->
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <InputLabel for="peuple" value="Peuple" />
                            <TextInput
                                id="peuple"
                                v-model="form.peuple"
                                list="liste-peuples"
                                class="mt-1 block w-full"
                                required
                                :disabled="etat === 'en_attente'"
                                placeholder="Nain, Elfe, Hobbit…"
                            />
                            <datalist id="liste-peuples">
                                <option
                                    v-for="p in choix.peuples"
                                    :key="p.nom"
                                    :value="p.nom"
                                />
                            </datalist>
                            <p
                                v-if="bonusDuPeuple"
                                class="mt-1 text-xs text-emerald-800 dark:text-emerald-300"
                            >
                                {{ bonusDuPeuple }}
                            </p>
                            <p
                                v-else
                                class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                            >
                                Un peuple hors de la liste : le MJ fixera ses
                                bonus avant le tirage.
                            </p>
                            <InputError
                                class="mt-1"
                                :message="form.errors.peuple"
                            />
                        </div>

                        <div>
                            <InputLabel for="role" value="Rôle ou métier" />
                            <TextInput
                                id="role"
                                v-model="form.role"
                                list="liste-roles"
                                class="mt-1 block w-full"
                                required
                                :disabled="etat === 'en_attente'"
                                placeholder="pisteur, marchand, capitaine…"
                            />
                            <datalist id="liste-roles">
                                <template
                                    v-for="(roles, mult) in choix.roles"
                                    :key="mult"
                                >
                                    <option
                                        v-for="r in roles"
                                        :key="r"
                                        :value="r"
                                    />
                                </template>
                            </datalist>
                            <p
                                v-if="multiplicateurDuRole"
                                class="mt-1 text-xs text-emerald-800 dark:text-emerald-300"
                            >
                                Fortune de départ : 1d100 ×
                                {{ multiplicateurDuRole }}
                            </p>
                            <p
                                v-else
                                class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                            >
                                Le rôle décide de votre fortune de départ.
                            </p>
                            <InputError
                                class="mt-1"
                                :message="form.errors.role"
                            />
                        </div>

                        <!-- L'âge est le TROISIÈME choix à effet chiffré,
                             après le peuple et le rôle : il modifie les
                             caractéristiques une fois les bonus de peuple
                             appliqués. -->
                        <div>
                            <InputLabel for="age" value="Âge" />
                            <TextInput
                                id="age"
                                v-model="form.age"
                                type="number"
                                min="1"
                                class="mt-1 block w-full"
                                required
                                :disabled="etat === 'en_attente'"
                                placeholder="en années"
                            />
                            <p
                                v-if="bornesDAge"
                                class="mt-1 text-xs text-emerald-800 dark:text-emerald-300"
                            >
                                {{ bornesDAge }}
                            </p>
                            <p
                                v-else
                                class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                            >
                                Chaque peuple a sa majorité et sa durée de vie.
                                Indiquez d'abord le peuple.
                            </p>
                            <InputError
                                class="mt-1"
                                :message="form.errors.age"
                            />
                        </div>
                    </div>

                    <!-- Les deux talents, avec le catalogue du document
                         sous les yeux : le joueur ne doit pas avoir à
                         deviner ce que les règles autorisent. -->
                    <div>
                        <InputLabel value="Vos deux talents" />
                        <p
                            class="mt-1 text-xs leading-relaxed text-stone-500 dark:text-stone-400"
                        >
                            Chacun donne +3 aux jets où il s'applique. Ils
                            doivent être cohérents avec votre peuple, votre
                            origine et votre rôle : le MJ peut refuser un talent
                            qui ne l'est pas. Un talent de combat ne concerne
                            qu'un type d'arme.
                        </p>

                        <div class="mt-2 grid gap-3 sm:grid-cols-2">
                            <div>
                                <TextInput
                                    id="talent-1"
                                    v-model="form.talents[0]"
                                    list="liste-talents"
                                    class="block w-full"
                                    required
                                    :disabled="etat === 'en_attente'"
                                    placeholder="Premier talent"
                                    aria-label="Premier talent"
                                />
                            </div>
                            <div>
                                <TextInput
                                    id="talent-2"
                                    v-model="form.talents[1]"
                                    list="liste-talents"
                                    class="block w-full"
                                    required
                                    :disabled="etat === 'en_attente'"
                                    placeholder="Second talent"
                                    aria-label="Second talent"
                                />
                            </div>
                        </div>

                        <datalist id="liste-talents">
                            <option
                                v-for="t in tousLesTalents"
                                :key="t"
                                :value="t"
                            />
                        </datalist>

                        <InputError
                            class="mt-1"
                            :message="
                                form.errors.talents ??
                                form.errors['talents.0'] ??
                                form.errors['talents.1']
                            "
                        />

                        <!-- Le catalogue des règles, en clair. -->
                        <dl
                            class="mt-3 grid gap-x-6 gap-y-2 sm:grid-cols-2 lg:grid-cols-3"
                        >
                            <div
                                v-for="(exemples, domaine) in choix.talents"
                                :key="domaine"
                            >
                                <dt class="mention">{{ domaine }}</dt>
                                <dd
                                    class="mt-0.5 text-xs leading-relaxed text-stone-600 dark:text-stone-400"
                                >
                                    <button
                                        v-for="(t, i) in exemples"
                                        :key="t"
                                        type="button"
                                        class="rounded px-0.5 underline-offset-2 transition hover:text-amber-800 hover:underline dark:hover:text-amber-300"
                                        :disabled="etat === 'en_attente'"
                                        @click="choisirTalent(t)"
                                    >
                                        {{ t
                                        }}{{
                                            i < exemples.length - 1 ? ',' : ''
                                        }}
                                    </button>
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Le décor : facultatif, mais c'est lui qui donne au
                         MJ de quoi écrire une scène d'ouverture qui vous
                         ressemble. -->
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <InputLabel for="origine" value="Origine" />
                            <TextInput
                                id="origine"
                                v-model="form.origine"
                                list="liste-lieux"
                                class="mt-1 block w-full"
                                :disabled="etat === 'en_attente'"
                                placeholder="D'où vient-il ?"
                            />
                        </div>

                        <div>
                            <InputLabel
                                for="lieu_depart"
                                value="Lieu de départ"
                            />
                            <TextInput
                                id="lieu_depart"
                                v-model="form.lieu_depart"
                                list="liste-lieux"
                                class="mt-1 block w-full"
                                :disabled="etat === 'en_attente'"
                                placeholder="Où commence l'aventure ?"
                            />
                        </div>

                        <datalist id="liste-lieux">
                            <option
                                v-for="l in choix.lieux"
                                :key="l"
                                :value="l"
                            />
                        </datalist>

                        <div>
                            <InputLabel for="epoque" value="Époque" />
                            <TextInput
                                id="epoque"
                                v-model="form.epoque"
                                list="liste-epoques"
                                class="mt-1 block w-full"
                                :disabled="etat === 'en_attente'"
                                placeholder="Troisième Âge…"
                            />
                            <datalist id="liste-epoques">
                                <option
                                    v-for="e in choix.epoques"
                                    :key="e"
                                    :value="e"
                                />
                            </datalist>
                        </div>

                        <div>
                            <InputLabel
                                for="ambiance"
                                value="Ambiance souhaitée"
                            />
                            <TextInput
                                id="ambiance"
                                v-model="form.ambiance"
                                list="liste-ambiances"
                                class="mt-1 block w-full"
                                :disabled="etat === 'en_attente'"
                                placeholder="Sombre, aventureuse…"
                            />
                            <datalist id="liste-ambiances">
                                <option
                                    v-for="a in choix.ambiances"
                                    :key="a"
                                    :value="a"
                                />
                            </datalist>
                        </div>
                    </div>

                    <div>
                        <InputLabel
                            for="motivation"
                            value="Motivation, qu'est-ce qui le pousse sur les routes ?"
                        />
                        <TextInput
                            id="motivation"
                            v-model="form.motivation"
                            class="mt-1 block w-full"
                            :disabled="etat === 'en_attente'"
                            placeholder="Retrouver son frère disparu, laver une dette, fuir un serment…"
                        />
                    </div>

                    <div>
                        <InputLabel for="nom" value="Nom (facultatif)" />
                        <TextInput
                            id="nom"
                            v-model="form.nom"
                            class="mt-1 block w-full"
                            :disabled="etat === 'en_attente'"
                            placeholder="Laissez vide : le MJ en proposera un"
                        />
                        <p
                            class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                        >
                            Le MJ choisira un nom adapté à votre peuple et à sa
                            langue, sindarin, rohirrique, khuzdul.
                        </p>
                    </div>

                    <div>
                        <div class="flex items-center justify-between">
                            <InputLabel
                                for="description"
                                value="Autre chose à ajouter ? (facultatif)"
                            />
                            <button
                                v-if="dictee.supportee.value"
                                type="button"
                                class="rounded px-2 py-1 text-xs transition"
                                :class="
                                    dictee.enEcoute.value
                                        ? 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300'
                                        : 'bg-parchemin-100 text-stone-600 hover:bg-stone-200 dark:bg-encre-700 dark:text-stone-300 dark:hover:bg-encre-800'
                                "
                                :title="
                                    dictee.enEcoute.value
                                        ? 'Terminer la dictée'
                                        : 'Le micro restera ouvert jusqu\'à ce que vous le refermiez'
                                "
                                @click="
                                    dictee.enEcoute.value
                                        ? dictee.arreter()
                                        : dictee.demarrer()
                                "
                            >
                                {{
                                    dictee.enEcoute.value
                                        ? '● Terminer la dictée'
                                        : '🎤 Dicter'
                                }}
                            </button>
                        </div>
                        <textarea
                            id="description"
                            ref="champ"
                            v-model="form.description"
                            rows="5"
                            maxlength="1500"
                            :disabled="etat === 'en_attente'"
                            class="mt-1 block max-h-96 min-h-[7rem] w-full resize-y rounded-md border-parchemin-200 shadow-sm focus:border-amber-500 focus:ring-amber-500 disabled:bg-parchemin-100 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200 dark:placeholder:text-stone-500"
                            placeholder="Son caractère, son passé, une cicatrice, une haine tenace… Tout ce qui ne rentrait pas dans les cases."
                        ></textarea>
                        <p
                            v-if="dictee.enEcoute.value"
                            class="mt-1 text-xs italic text-stone-400 dark:text-stone-500"
                            aria-live="polite"
                        >
                            Je vous écoute. Prenez le temps de réfléchir, le
                            micro reste ouvert.
                        </p>
                        <InputError
                            class="mt-2"
                            :message="form.errors.description"
                        />
                    </div>

                    <div class="flex items-center gap-4">
                        <PrimaryButton :disabled="form.processing">
                            {{
                                etat === 'echec'
                                    ? 'Relancer la création'
                                    : 'Créer mon personnage'
                            }}
                        </PrimaryButton>
                        <p class="text-xs text-stone-500 dark:text-stone-400">
                            Les dés seront lancés une seule fois, dès l'envoi.
                        </p>
                    </div>
                </form>

                <!-- Les dés, une fois tombés. Ils ne changeront plus. -->
                <div
                    v-if="
                        etat !== null &&
                        etat !== 'echec' &&
                        personnage?.tirage?.valeurs?.length
                    "
                    class="rounded-lg border border-parchemin-200 bg-parchemin-100 p-5 dark:border-encre-700 dark:bg-encre-800"
                >
                    <h3
                        class="text-xs font-medium uppercase tracking-wide text-stone-500 dark:text-stone-400"
                    >
                        Vos dés
                    </h3>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <span
                            v-for="(v, i) in personnage.tirage.valeurs"
                            :key="i"
                            class="inline-flex h-9 w-9 items-center justify-center rounded border border-parchemin-200 bg-parchemin-50 font-mono text-sm text-stone-800 dark:border-encre-700 dark:bg-encre-800 dark:text-stone-200"
                        >
                            {{ v }}
                        </span>
                    </div>
                    <p class="mt-3 text-sm text-stone-600 dark:text-stone-400">
                        Fortune de départ :
                        <span class="font-mono">{{
                            personnage.tirage.fortuneBrute
                        }}</span>
                        × {{ personnage.tirage.multiplicateur }} =
                        <span class="font-mono">{{
                            personnage.tirage.fortune
                        }}</span>
                        pa
                    </p>
                    <p class="mt-2 text-xs text-stone-500 dark:text-stone-400">
                        Ces six dés ont été lancés une seule fois, par le
                        serveur. Ils ne seront pas relancés : demander une autre
                        version change l'interprétation, jamais les valeurs.
                    </p>
                </div>

                <!-- Le MJ travaille. L'écran dit ce qui se passe plutôt
                     que de laisser le joueur devant un formulaire figé. -->
                <div
                    v-if="etat === 'en_attente'"
                    class="animate-apparait rounded-lg border border-parchemin-200 bg-parchemin-50 p-6 dark:border-encre-700 dark:bg-encre-800 sm:p-8"
                >
                    <IndicateurAttente
                        titre="Le maître du jeu écrit votre fiche"
                        detail="Il répartit vos valeurs selon ce que vous avez décrit, applique les bonus de votre peuple et choisit son équipement. Comptez une poignée de secondes."
                    />

                    <ol class="mt-6 space-y-3 text-sm">
                        <li
                            class="flex items-center gap-2 text-emerald-800 dark:text-emerald-300"
                        >
                            <span aria-hidden="true">✓</span>
                            Six d20 lancés par le serveur
                        </li>
                        <li
                            class="flex items-center gap-2 text-emerald-800 dark:text-emerald-300"
                        >
                            <span aria-hidden="true">✓</span>
                            Fortune de départ tirée
                        </li>
                        <li
                            class="flex items-center gap-2 text-stone-500 dark:text-stone-400"
                        >
                            <span
                                class="inline-block h-3 w-3 animate-pulse-slow rounded-full border-2 border-amber-600"
                                aria-hidden="true"
                            ></span>
                            Interprétation par le maître du jeu
                        </li>
                    </ol>
                </div>

                <!-- Le dialogue : ce que le MJ explique, ce que le joueur
                     demande en retour. -->
                <div
                    v-if="echanges.length"
                    class="space-y-3 rounded-lg border border-parchemin-200 bg-parchemin-50 p-5 dark:border-encre-700 dark:bg-encre-800 sm:p-6"
                >
                    <h3
                        class="text-xs font-medium uppercase tracking-wide text-stone-500 dark:text-stone-400"
                    >
                        Avec le maître du jeu
                    </h3>

                    <div
                        v-for="(echange, i) in echanges"
                        :key="i"
                        :class="
                            echange.de === 'mj'
                                ? ''
                                : 'rounded-md bg-parchemin-100 px-3 py-2 dark:bg-encre-800'
                        "
                    >
                        <p
                            class="text-xs font-medium text-stone-500 dark:text-stone-400"
                        >
                            {{ echange.de === 'mj' ? 'Maître du jeu' : 'Vous' }}
                        </p>
                        <p
                            class="mt-0.5 whitespace-pre-wrap leading-relaxed"
                            :class="
                                echange.de === 'mj'
                                    ? 'font-serif text-[15px] text-stone-800 dark:text-stone-200'
                                    : 'text-sm text-stone-600 dark:text-stone-400'
                            "
                        >
                            {{ echange.texte }}
                        </p>
                    </div>
                </div>

                <!-- La fiche, une fois prête. -->
                <div v-if="etat === 'prete' && fiche" class="space-y-6">
                    <div
                        class="rounded-lg bg-parchemin-50 p-6 shadow-sm dark:bg-encre-800 sm:p-8"
                    >
                        <h3
                            class="font-serif text-2xl text-stone-900 dark:text-stone-100"
                        >
                            {{ personnage.nom }}
                        </h3>
                        <p
                            class="mt-1 text-sm text-stone-500 dark:text-stone-400"
                        >
                            {{ fiche.peuple }} · {{ fiche.role }}
                            <span v-if="fiche.origine">
                                · {{ fiche.origine }}</span
                            >
                        </p>

                        <p
                            v-if="fiche.resume"
                            class="mt-4 text-stone-700 dark:text-stone-300"
                        >
                            {{ fiche.resume }}
                        </p>

                        <dl
                            class="mt-6 grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:grid-cols-3"
                        >
                            <template
                                v-for="[cle, libelle] in CARACS"
                                :key="cle"
                            >
                                <div
                                    class="flex justify-between border-b border-stone-100 pb-1 dark:border-encre-700"
                                >
                                    <dt
                                        class="text-stone-600 dark:text-stone-400"
                                    >
                                        {{ libelle }}
                                    </dt>
                                    <dd
                                        class="font-mono text-stone-900 dark:text-stone-100"
                                    >
                                        {{
                                            fiche.caracteristiques?.[cle] ?? ' '
                                        }}
                                    </dd>
                                </div>
                            </template>
                        </dl>

                        <dl
                            class="mt-4 grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:grid-cols-3"
                        >
                            <div class="flex justify-between">
                                <dt class="text-stone-600 dark:text-stone-400">
                                    Points de vie
                                </dt>
                                <dd class="font-mono">
                                    {{ fiche.pv?.actuels }} /
                                    {{ fiche.pv?.max }}
                                </dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-stone-600 dark:text-stone-400">
                                    Défense
                                </dt>
                                <dd class="font-mono">{{ fiche.defense }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-stone-600 dark:text-stone-400">
                                    Argent
                                </dt>
                                <dd class="font-mono">
                                    {{ fiche.argent_pa }} pa
                                </dd>
                            </div>
                        </dl>

                        <div v-if="fiche.inventaire?.length" class="mt-6">
                            <h4
                                class="mb-2 flex items-baseline justify-between gap-2 text-xs font-medium uppercase tracking-wide text-stone-500 dark:text-stone-400"
                            >
                                <span>Équipement</span>
                                <span
                                    v-if="fiche.charge"
                                    class="font-mono normal-case tracking-normal"
                                    :class="
                                        fiche.charge.surcharge
                                            ? 'text-amber-700 dark:text-amber-400'
                                            : ''
                                    "
                                >
                                    {{ fiche.charge.occupes }}/{{
                                        fiche.charge.max
                                    }}
                                    emplacements
                                </span>
                            </h4>
                            <ul
                                class="space-y-1 text-sm text-stone-700 dark:text-stone-300"
                            >
                                <li
                                    v-for="(objet, i) in fiche.inventaire"
                                    :key="i"
                                    class="flex justify-between gap-2 border-b border-stone-100 pb-1 dark:border-encre-700"
                                >
                                    <span>{{ objet.nom }}</span>
                                    <span
                                        class="font-mono text-xs text-stone-500 dark:text-stone-400"
                                    >
                                        <template v-if="objet.quantite"
                                            >×{{ objet.quantite }}</template
                                        >
                                        <template v-else-if="objet.degats">{{
                                            objet.degats
                                        }}</template>
                                        <template v-else-if="objet.protection"
                                            >−{{ objet.protection }}</template
                                        >
                                    </span>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- Corriger : on reparle au MJ, sur les mêmes dés. -->
                    <form
                        v-if="retouchesRestantes > 0"
                        class="rounded-lg border border-parchemin-200 bg-parchemin-50 p-5 dark:border-encre-700 dark:bg-encre-800"
                        @submit.prevent="demanderAutreVersion"
                    >
                        <h4
                            class="text-sm font-medium text-stone-800 dark:text-stone-200"
                        >
                            Quelque chose à corriger ?
                        </h4>
                        <p
                            class="mt-1 text-xs leading-relaxed text-stone-500 dark:text-stone-400"
                        >
                            Répondez au maître du jeu : il reprendra la fiche
                            sur les mêmes dés, qui ne changeront pas.
                            {{ retouchesRestantes }} échange(s) restant(s),
                            chacun coûte un appel.
                        </p>
                        <TextInput
                            v-model="retouche.precisions"
                            class="mt-2 block w-full"
                            placeholder="Plutôt un archer qu'un bretteur, et un nom sindarin."
                        />
                        <InputError
                            class="mt-2"
                            :message="retouche.errors.precisions"
                        />
                        <SecondaryButton
                            class="mt-3"
                            :disabled="
                                retouche.processing ||
                                retouche.precisions.trim() === ''
                            "
                            @click="demanderAutreVersion"
                        >
                            Envoyer au maître du jeu
                        </SecondaryButton>
                    </form>

                    <p
                        v-else
                        class="text-xs text-stone-500 dark:text-stone-400"
                    >
                        Vous avez utilisé tous vos échanges. L'hôte de la partie
                        peut encore corriger la fiche depuis l'administration.
                    </p>

                    <div class="flex justify-end">
                        <PrimaryButton @click="validerLaFiche">
                            Ce personnage me va, rejoindre la table
                        </PrimaryButton>
                    </div>
                </div>

                <!-- Qui manque encore à l'appel. -->
                <p
                    v-if="enAttente.length"
                    class="text-sm text-stone-500 dark:text-stone-400"
                >
                    En attente de fiche :
                    <span class="text-stone-700 dark:text-stone-300">{{
                        enAttente.join(', ')
                    }}</span>
                </p>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
