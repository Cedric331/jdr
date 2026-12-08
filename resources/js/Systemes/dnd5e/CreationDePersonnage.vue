<script setup>
/**
 * La création d'un personnage de D&D 5e.
 *
 * Race, classe, historique et alignement, puis les six jets de 4d6 dont on
 * retire le moindre. Les vingt-quatre dés sont montrés, écartés compris :
 * un « 14 » sorti de 4d6 ne se vérifie pas sans voir les quatre dés, et les
 * règles du projet imposent d'afficher le dé.
 *
 * Rien ici n'a de sens dans un autre jeu : c'est pour cela que cet écran
 * appartient au jeu et non à la page, qui n'en garde que le cadre.
 */
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import ChampDelegue from '@/Components/ChampDelegue.vue';
import ModaleDeConfirmation from '@/Components/ModaleDeConfirmation.vue';
import { useConfirmation } from '@/Composables/useConfirmation';
import IndicateurAttente from '@/Components/Jeu/IndicateurAttente.vue';
import MjAuTravail from './Creation/MjAuTravail.vue';
import RepartitionDesPoints from './Creation/RepartitionDesPoints.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

const props = defineProps({
    partie: Object,
    personnage: Object,
    retouchesRestantes: Number,
    choix: Object,
    enAttente: Array,
});

const etat = computed(() => props.personnage?.etat ?? null);
const fiche = computed(() => props.personnage?.fiche ?? null);
const echanges = computed(() => props.personnage?.echanges ?? []);
const tirage = computed(() => props.personnage?.tirage ?? null);

const reponses = props.personnage?.reponses ?? {};

const form = useForm({
    race: reponses.race ?? '',
    sous_race: reponses.sous_race ?? '',
    classe: reponses.classe ?? '',
    genre: reponses.genre ?? '',
    historique: reponses.historique ?? '',
    alignement: reponses.alignement ?? '',
    nom: reponses.nom ?? '',
    motivation: reponses.motivation ?? '',
    ambiance: reponses.ambiance ?? '',
    description: reponses.description ?? '',
    // Les choix que les règles donnent au JOUEUR (« Choisissez deux
    // compétences parmi… ») : ils partent avec le reste et s'imposent au MJ.
    competences: reponses.competences ?? [],
    ennemi_jure: reponses.ennemi_jure ?? '',
    terrain: reponses.terrain ?? '',
    style_de_combat: reponses.style_de_combat ?? '',
    ancetre_draconique: reponses.ancetre_draconique ?? '',
    langue_supplementaire: reponses.langue_supplementaire ?? '',
});

/** La clé serveur d'une classe : sans accents ni majuscules, « Rôdeur »
    devient « rodeur ». Le serveur fait pareil, les deux doivent coïncider. */
const cleDeClasse = (nom) =>
    nom.trim().toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');

/** Ce que la classe choisie fait choisir au joueur : ses compétences... */
const competencesAttendues = computed(
    () =>
        props.choix?.competences?.par_classe?.[cleDeClasse(form.classe)] ??
        null,
);

/** ...dans sa liste, ou parmi les dix-huit quand la classe dit « de votre
    choix » (le barde). Chaque option porte son effet, visible AVANT de
    cocher : une infobulle au survol n'existe pas au doigt. */
const competencesOffertes = computed(() => {
    if (!competencesAttendues.value) return [];

    const libelles = props.choix?.competences?.libelles ?? {};
    const aides = props.choix?.competences?.aides ?? {};
    const cles = competencesAttendues.value.parmi.length
        ? competencesAttendues.value.parmi
        : Object.keys(libelles);

    return cles.map((cle) => ({
        cle,
        libelle: libelles[cle] ?? cle,
        aide: aides[cle] ?? '',
    }));
});

/** Et ses choix d'aptitudes de niveau 1 : ennemi juré, terrain, style,
    ancêtre draconique. Vide pour les classes qui n'en ont pas. */
const choixDeClasse = computed(
    () => props.choix?.choix_par_classe?.[cleDeClasse(form.classe)] ?? [],
);

/** Une case de plus que le compte se refuse : le serveur dirait non, autant
    que la case le dise d'abord. */
const basculerCompetence = (cle) => {
    const i = form.competences.indexOf(cle);

    if (i >= 0) {
        form.competences.splice(i, 1);
    } else if (form.competences.length < competencesAttendues.value.nombre) {
        form.competences.push(cle);
    }
};

/** Changer de classe change les listes : les choix de l'ancienne classe
    n'ont plus de sens et partiraient se faire refuser. */
watch(
    () => form.classe,
    (neuve, ancienne) => {
        if (cleDeClasse(neuve ?? '') === cleDeClasse(ancienne ?? '')) return;

        form.competences = [];
        form.ennemi_jure = '';
        form.terrain = '';
        form.style_de_combat = '';
        form.ancetre_draconique = '';
    },
);

const raceChoisie = computed(() =>
    props.choix?.races?.find(
        (r) => r.nom.toLowerCase() === form.race.trim().toLowerCase(),
    ),
);

/** La langue supplémentaire que le peuple choisi accorde (« une langue de
    votre choix », humain, demi-elfe, haut-elfe). La sous-race l'emporte,
    comme côté serveur : c'est elle qui porte le trait chez le haut-elfe.
    Vide pour les peuples qui n'en donnent pas : le bloc n'apparaît pas. */
const languesOffertes = computed(() => {
    const l = props.choix?.langue_supplementaire;

    if (!l) return [];

    return (
        l.par_sous_race?.[cleDeClasse(form.sous_race)] ??
        l.par_race?.[cleDeClasse(form.race)] ??
        []
    );
});

/** Changer de peuple change la liste : une langue qui n'est plus offerte
    partirait se faire refuser. */
watch(languesOffertes, (offertes) => {
    if (
        form.langue_supplementaire &&
        !offertes.includes(form.langue_supplementaire)
    ) {
        form.langue_supplementaire = '';
    }
});

/** Les sous-races de la race choisie, et elles seules : un haut-elfe nain
    n'existe pas, et le proposer serait inviter à se faire refuser. */
const sousRaces = computed(() => raceChoisie.value?.sous_races ?? []);

const sousRaceChoisie = computed(() =>
    sousRaces.value.find(
        (s) => s.nom.toLowerCase() === form.sous_race.trim().toLowerCase(),
    ),
);

const classeChoisie = computed(() =>
    props.choix?.classes?.find(
        (c) => c.nom.toLowerCase() === form.classe.trim().toLowerCase(),
    ),
);

/**
 * Un repère visuel par classe, rien de plus : aucune image à télécharger,
 * la création doit s'ouvrir sans Internet côté navigateur, comme la salle.
 */
const ICONES = {
    barbare: '🪓',
    barde: '🎻',
    clerc: '✨',
    druide: '🌿',
    guerrier: '⚔️',
    moine: '👊',
    paladin: '🛡️',
    rodeur: '🏹',
    roublard: '🗡️',
    ensorceleur: '🔮',
    occultiste: '👁️',
    magicien: '📖',
};

const icone = (nom) => ICONES[nom.toLowerCase()] ?? '🎲';

const choisirClasse = (nom) => {
    form.classe = nom;
};

const precisions = ref('');

/**
 * Pendant la répartition, le joueur peut rouvrir ses réponses : les dés ne
 * bougent pas, mais la race ou la classe peuvent encore changer, et le
 * bonus affiché sur l'écran de placement suit.
 */
const modifierReponses = ref(false);

/**
 * Ce que le formulaire laisse au MJ si on l'envoie tel quel.
 *
 * Rien n'est obligatoire : le MJ sait tout trancher. Mais un champ oublié
 * n'est pas un champ délégué, et la différence mérite une question avant
 * l'envoi, pas une surprise à la lecture de la fiche.
 *
 * Trois choix n'y figurent plus : la RACE, la CLASSE et le GENRE sont
 * exigés du joueur depuis le 8 décembre 2026 (Cédric revient sur la
 * délégation totale du 6). Ils disent qui l'on incarne, et le serveur les
 * refuse vides : il n'y a donc rien à confirmer à leur sujet.
 */
const cePareilQueVide = (v) => !v || !String(v).trim();

/**
 * Les mêmes manques, mais par CLÉ de champ : la liste sert la phrase de
 * la modale, l'ensemble sert la marque posée sous chaque champ.
 */
const cles = computed(() => {
    const vus = new Set();

    if (competencesAttendues.value) {
        const restantes =
            competencesAttendues.value.nombre - form.competences.length;

        if (restantes > 0) vus.add('competences');
    }

    for (const choixClasse of choixDeClasse.value) {
        if (cePareilQueVide(form[choixClasse.cle])) vus.add(choixClasse.cle);
    }

    if (
        languesOffertes.value.length &&
        cePareilQueVide(form.langue_supplementaire)
    ) {
        vus.add('langue_supplementaire');
    }

    for (const cle of [
        'sous_race',
        'alignement',
        'historique',
        'nom',
        'motivation',
        'description',
        'ambiance',
    ]) {
        if (cePareilQueVide(form[cle])) vus.add(cle);
    }

    return vus;
});

/**
 * La marque ne paraît qu'APRÈS une tentative d'envoi : avant, tout est
 * vide par construction, et pointer vingt champs dès l'ouverture ferait
 * un formulaire en alerte permanente.
 */
const signale = ref(false);

const manques = computed(() => {
    const liste = [];

    if (competencesAttendues.value) {
        const restantes =
            competencesAttendues.value.nombre - form.competences.length;

        if (restantes > 0) {
            liste.push(
                restantes === competencesAttendues.value.nombre
                    ? 'vos compétences maîtrisées'
                    : `${restantes} compétence(s) restante(s)`,
            );
        }
    }

    for (const choixClasse of choixDeClasse.value) {
        if (cePareilQueVide(form[choixClasse.cle])) {
            liste.push(choixClasse.libelle.toLowerCase());
        }
    }

    if (
        languesOffertes.value.length &&
        cePareilQueVide(form.langue_supplementaire)
    ) {
        liste.push('la langue supplémentaire');
    }

    if (cePareilQueVide(form.alignement)) liste.push('l’alignement');
    if (cePareilQueVide(form.historique)) liste.push('le métier d’avant');
    if (cePareilQueVide(form.nom)) liste.push('le nom');
    if (cePareilQueVide(form.motivation)) liste.push('la motivation');
    if (cePareilQueVide(form.description)) liste.push('la description');

    return liste;
});

const confirmation = useConfirmation();

const envoyer = async () => {
    if (manques.value.length) {
        signale.value = true;

        const accorde = await confirmation.demander({
            titre: 'Votre héros n’est pas tout à fait complet',
            texte:
                'Si vous validez ainsi, le maître du jeu choisira pour vous : ' +
                manques.value.join(', ') +
                '.',
            detail: 'Vous pourrez encore lui répondre et faire retoucher la fiche.',
            action: 'Valider quand même',
        });

        if (!accorde) return;
    }

    form.post(route('parties.personnage.store', props.partie.slug), {
        preserveScroll: true,
        onSuccess: () => {
            modifierReponses.value = false;
        },
    });
};

const retoucher = () =>
    router.post(
        route('parties.personnage.retoucher', props.partie.slug),
        { precisions: precisions.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                precisions.value = '';
            },
        },
    );

const rejoindre = () => router.get(route('parties.show', props.partie.slug));
</script>

<template>
    <IndicateurAttente
        v-if="etat === 'echec' && personnage?.erreur"
        class="mx-auto w-full max-w-3xl 2xl:mx-0"
        titre="Création du personnage"
        :erreur="personnage.erreur"
    >
        <template #actions>
            <p class="text-xs text-rose-800 dark:text-rose-300">
                Vos dés sont conservés : renvoyer le formulaire rejoue
                l’interprétation sur les mêmes valeurs, il n’y a rien à retirer.
            </p>
        </template>
    </IndicateurAttente>

    <!-- Les dés sont tirés : le joueur place son capital de points, ou le
         délègue au MJ. Rien n'est encore parti, cet écran ne coûte rien. -->
    <RepartitionDesPoints
        v-else-if="etat === 'repartition' && !modifierReponses"
        class="mx-auto w-full max-w-3xl 2xl:mx-0"
        :partie="partie"
        :tirage="tirage"
        :reglage="choix.repartition"
        @modifier="modifierReponses = true"
    />

    <!-- L'écran d'attente : dès l'envoi, le formulaire a cédé la place.
         Il restait affiché sous un petit bloc d'attente, et le joueur ne
         savait plus ce qui comptait encore. Ici tout le dit : le MJ
         travaille, voilà vos dés, et de quoi relire en attendant. -->
    <MjAuTravail
        v-else-if="etat === 'en_attente'"
        class="mx-auto w-full max-w-3xl 2xl:mx-0"
        :reponses="personnage?.reponses ?? {}"
        :choix="choix"
    />

    <!-- La fiche rendue, et le dialogue avec le MJ. -->
    <div
        v-if="etat === 'prete' && fiche"
        class="mx-auto w-full max-w-3xl rounded-lg border border-parchemin-200 bg-parchemin-50 p-6 shadow-sm dark:border-encre-700 dark:bg-encre-900 2xl:mx-0"
    >
        <h3 class="titre-ouvrage text-xl">{{ personnage.nom }}</h3>
        <p class="mt-0.5 text-stone-500 dark:text-stone-400">
            {{ fiche.race
            }}<template v-if="fiche.sous_race">
                ({{ fiche.sous_race }})</template
            >
            · {{ fiche.classe }} niveau {{ fiche.niveau ?? 1 }}
            <span v-if="fiche.alignement"> · {{ fiche.alignement }}</span>
        </p>

        <div
            class="mt-4 grid gap-x-6 gap-y-1"
            style="grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr))"
        >
            <div
                v-for="(valeur, carac) in fiche.caracteristiques ?? {}"
                :key="carac"
                class="flex items-baseline justify-between gap-2"
            >
                <!-- Le nom accentué vient du serveur, qui le tient du
                     document : la page n'en garde pas de copie. -->
                <span class="text-stone-600 dark:text-stone-400">
                    {{ fiche.deduit?.libelles?.[carac] ?? carac }}
                </span>
                <span class="tabular-nums">
                    {{ valeur }}
                    <span
                        v-if="fiche.deduit?.modificateurs?.[carac] != null"
                        class="text-stone-500 dark:text-stone-400"
                    >
                        ({{ fiche.deduit.modificateurs[carac] >= 0 ? '+' : ''
                        }}{{ fiche.deduit.modificateurs[carac] }})
                    </span>
                </span>
            </div>
        </div>

        <div class="mt-4 flex flex-wrap gap-x-6 gap-y-1">
            <span>
                Points de vie
                <strong class="tabular-nums">
                    {{ fiche.pv?.actuels }} / {{ fiche.pv?.max }}
                </strong>
            </span>
            <span>
                Classe d’armure
                <strong class="tabular-nums">{{ fiche.ca }}</strong>
            </span>
            <span v-if="fiche.argent_po != null">
                Argent
                <strong class="tabular-nums">{{ fiche.argent_po }} po</strong>
            </span>
        </div>

        <p v-if="fiche.resume" class="mt-4 text-stone-700 dark:text-stone-300">
            {{ fiche.resume }}
        </p>
    </div>

    <!-- Le tirage, montré en entier : les règles imposent d'afficher le dé,
         et celui-ci décide de toute la campagne. -->
    <div
        v-if="tirage?.jets?.length"
        class="mx-auto w-full max-w-3xl rounded-lg border border-parchemin-200 bg-parchemin-50 p-6 shadow-sm dark:border-encre-700 dark:bg-encre-900 2xl:mx-0"
    >
        <h3 class="mention flex items-baseline justify-between gap-2">
            <span>Vos dés ({{ tirage.expression }})</span>
            <span
                v-if="tirage.bonusRace"
                class="text-stone-500 dark:text-stone-400"
            >
                bonus de race {{ tirage.bonusRace }}
            </span>
        </h3>
        <ul class="mt-2 space-y-1">
            <li
                v-for="(jet, i) in tirage.jets"
                :key="i"
                class="flex items-baseline gap-3 tabular-nums"
            >
                <span class="w-8 text-right font-semibold">{{
                    jet.total
                }}</span>
                <span class="text-stone-600 dark:text-stone-400">
                    {{ jet.gardes.join(' + ') }}
                </span>
                <span
                    v-if="jet.ecarte != null"
                    class="text-stone-400 line-through dark:text-stone-500"
                >
                    {{ jet.ecarte }}
                </span>
            </li>
        </ul>
        <p
            v-if="tirage.capital"
            class="mt-2 border-t border-parchemin-200 pt-2 text-sm dark:border-encre-700"
        >
            Capital :
            <strong class="tabular-nums">{{ tirage.capital }}</strong> points à
            répartir.
        </p>
        <p class="mt-2 text-xs text-stone-500 dark:text-stone-400">
            Lancés une seule fois par le serveur. Une retouche rejoue
            l’interprétation sur ces mêmes valeurs.
        </p>
    </div>

    <!-- Le va-et-vient avec le MJ. -->
    <div
        v-if="echanges.length"
        class="mx-auto w-full max-w-3xl rounded-lg border border-parchemin-200 bg-parchemin-50 p-6 shadow-sm dark:border-encre-700 dark:bg-encre-900 2xl:mx-0"
    >
        <h3 class="mention">Le maître du jeu</h3>
        <ul class="mt-2 space-y-3">
            <li v-for="(echange, i) in echanges" :key="i">
                <p class="text-xs uppercase tracking-wide text-stone-400">
                    {{ echange.de === 'mj' ? 'Maître du jeu' : 'Vous' }}
                </p>
                <p class="text-stone-700 dark:text-stone-300">
                    {{ echange.texte }}
                </p>
            </li>
        </ul>
    </div>

    <!-- Les questions, tant que rien n'est lancé : dès la soumission, le
         formulaire cède la place à l'écran d'attente, comme en Terre du
         Milieu.

         Deux colonnes : à gauche qui l'on incarne, à droite la classe. La
         classe est le choix qui pèse le plus lourd et le moins connu des
         nouveaux joueurs : un menu déroulant la cachait, la galerie invite
         à lire les douze avant de s'engager. -->
    <form
        v-if="
            etat === null ||
            etat === 'echec' ||
            (etat === 'repartition' && modifierReponses)
        "
        class="grid items-start gap-6 2xl:grid-cols-[minmax(0,48rem)_minmax(0,1fr)]"
        @submit.prevent="envoyer"
    >
        <div
            class="space-y-5 rounded-lg border border-parchemin-200 bg-parchemin-50 p-6 shadow-sm dark:border-encre-700 dark:bg-encre-900"
        >
            <div>
                <h3 class="titre-ouvrage text-lg">
                    Qui voulez-vous incarner ?
                </h3>
                <p class="mt-1 text-stone-600 dark:text-stone-400">
                    La race et la classe sont les seules réponses à effet
                    chiffré : elles décident de vos bonus, de votre dé de vie et
                    de vos sauvegardes. Mais tout peut rester vide, elles
                    comprises : ce que vous ne choisissez pas, le maître du jeu
                    le choisira, jusqu'au personnage entier s'il le faut.
                </p>
            </div>

            <div
                class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-2"
            >
                <div>
                    <InputLabel for="race" value="Race" />
                    <select
                        id="race"
                        v-model="form.race"
                        class="mt-1 block w-full rounded-md border-parchemin-200 shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                    >
                        <option value="" disabled>Choisissez une race</option>
                        <option
                            v-for="r in choix.races"
                            :key="r.nom"
                            :value="r.nom"
                        >
                            {{ r.nom
                            }}<template v-if="r.bonus">
                                — {{ r.bonus }}</template
                            >
                        </option>
                    </select>
                    <p
                        v-if="raceChoisie"
                        class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                    >
                        <template v-if="raceChoisie.description">
                            {{ raceChoisie.description }}
                        </template>
                        Ajouté par le serveur à vos valeurs tirées :
                        {{ raceChoisie.bonus }}.
                    </p>
                    <InputError class="mt-2" :message="form.errors.race" />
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

                <div v-if="sousRaces.length">
                    <InputLabel for="sous_race" value="Sous-race" />
                    <select
                        id="sous_race"
                        v-model="form.sous_race"
                        class="mt-1 block w-full rounded-md border-parchemin-200 shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                    >
                        <option value="">Aucune</option>
                        <option
                            v-for="s in sousRaces"
                            :key="s.nom"
                            :value="s.nom"
                        >
                            {{ s.nom
                            }}<template v-if="s.bonus">
                                — {{ s.bonus }}</template
                            >
                        </option>
                    </select>
                    <p
                        v-if="sousRaceChoisie?.bonus"
                        class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                    >
                        S'ajoute au bonus de la race :
                        {{ sousRaceChoisie.bonus }}.
                    </p>
                    <InputError class="mt-2" :message="form.errors.sous_race" />
                    <ChampDelegue
                        v-if="signale && cles.has('sous_race')"
                        accord="La sous-race"
                    />
                </div>

                <!-- La langue supplémentaire est un choix du JOUEUR (« une
                     langue de votre choix », humain, demi-elfe, haut-elfe) :
                     le MJ la posait sans demander. Le bloc n'existe que si
                     le peuple choisi l'accorde. -->
                <div v-if="languesOffertes.length">
                    <InputLabel
                        for="langue_supplementaire"
                        :value="choix.langue_supplementaire.libelle"
                    />
                    <select
                        id="langue_supplementaire"
                        v-model="form.langue_supplementaire"
                        class="mt-1 block w-full rounded-md border-parchemin-200 shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                    >
                        <option value="">Au choix du maître du jeu</option>
                        <option
                            v-for="langue in languesOffertes"
                            :key="langue"
                            :value="langue"
                        >
                            {{ langue }}
                        </option>
                    </select>
                    <p class="mt-1 text-xs text-stone-500 dark:text-stone-400">
                        {{ choix.langue_supplementaire.aide }}
                    </p>
                    <InputError
                        class="mt-2"
                        :message="form.errors.langue_supplementaire"
                    />
                    <ChampDelegue
                        v-if="signale && cles.has('langue_supplementaire')"
                        accord="La langue supplémentaire"
                    />
                </div>

                <!-- L'alignement en cartes, hors du menu déroulant : ses
                     neuf conduites se COMPARENT, et un menu ne montrait la
                     phrase qu'après avoir choisi. Sur toute la largeur de
                     la grille, il en vaut la place. -->
                <fieldset class="sm:col-span-2 lg:col-span-3 2xl:col-span-2">
                    <legend
                        class="text-sm font-medium text-stone-700 dark:text-stone-300"
                    >
                        Alignement
                    </legend>
                    <p class="mt-1 text-xs text-stone-500 dark:text-stone-400">
                        Ni bonus ni malus : la ligne de conduite du personnage,
                        et la façon dont le monde lui répond.
                    </p>
                    <div
                        class="mt-2 grid gap-1.5 sm:grid-cols-2 lg:grid-cols-3"
                    >
                        <label
                            class="flex cursor-pointer items-start gap-2 rounded-md border border-parchemin-200 px-2.5 py-1.5 transition has-[:checked]:border-laiton-500 has-[:checked]:bg-parchemin-50 dark:border-encre-700 dark:has-[:checked]:border-laiton-400 dark:has-[:checked]:bg-encre-800"
                        >
                            <input
                                v-model="form.alignement"
                                type="radio"
                                value=""
                                name="alignement"
                                class="dark:border-encre-600 mt-0.5 border-parchemin-300 text-amber-600 focus:ring-amber-500 dark:bg-encre-900"
                            />
                            <span
                                class="text-sm text-stone-500 dark:text-stone-400"
                            >
                                Au hasard
                            </span>
                        </label>
                        <label
                            v-for="a in choix.alignements"
                            :key="a.nom"
                            class="flex cursor-pointer items-start gap-2 rounded-md border border-parchemin-200 px-2.5 py-1.5 transition has-[:checked]:border-laiton-500 has-[:checked]:bg-parchemin-50 dark:border-encre-700 dark:has-[:checked]:border-laiton-400 dark:has-[:checked]:bg-encre-800"
                        >
                            <input
                                v-model="form.alignement"
                                type="radio"
                                :value="a.nom"
                                name="alignement"
                                class="dark:border-encre-600 mt-0.5 border-parchemin-300 text-amber-600 focus:ring-amber-500 dark:bg-encre-900"
                            />
                            <span class="min-w-0">
                                <span
                                    class="block text-sm font-medium text-stone-800 dark:text-stone-200"
                                >
                                    {{ a.nom }}
                                </span>
                                <span
                                    class="block text-xs leading-snug text-stone-500 dark:text-stone-400"
                                >
                                    {{ a.description }}
                                </span>
                            </span>
                        </label>
                    </div>
                </fieldset>

                <!-- « Historique » est le mot du jeu, pas celui du joueur :
                     un métier d'avant, lui, se comprend sans manuel. Des
                     suggestions au clic, et le champ reste libre : c'est de
                     la matière pour le passé que le MJ écrira. -->
                <div>
                    <InputLabel for="historique" value="Métier" />
                    <TextInput
                        id="historique"
                        v-model="form.historique"
                        type="text"
                        class="mt-1 block w-full"
                        list="metiers-suggeres"
                        placeholder="choisissez, ou inventez le vôtre"
                    />
                    <ChampDelegue
                        v-if="signale && cles.has('historique')"
                        accord="Le métier d'avant"
                    />
                    <datalist id="metiers-suggeres">
                        <option
                            v-for="metier in choix.metiers_suggeres ?? []"
                            :key="metier"
                            :value="metier"
                        ></option>
                    </datalist>
                    <p class="mt-1 text-xs text-stone-500 dark:text-stone-400">
                        Ce qu'il faisait avant : le maître du jeu en tire ses
                        compétences d'appoint, son équipement de départ et son
                        passé.
                    </p>
                </div>

                <div>
                    <InputLabel for="nom" value="Nom (facultatif)" />
                    <TextInput
                        id="nom"
                        v-model="form.nom"
                        type="text"
                        class="mt-1 block w-full"
                        placeholder="le MJ en trouvera un"
                    />
                    <ChampDelegue
                        v-if="signale && cles.has('nom')"
                        accord="Le nom"
                    />
                </div>

                <div>
                    <InputLabel
                        for="motivation"
                        value="Ce qui le pousse (facultatif)"
                    />
                    <TextInput
                        id="motivation"
                        v-model="form.motivation"
                        type="text"
                        class="mt-1 block w-full"
                        list="motivations-suggerees"
                        placeholder="choisissez, ou écrivez la vôtre"
                    />
                    <ChampDelegue
                        v-if="signale && cles.has('motivation')"
                        accord="La motivation"
                    />
                    <!-- C'est la motivation qui noue le groupe à
                         l'ouverture : des suggestions aident celui qui
                         sèche, le champ reste libre pour celui qui sait. -->
                    <datalist id="motivations-suggerees">
                        <option
                            v-for="motivation in choix.motivations_suggerees ??
                            []"
                            :key="motivation"
                            :value="motivation"
                        ></option>
                    </datalist>
                </div>

                <div>
                    <InputLabel for="ambiance" value="Ambiance souhaitée" />
                    <!-- En choix fermés : la réponse part au MJ et teinte la
                         campagne, une liste dit ce que le jeu sait honorer. -->
                    <select
                        id="ambiance"
                        v-model="form.ambiance"
                        class="mt-1 block w-full rounded-md border-parchemin-200 shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                    >
                        <option value="">Au hasard</option>
                        <option
                            v-for="ambiance in choix.ambiances"
                            :key="ambiance"
                            :value="ambiance"
                        >
                            {{ ambiance }}
                        </option>
                    </select>
                    <ChampDelegue
                        v-if="signale && cles.has('ambiance')"
                        accord="L'ambiance"
                    />
                </div>
            </div>

            <div>
                <InputLabel
                    for="description"
                    value="En quelques lignes (facultatif)"
                />
                <textarea
                    id="description"
                    v-model="form.description"
                    rows="4"
                    class="mt-1 block w-full rounded-md border-parchemin-200 shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                    placeholder="Ce que vous voyez de lui : son allure, son passé, sa manière."
                ></textarea>
                <p class="mt-1 text-xs text-stone-500 dark:text-stone-400">
                    C'est la matière dont le MJ fait votre fiche : plus vous en
                    dites, plus le personnage vous ressemblera.
                </p>
                <InputError class="mt-2" :message="form.errors.description" />
                <ChampDelegue
                    v-if="signale && cles.has('description')"
                    accord="La description"
                />
            </div>

            <!-- Les choix que les règles donnent au JOUEUR : « Choisissez
                 deux compétences parmi… », le type d'ennemi juré, le terrain,
                 le style de combat. Le MJ ne tranche pas à sa place. -->
            <div
                v-if="competencesAttendues"
                class="space-y-4 border-t border-parchemin-200 pt-4 dark:border-encre-700"
            >
                <div>
                    <InputLabel
                        :value="`Compétences maîtrisées (choisissez-en ${competencesAttendues.nombre})`"
                    />
                    <!-- La reponse a « qu'est-ce que ca change ? » : le
                         chiffre, et qui l'applique. Sans elle, la maitrise
                         passe pour decorative. -->
                    <p class="mt-1 text-xs text-stone-500 dark:text-stone-400">
                        <template v-if="!competencesAttendues.parmi.length">
                            Le barde choisit librement, parmi les dix-huit.
                        </template>
                        Une compétence maîtrisée ajoute
                        <b class="text-stone-700 dark:text-stone-300"
                            >+{{ choix.competences?.bonus_maitrise ?? 2 }}</b
                        >
                        à tous vos jets correspondants, en plus de votre
                        caractéristique : le serveur l'applique lui-même, à
                        chaque dé. Laissez vide ce que vous voulez confier au
                        maître du jeu.
                    </p>
                    <!-- L'effet sous chaque nom, visible AVANT de cocher :
                         une infobulle au survol n'existe pas au doigt, et
                         on ne choisit pas ce qu'on ne comprend pas. -->
                    <div class="mt-2 grid gap-1.5 sm:grid-cols-2">
                        <label
                            v-for="c in competencesOffertes"
                            :key="c.cle"
                            class="flex cursor-pointer items-start gap-2 rounded-md border border-parchemin-200 px-2.5 py-1.5 transition has-[:checked]:border-laiton-500 has-[:checked]:bg-parchemin-50 dark:border-encre-700 dark:has-[:checked]:border-laiton-400 dark:has-[:checked]:bg-encre-800"
                        >
                            <input
                                type="checkbox"
                                :checked="form.competences.includes(c.cle)"
                                :disabled="
                                    !form.competences.includes(c.cle) &&
                                    form.competences.length >=
                                        competencesAttendues.nombre
                                "
                                class="dark:border-encre-600 mt-0.5 rounded border-parchemin-300 text-amber-600 focus:ring-amber-500 disabled:opacity-40 dark:bg-encre-900"
                                @change="basculerCompetence(c.cle)"
                            />
                            <span class="min-w-0 flex-1">
                                <span
                                    class="flex items-baseline justify-between gap-2"
                                >
                                    <span
                                        class="text-sm font-medium text-stone-800 dark:text-stone-200"
                                    >
                                        {{ c.libelle }}
                                    </span>
                                    <span
                                        class="shrink-0 text-xs font-semibold tabular-nums text-laiton-600 dark:text-laiton-400"
                                        title="Bonus de maîtrise au niveau 1"
                                    >
                                        +{{
                                            choix.competences?.bonus_maitrise ??
                                            2
                                        }}
                                    </span>
                                </span>
                                <span
                                    v-if="c.aide"
                                    class="block text-xs leading-snug text-stone-500 dark:text-stone-400"
                                >
                                    {{ c.aide }}
                                </span>
                            </span>
                        </label>
                    </div>
                    <p
                        class="mt-1 text-xs tabular-nums text-stone-500 dark:text-stone-400"
                    >
                        {{ form.competences.length }} /
                        {{ competencesAttendues.nombre }}
                    </p>
                    <InputError
                        class="mt-2"
                        :message="form.errors.competences"
                    />
                    <ChampDelegue
                        v-if="signale && cles.has('competences')"
                        accord="Les compétences restantes"
                    />
                </div>

                <!-- Les choix de classe, en cartes et non en menu : l'effet
                     de chaque option se lit avant de choisir, et le choix
                     se compare d'un regard. -->
                <fieldset
                    v-for="choixClasse in choixDeClasse"
                    :key="choixClasse.cle"
                >
                    <legend
                        class="text-sm font-medium text-stone-700 dark:text-stone-300"
                    >
                        {{ choixClasse.libelle }}
                    </legend>
                    <p
                        v-if="choixClasse.aide"
                        class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                    >
                        {{ choixClasse.aide }}
                    </p>
                    <div class="mt-2 grid gap-1.5 sm:grid-cols-2">
                        <label
                            class="flex cursor-pointer items-start gap-2 rounded-md border border-parchemin-200 px-2.5 py-1.5 transition has-[:checked]:border-laiton-500 has-[:checked]:bg-parchemin-50 dark:border-encre-700 dark:has-[:checked]:border-laiton-400 dark:has-[:checked]:bg-encre-800"
                        >
                            <input
                                v-model="form[choixClasse.cle]"
                                type="radio"
                                value=""
                                :name="choixClasse.cle"
                                class="dark:border-encre-600 mt-0.5 border-parchemin-300 text-amber-600 focus:ring-amber-500 dark:bg-encre-900"
                            />
                            <span
                                class="text-sm text-stone-500 dark:text-stone-400"
                            >
                                Au hasard
                            </span>
                        </label>
                        <label
                            v-for="option in choixClasse.options"
                            :key="option"
                            class="flex cursor-pointer items-start gap-2 rounded-md border border-parchemin-200 px-2.5 py-1.5 transition has-[:checked]:border-laiton-500 has-[:checked]:bg-parchemin-50 dark:border-encre-700 dark:has-[:checked]:border-laiton-400 dark:has-[:checked]:bg-encre-800"
                        >
                            <input
                                v-model="form[choixClasse.cle]"
                                type="radio"
                                :value="option"
                                :name="choixClasse.cle"
                                class="dark:border-encre-600 mt-0.5 border-parchemin-300 text-amber-600 focus:ring-amber-500 dark:bg-encre-900"
                            />
                            <span class="min-w-0">
                                <span
                                    class="block text-sm font-medium text-stone-800 dark:text-stone-200"
                                >
                                    {{ option }}
                                </span>
                                <span
                                    v-if="choixClasse.descriptions?.[option]"
                                    class="block text-xs leading-snug text-stone-500 dark:text-stone-400"
                                >
                                    {{ choixClasse.descriptions[option] }}
                                </span>
                            </span>
                        </label>
                    </div>
                    <InputError
                        class="mt-2"
                        :message="form.errors[choixClasse.cle]"
                    />
                    <ChampDelegue
                        v-if="signale && cles.has(choixClasse.cle)"
                        :accord="choixClasse.libelle"
                    />
                </fieldset>
            </div>
        </div>

        <!-- La galerie des classes : toutes visibles, toutes comparables.

             Le volet a été collant le temps d'un essai : il suivait le
             défilement et donnait l'impression d'un panneau détraqué. Il
             défile désormais avec la page, comme le reste, et un test
             d'interface interdit le retour de la classe utilitaire. -->
        <section
            class="rounded-lg border border-parchemin-200 bg-parchemin-50 p-6 shadow-sm dark:border-encre-700 dark:bg-encre-900"
        >
            <h3 class="titre-ouvrage text-lg">Choisissez votre classe</h3>
            <p class="mt-1 text-stone-600 dark:text-stone-400">
                Le choix qui pèse le plus : il décide de votre dé de vie, de vos
                sauvegardes et de votre place dans le groupe.
            </p>
            <InputError class="mt-2" :message="form.errors.classe" />

            <!-- Deux colonnes sur grand écran : six rangées plutôt que
                 douze, et la liste défile avec la page, sans ascenseur
                 interne. -->
            <div
                class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-2"
            >
                <button
                    v-for="c in choix.classes"
                    :key="c.nom"
                    type="button"
                    :aria-pressed="form.classe === c.nom"
                    class="flex items-start gap-3 rounded-lg border p-3 text-left transition"
                    :class="
                        form.classe === c.nom
                            ? 'border-amber-500 bg-parchemin-50 shadow-sm dark:border-amber-500 dark:bg-encre-800'
                            : 'border-parchemin-200 hover:border-amber-300 hover:bg-parchemin-50/60 dark:border-encre-700 dark:hover:border-amber-700 dark:hover:bg-encre-800/60'
                    "
                    @click="choisirClasse(c.nom)"
                >
                    <span
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-parchemin-100 text-lg dark:bg-encre-800"
                        aria-hidden="true"
                    >
                        {{ icone(c.nom) }}
                    </span>
                    <!-- Empilé, et non en vis-à-vis : sur une carte deux
                         fois moins large, un nom et ses chiffres sur la
                         même ligne se chevauchent dès « Ensorceleur ». -->
                    <span class="min-w-0 flex-1">
                        <span
                            class="block font-semibold text-stone-800 dark:text-stone-200"
                        >
                            {{ c.nom }}
                        </span>
                        <span
                            class="block text-xs tabular-nums text-stone-500 dark:text-stone-400"
                        >
                            {{ c.de_de_vie }} · {{ c.sauvegardes.join(' ') }}
                        </span>
                        <span
                            class="mt-1 block text-xs leading-snug text-stone-600 dark:text-stone-400"
                        >
                            {{ c.description }}
                        </span>
                    </span>
                </button>
            </div>
        </section>

        <!-- Le pied commun aux deux colonnes : l'engagement, annoncé avant. -->
        <div class="space-y-3 2xl:col-span-2">
            <p
                class="rounded border border-parchemin-200 bg-parchemin-50 px-3 py-2 text-stone-600 dark:border-encre-700 dark:bg-encre-950 dark:text-stone-400"
            >
                {{ choix.tirage?.explication }}
            </p>

            <div class="flex justify-end">
                <!-- Pendant la répartition, renvoyer le formulaire ne paie
                     rien : les dés sont gardés, on revient placer. -->
                <PrimaryButton
                    :disabled="form.processing || etat === 'en_attente'"
                >
                    {{
                        etat === 'repartition'
                            ? 'Mettre à jour et replacer mes points'
                            : tirage?.jets?.length
                              ? 'Relancer la fiche'
                              : 'Lancer les dés'
                    }}
                </PrimaryButton>
            </div>
        </div>
    </form>

    <!-- La retouche : mêmes dés, autre interprétation. -->
    <div
        v-if="etat === 'prete' && retouchesRestantes > 0"
        class="mx-auto w-full max-w-3xl rounded-lg border border-parchemin-200 bg-parchemin-50 p-6 shadow-sm dark:border-encre-700 dark:bg-encre-900 2xl:mx-0"
    >
        <h3 class="mention">Quelque chose à corriger ?</h3>
        <p class="mt-1 text-stone-600 dark:text-stone-400">
            Répondez au maître du jeu : il reprendra la fiche sur les mêmes dés,
            qui ne changeront pas. {{ retouchesRestantes }} échange(s)
            restant(s), chacun coûte un appel.
        </p>
        <TextInput
            v-model="precisions"
            type="text"
            class="mt-3 block w-full"
            placeholder="Plutôt un archer qu'un bretteur, et un nom nain."
        />
        <div class="mt-3">
            <SecondaryButton :disabled="!precisions.trim()" @click="retoucher">
                Envoyer au maître du jeu
            </SecondaryButton>
        </div>
    </div>

    <div
        v-if="etat === 'prete'"
        class="mx-auto flex w-full max-w-3xl justify-end 2xl:mx-0"
    >
        <PrimaryButton @click="rejoindre">
            Ce personnage me va, rejoindre la table
        </PrimaryButton>
    </div>

    <p
        v-if="enAttente?.length"
        class="mx-auto w-full max-w-3xl text-sm text-stone-500 dark:text-stone-400 2xl:mx-0"
    >
        En attente de fiche :
        <span class="text-stone-700 dark:text-stone-300">{{
            enAttente.join(', ')
        }}</span>
    </p>

    <!-- La question avant l'envoi d'un formulaire incomplet : un champ
         oublié n'est pas un champ délégué, et la différence mérite d'être
         posée avant, pas découverte à la lecture de la fiche. -->
    <ModaleDeConfirmation
        :ouverte="confirmation.ouverte.value"
        v-bind="confirmation.options.value"
        @repondre="confirmation.repondre"
    />
</template>
