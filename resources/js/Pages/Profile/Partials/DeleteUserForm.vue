<script setup>
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';

const confirmingUserDeletion = ref(false);
const passwordInput = ref(null);

const form = useForm({
    password: '',
});

const confirmUserDeletion = () => {
    confirmingUserDeletion.value = true;

    nextTick(() => passwordInput.value.focus());
};

const deleteUser = () => {
    form.delete(route('profile.destroy'), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onError: () => passwordInput.value.focus(),
        onFinish: () => form.reset(),
    });
};

const closeModal = () => {
    confirmingUserDeletion.value = false;

    form.clearErrors();
    form.reset();
};
</script>

<template>
    <section class="space-y-6">
        <header>
            <p class="mention text-cire-600 dark:text-cire-400">
                Quitter la table
            </p>
            <h2
                class="titre-ouvrage mt-1 text-lg text-cire-700 dark:text-cire-400"
            >
                Supprimer mon compte
            </h2>

            <p class="mt-2 text-sm text-stone-600 dark:text-stone-400">
                La suppression est définitive. Vos personnages sortent de
                l'histoire, et les parties que vous hébergez passent à un autre
                joueur de la table ; celles où vous jouez seul disparaissent. Ce
                que la table a déjà lu de vous reste, anonymisé : l'histoire des
                autres ne se troue pas. Pour emporter vos données avant de
                partir, passez par l'onglet « Mes données ».
            </p>
        </header>

        <DangerButton @click="confirmUserDeletion"
            >Supprimer mon compte</DangerButton
        >

        <Modal :show="confirmingUserDeletion" @close="closeModal">
            <div class="p-6">
                <h2
                    class="text-lg font-medium text-stone-900 dark:text-stone-100"
                >
                    Voulez-vous vraiment supprimer votre compte ?
                </h2>

                <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
                    Cette action est définitive. Saisissez votre mot de passe
                    pour confirmer.
                </p>

                <div class="mt-6">
                    <InputLabel
                        for="password"
                        value="Mot de passe"
                        class="sr-only"
                    />

                    <TextInput
                        id="password"
                        ref="passwordInput"
                        v-model="form.password"
                        type="password"
                        class="mt-1 block w-3/4"
                        placeholder="Mot de passe"
                        @keyup.enter="deleteUser"
                    />

                    <InputError :message="form.errors.password" class="mt-2" />
                </div>

                <div class="mt-6 flex justify-end">
                    <SecondaryButton @click="closeModal">
                        Annuler
                    </SecondaryButton>

                    <DangerButton
                        class="ms-3"
                        :class="{ 'opacity-25': form.processing }"
                        :disabled="form.processing"
                        @click="deleteUser"
                    >
                        Supprimer mon compte
                    </DangerButton>
                </div>
            </div>
        </Modal>
    </section>
</template>
