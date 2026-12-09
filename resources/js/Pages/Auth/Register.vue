<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import Checkbox from '@/Components/Checkbox.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SceauDeCire from '@/Components/SceauDeCire.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * La même feuille sert les deux entrées.
 *
 * Sur invitation : le jeton arrive en prop, l'email est scellé, et le
 * bandeau nomme la partie et celui qui invite. Publique : pas de jeton,
 * la route ouverte reçoit le formulaire, et c'est l'interrupteur
 * d'administration qui décide si elle existe.
 */
const props = defineProps({
    token: String,
    email: String,
    partie: Object,
    parrain: String,
});

const estInvite = computed(() => Boolean(props.token));

const form = useForm({
    name: '',
    email: props.email ?? '',
    password: '',
    password_confirmation: '',
    cgu: false,
    age_minimum: false,
});

const submit = () => {
    const destination = estInvite.value
        ? route('inscription.store', props.token)
        : route('inscription.ouverte.store');

    form.post(destination, {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Créer mon compte" />

        <h1 class="titre-ouvrage text-xl">Prendre place à la table</h1>
        <p class="mt-1 text-sm text-stone-500 dark:text-stone-400">
            <template v-if="estInvite">
                On vous attend : il ne manque qu'un compte.
            </template>
            <template v-else>
                Un compte, puis une partie : créez la vôtre, ou attendez qu'une
                table vous ouvre sa porte.
            </template>
        </p>

        <!-- L'invitation est une pièce scellée, pas un avertissement : le
             dé de laiton, et le nom de qui invite. -->
        <div
            v-if="estInvite"
            class="mt-5 flex items-center gap-4 rounded-md border border-laiton-400/50 bg-parchemin-100/70 p-4 dark:border-laiton-600/50 dark:bg-encre-900/60"
        >
            <SceauDeCire neutre class="shrink-0" />
            <p class="text-sm text-stone-700 dark:text-stone-300">
                <template v-if="partie">
                    Vous êtes invité à rejoindre la partie
                    <strong class="font-serif">{{ partie.title }}</strong>
                </template>
                <template v-else>
                    Vous êtes invité à rejoindre la table
                </template>
                <template v-if="parrain"> par {{ parrain }}</template
                >.
            </p>
        </div>

        <form class="mt-6 space-y-4" @submit.prevent="submit">
            <div>
                <InputLabel for="name" value="Nom" />

                <TextInput
                    id="name"
                    type="text"
                    class="mt-1 block w-full"
                    v-model="form.name"
                    required
                    autofocus
                    autocomplete="name"
                />

                <InputError class="mt-2" :message="form.errors.name" />
            </div>

            <div>
                <InputLabel for="email" value="Adresse électronique" />

                <TextInput
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    v-model="form.email"
                    :readonly="!!email"
                    required
                    autocomplete="username"
                />

                <InputError class="mt-2" :message="form.errors.email" />
            </div>

            <div>
                <InputLabel for="password" value="Mot de passe" />

                <TextInput
                    id="password"
                    type="password"
                    class="mt-1 block w-full"
                    v-model="form.password"
                    required
                    autocomplete="new-password"
                />

                <InputError class="mt-2" :message="form.errors.password" />
            </div>

            <div>
                <InputLabel
                    for="password_confirmation"
                    value="Confirmer le mot de passe"
                />

                <TextInput
                    id="password_confirmation"
                    type="password"
                    class="mt-1 block w-full"
                    v-model="form.password_confirmation"
                    required
                    autocomplete="new-password"
                />

                <InputError
                    class="mt-2"
                    :message="form.errors.password_confirmation"
                />
            </div>

            <!-- Les deux engagements de l'inscription. Des cases, pas une
                 ligne de bas de page : une acceptation qui ne se coche pas
                 ne se prouve pas. Et la transparence voulue par le
                 règlement IA se dit ici aussi, avant de créer le compte. -->
            <div class="space-y-3 pt-2">
                <label class="flex items-start gap-3">
                    <Checkbox
                        v-model:checked="form.cgu"
                        name="cgu"
                        class="mt-0.5"
                    />
                    <span class="text-sm text-stone-600 dark:text-stone-400">
                        J'accepte les
                        <Link
                            :href="route('conditions-generales')"
                            class="underline underline-offset-2"
                            >conditions d'utilisation</Link
                        >
                        et la
                        <Link
                            :href="route('confidentialite')"
                            class="underline underline-offset-2"
                            >politique de confidentialité</Link
                        >, et je sais que le maître du jeu est une intelligence
                        artificielle.
                    </span>
                </label>
                <InputError :message="form.errors.cgu" />

                <label class="flex items-start gap-3">
                    <Checkbox
                        v-model:checked="form.age_minimum"
                        name="age_minimum"
                        class="mt-0.5"
                    />
                    <span class="text-sm text-stone-600 dark:text-stone-400">
                        J'ai quinze ans ou plus.
                    </span>
                </label>
                <InputError :message="form.errors.age_minimum" />
            </div>

            <div class="flex items-center justify-end pt-2">
                <Link
                    :href="route('login')"
                    class="rounded-md text-sm text-stone-600 underline hover:text-stone-900 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:ring-offset-2 dark:text-stone-400 dark:hover:text-stone-100"
                >
                    J'ai déjà un compte
                </Link>

                <PrimaryButton
                    class="ms-4"
                    :class="{ 'opacity-25': form.processing }"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Création…' : 'Créer mon compte' }}
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
