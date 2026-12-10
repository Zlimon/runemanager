<script setup>
/*
 * Landing page of a one-time Owner setup link (OwnerSetupLinkController).
 * Opening the link only shows this page; the button uses the link up, so a
 * mail scanner that fetches the link first cannot spend it.
 */
import { Head, useForm } from '@inertiajs/vue3';
import AuthenticationCard from '@/Components/Auth/AuthenticationCard.vue';
import AuthenticationCardLogo from '@/Components/Auth/AuthenticationCardLogo.vue';
import PrimaryButton from '@/Components/Buttons/PrimaryButton.vue';

const props = defineProps({
    email: String,
    token: String,
});

const form = useForm({});

const submit = () => {
    form.post(route('password.setup.store', props.token));
};
</script>

<template>
    <Head title="Choose your password" />

    <AuthenticationCard>
        <template #logo>
            <AuthenticationCardLogo />
        </template>

        <div class="mb-4 text-sm text-base-content/70">
            Your site is ready. Choose a password for <span class="font-medium">{{ email }}</span> to sign in as
            its owner. This link works once.
        </div>

        <form @submit.prevent="submit">
            <div class="flex items-center justify-end">
                <PrimaryButton :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                    Choose password
                </PrimaryButton>
            </div>
        </form>
    </AuthenticationCard>
</template>
