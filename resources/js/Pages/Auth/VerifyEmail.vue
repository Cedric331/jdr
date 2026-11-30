<script setup>
import { computed } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    status: {
        type: String,
    },
});

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};

const verificationLinkSent = computed(
    () => props.status === 'verification-link-sent',
);
</script>

<template>
    <GuestLayout>
        <Head title="Vérification de l'adresse" />

        <div class="mb-4 text-sm text-stone-600 dark:text-stone-400">
            Bienvenue. Avant de commencer, confirmez votre adresse en cliquant
            sur le lien que nous venons de vous envoyer. Si vous ne l'avez pas
            reçu, nous pouvons vous en envoyer un autre.
        </div>

        <div
            class="mb-4 text-sm font-medium text-emerald-700 dark:text-emerald-300"
            v-if="verificationLinkSent"
        >
            Un nouveau lien de vérification vient d'être envoyé à votre adresse.
        </div>

        <form @submit.prevent="submit">
            <div class="mt-4 flex items-center justify-between">
                <PrimaryButton
                    :class="{ 'opacity-25': form.processing }"
                    :disabled="form.processing"
                >
                    Renvoyer le lien
                </PrimaryButton>

                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="rounded-md text-sm text-stone-600 underline hover:text-stone-900 focus:outline-none focus:ring-2 focus:ring-offset-2 focus-visible:ring-amber-500 dark:text-stone-400 dark:hover:text-stone-100"
                    >Se déconnecter</Link
                >
            </div>
        </form>
    </GuestLayout>
</template>
