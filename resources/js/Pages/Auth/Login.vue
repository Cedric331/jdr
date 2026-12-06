<script setup>
import Checkbox from '@/Components/Checkbox.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const inscriptionOuverte = computed(
    () => usePage().props.inscriptionOuverte ?? false,
);

defineProps({
    canResetPassword: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Connexion" />

        <h1 class="titre-ouvrage text-xl">Content de vous revoir</h1>
        <p class="mt-1 text-sm text-stone-500 dark:text-stone-400">
            Vos parties vous attendent.
        </p>

        <div
            v-if="status"
            class="mt-4 rounded-md border border-lierre-500/40 bg-lierre-500/10 px-3 py-2 text-sm text-lierre-700 dark:text-lierre-400"
        >
            {{ status }}
        </div>

        <form class="mt-6 space-y-4" @submit.prevent="submit">
            <div>
                <InputLabel for="email" value="Adresse électronique" />
                <TextInput
                    id="email"
                    v-model="form.email"
                    type="email"
                    class="mt-1 block w-full"
                    required
                    autofocus
                    autocomplete="username"
                />
                <InputError class="mt-2" :message="form.errors.email" />
            </div>

            <div>
                <InputLabel for="password" value="Mot de passe" />
                <TextInput
                    id="password"
                    v-model="form.password"
                    type="password"
                    class="mt-1 block w-full"
                    required
                    autocomplete="current-password"
                />
                <InputError class="mt-2" :message="form.errors.password" />
            </div>

            <label class="flex items-center">
                <Checkbox v-model:checked="form.remember" name="remember" />
                <span class="ms-2 text-sm text-stone-600 dark:text-stone-400">
                    Rester connecté sur cet appareil
                </span>
            </label>

            <div class="flex items-center justify-between gap-4 pt-2">
                <Link
                    v-if="canResetPassword"
                    :href="route('password.request')"
                    class="rounded text-sm text-stone-500 underline underline-offset-2 transition hover:text-stone-800 dark:text-stone-400 dark:hover:text-stone-200"
                >
                    Mot de passe oublié ?
                </Link>
                <PrimaryButton class="ms-auto" :disabled="form.processing">
                    {{ form.processing ? 'Connexion…' : 'Se connecter' }}
                </PrimaryButton>
            </div>
        </form>

        <p
            v-if="inscriptionOuverte"
            class="mt-6 border-t border-parchemin-200 pt-4 text-sm text-stone-500 dark:border-encre-700 dark:text-stone-400"
        >
            Première visite ?
            <Link
                :href="route('inscription.ouverte')"
                class="rounded text-laiton-600 underline underline-offset-2 transition hover:text-laiton-500 dark:text-laiton-400 dark:hover:text-laiton-300"
            >
                Créer un compte
            </Link>
        </p>
        <p
            v-else
            class="mt-6 border-t border-parchemin-200 pt-4 text-xs text-stone-500 dark:border-encre-700 dark:text-stone-400"
        >
            L'inscription se fait uniquement sur invitation. Demandez son lien à
            l'hôte de votre partie.
        </p>
    </GuestLayout>
</template>
