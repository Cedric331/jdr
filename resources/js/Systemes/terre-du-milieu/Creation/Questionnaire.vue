<script setup>
/**
 * Les sept questions de création des règles (section 2.1), et les deux
 * talents.
 *
 * Elles proposent des choix sans jamais les imposer : les règles disent
 * « choix proposés, réponse libre possible ». D'où des champs avec
 * suggestions plutôt que des listes fermées.
 */
import IndicateurAttente from '@/Components/Jeu/IndicateurAttente.vue';
import ModaleDeConfirmation from '@/Components/ModaleDeConfirmation.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useConfirmation } from '@/Composables/useConfirmation';
import { useDictee } from '@/Composables/useDictee';
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    partie: Object,
    personnage: Object,
    choix: Object,
    etat: String,
});

const reponses = props.personnage?.reponses ?? {};

const form = useForm({
    peuple: reponses.peuple ?? '',
    role: reponses.role ?? '',
    genre: reponses.genre ?? '',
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

/**
 * Ce que le formulaire laisse au MJ si on l'envoie tel quel.
 *
 * Rien n'est obligatoire : le MJ sait tout trancher, peuple et rôle
 * compris. Mais un champ oublié n'est pas un champ délégué, et la
 * différence mérite une question avant l'envoi.
 */
const vide = (v) => !v || !String(v).trim();

const manques = computed(() => {
    const liste = [];

    if (vide(form.peuple)) liste.push('le peuple');
    if (vide(form.role)) liste.push('le rôle');
    if (vide(form.genre)) liste.push('le genre');
    if (vide(form.age)) liste.push('l’âge');

    const talentsVides = form.talents.filter((t) => vide(t)).length;

    if (talentsVides === 2) liste.push('vos deux talents');
    else if (talentsVides === 1) liste.push('un talent');

    if (vide(form.origine)) liste.push('l’origine');
    if (vide(form.epoque)) liste.push('l’époque');
    if (vide(form.lieu_depart)) liste.push('le lieu de départ');
    if (vide(form.motivation)) liste.push('la motivation');
    if (vide(form.ambiance)) liste.push('l’ambiance');
    if (vide(form.nom)) liste.push('le nom');
    if (vide(form.description)) liste.push('la description');

    return liste;
});

const confirmation = useConfirmation();

const soumettre = async () => {
    if (manques.value.length) {
        // Sans peuple ni rôle ni âge, les trois choix à effet chiffré,
        // ce n'est plus un trou à combler : c'est un mandat entier.
        const mandatEntier =
            vide(form.peuple) && vide(form.role) && vide(form.age);

        const accorde = await confirmation.demander(
            mandatEntier
                ? {
                      titre: 'Confier le personnage entier au maître du jeu ?',
                      texte:
                          'Vous n’avez rien choisi d’essentiel : le MJ créera ' +
                          'votre personnage en entier, peuple, rôle, âge et ' +
                          'talents compris, et vous le présentera.',
                      detail: 'Vous pourrez lui répondre et faire retoucher la fiche.',
                      action: 'Confier au MJ',
                  }
                : {
                      titre: 'Votre personnage n’est pas tout à fait complet',
                      texte:
                          'Si vous validez ainsi, le maître du jeu choisira pour vous : ' +
                          manques.value.join(', ') +
                          '.',
                      detail: 'Vous pourrez encore lui répondre et faire retoucher la fiche.',
                      action: 'Valider quand même',
                  },
        );

        if (!accorde) return;
    }

    form.post(route('parties.personnage.store', props.partie.slug), {
        preserveScroll: true,
    });
};
</script>

<template>
    <!-- L'echec d'abord. Au pied du formulaire, il passait
         inapercu derriere sept champs a relire. -->
    <IndicateurAttente
        v-if="etat === 'echec' && personnage?.erreur"
        titre="Création du personnage"
        :erreur="personnage.erreur"
    >
        <template #actions>
            <p class="text-xs text-rose-800 dark:text-rose-300">
                Vos dés sont conservés : renvoyer le formulaire rejoue
                l'interprétation sur les mêmes valeurs, il n'y a rien à retirer.
            </p>
        </template>
    </IndicateurAttente>

    <form
        @submit.prevent="soumettre"
        class="feuille grain-papier space-y-6 p-6 sm:p-8"
    >
        <div>
            <h3 class="titre-ouvrage text-lg">Qui voulez-vous incarner ?</h3>
            <p
                class="mt-1 text-sm leading-relaxed text-stone-600 dark:text-stone-400"
            >
                Ce sont les questions que pose le maître du jeu avant toute
                partie. Le peuple, le rôle et l'âge décident de vos bonus et de
                votre fortune, mais tout peut rester vide, eux compris : ce que
                vous ne choisissez pas, le MJ le choisira, jusqu'au personnage
                entier s'il le faut.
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
                    class="mt-1 text-xs text-lierre-600 dark:text-lierre-400"
                >
                    {{ bonusDuPeuple }}
                </p>
                <p
                    v-else
                    class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                >
                    Un peuple hors de la liste : le MJ fixera ses bonus avant le
                    tirage.
                </p>
                <InputError class="mt-1" :message="form.errors.peuple" />
            </div>

            <div>
                <InputLabel for="role" value="Rôle ou métier" />
                <TextInput
                    id="role"
                    v-model="form.role"
                    list="liste-roles"
                    class="mt-1 block w-full"
                    :disabled="etat === 'en_attente'"
                    placeholder="pisteur, marchand, capitaine…"
                />
                <datalist id="liste-roles">
                    <template v-for="(roles, mult) in choix.roles" :key="mult">
                        <option v-for="r in roles" :key="r" :value="r" />
                    </template>
                </datalist>
                <p
                    v-if="multiplicateurDuRole"
                    class="mt-1 text-xs text-lierre-600 dark:text-lierre-400"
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
                <InputError class="mt-1" :message="form.errors.role" />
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
                    :disabled="etat === 'en_attente'"
                    placeholder="en années"
                />
                <p
                    v-if="bornesDAge"
                    class="mt-1 text-xs text-lierre-600 dark:text-lierre-400"
                >
                    {{ bornesDAge }}
                </p>
                <p
                    v-else
                    class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                >
                    Chaque peuple a sa majorité et sa durée de vie. Indiquez
                    d'abord le peuple.
                </p>
                <InputError class="mt-1" :message="form.errors.age" />
            </div>

            <!-- Homme ou femme, et « Au hasard » par défaut : aucun des
                     deux n'est précoché, le MJ tranche si on ne dit rien.
                     Pas d'effet chiffré : il guide le nom, la description
                     et le récit. -->
            <div>
                <InputLabel value="Genre" />
                <div
                    class="mt-1 inline-flex overflow-hidden rounded-md border border-parchemin-200 dark:border-encre-700"
                    role="radiogroup"
                    aria-label="Genre du personnage"
                >
                    <button
                        v-for="g in [
                            { valeur: '', libelle: 'Au hasard' },
                            { valeur: 'femme', libelle: 'Femme' },
                            { valeur: 'homme', libelle: 'Homme' },
                        ]"
                        :key="g.valeur"
                        type="button"
                        role="radio"
                        :aria-checked="form.genre === g.valeur"
                        class="px-3.5 py-2 text-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-amber-500"
                        :class="
                            form.genre === g.valeur
                                ? 'bg-laiton-500 font-medium text-parchemin-50 dark:bg-laiton-400 dark:text-encre-950'
                                : 'bg-parchemin-50 text-stone-600 hover:bg-parchemin-100 dark:bg-encre-900 dark:text-stone-400 dark:hover:bg-encre-800'
                        "
                        @click="form.genre = g.valeur"
                    >
                        {{ g.libelle }}
                    </button>
                </div>
                <InputError class="mt-2" :message="form.errors.genre" />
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
                Chacun donne +3 aux jets où il s'applique. Ils doivent être
                cohérents avec votre peuple, votre origine et votre rôle : le MJ
                peut refuser un talent qui ne l'est pas. Un talent de combat ne
                concerne qu'un type d'arme.
            </p>

            <div class="mt-2 grid gap-3 sm:grid-cols-2">
                <div>
                    <TextInput
                        id="talent-1"
                        v-model="form.talents[0]"
                        list="liste-talents"
                        class="block w-full"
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
                        :disabled="etat === 'en_attente'"
                        placeholder="Second talent"
                        aria-label="Second talent"
                    />
                </div>
            </div>

            <datalist id="liste-talents">
                <option v-for="t in tousLesTalents" :key="t" :value="t" />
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
            <dl class="mt-3 grid gap-x-6 gap-y-2 sm:grid-cols-2 lg:grid-cols-3">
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
                            {{ t }}{{ i < exemples.length - 1 ? ',' : '' }}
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
                <InputLabel for="lieu_depart" value="Lieu de départ" />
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
                <option v-for="l in choix.lieux" :key="l" :value="l" />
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
                    <option v-for="e in choix.epoques" :key="e" :value="e" />
                </datalist>
            </div>

            <div>
                <InputLabel for="ambiance" value="Ambiance souhaitée" />
                <TextInput
                    id="ambiance"
                    v-model="form.ambiance"
                    list="liste-ambiances"
                    class="mt-1 block w-full"
                    :disabled="etat === 'en_attente'"
                    placeholder="Sombre, aventureuse…"
                />
                <datalist id="liste-ambiances">
                    <option v-for="a in choix.ambiances" :key="a" :value="a" />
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
            <p class="mt-1 text-xs text-stone-500 dark:text-stone-400">
                Le MJ choisira un nom adapté à votre peuple et à sa langue,
                sindarin, rohirrique, khuzdul.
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
                Je vous écoute. Prenez le temps de réfléchir, le micro reste
                ouvert.
            </p>
            <InputError class="mt-2" :message="form.errors.description" />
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

    <ModaleDeConfirmation
        :ouverte="confirmation.ouverte.value"
        v-bind="confirmation.options.value"
        @repondre="confirmation.repondre"
    />
</template>
