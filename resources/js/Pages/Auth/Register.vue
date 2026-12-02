<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthenticationCard from '@/Components/Auth/AuthenticationCard.vue';
import AuthenticationCardLogo from '@/Components/Auth/AuthenticationCardLogo.vue';
import Checkbox from '@/Components/Form/Checkbox.vue';
import InputError from '@/Components/Form/InputError.vue';
import InputLabel from '@/Components/Form/InputLabel.vue';
import ItemPicker from '@/Components/Game/Items/ItemPicker.vue';
import PrimaryButton from '@/Components/Buttons/PrimaryButton.vue';
import TextInput from '@/Components/Form/TextInput.vue';
import SelectInput from '@/Components/Form/SelectInput.vue';

const props = defineProps({
    rosterRequired: { type: Boolean, default: false },
    rosterAccounts: { type: Array, default: () => [] },
    defaultIcon: { type: Object, default: null }, // { id, name, icon }: a random starting avatar icon
});

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    account_id: '',
    icon_id: props.defaultIcon?.id ?? null,
    terms: false,
    age_confirmed: false,
});

// Clan/group registration is closed until the roster has at least one
// unclaimed account for the new user to select.
const registrationClosed = props.rosterRequired && props.rosterAccounts.length === 0;

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <Head title="Register" />

    <AuthenticationCard>
        <template #logo>
            <AuthenticationCardLogo />
        </template>

        <div v-if="registrationClosed"
             class="rounded p-4 text-center text-sm pack-bg-card border pack-accent-border resource-pack-border">
            Registration is currently closed — there are no available accounts to claim.
            Ask an admin to add you to the roster, then register here.
            <div class="mt-3">
                <Link :href="route('login')" class="link link-hover">Back to login</Link>
            </div>
        </div>

        <form v-else @submit.prevent="submit">
            <div v-if="rosterRequired">
                <InputLabel for="account_id" value="Your account" />
                <SelectInput
                    id="account_id"
                    v-model="form.account_id"
                    class="mt-1"
                    :error="form.errors.account_id !== undefined"
                    required
                >
                    <option value="" disabled>Select the account you own</option>
                    <option v-for="account in rosterAccounts" :key="account.id" :value="account.id">
                        {{ account.username }}
                    </option>
                </SelectInput>
                <InputError class="mt-2" :message="form.errors.account_id" />
            </div>

            <div :class="{ 'mt-4': rosterRequired }">
                <InputLabel for="name" value="Name" />
                <TextInput
                    id="name"
                    v-model="form.name"
                    type="text"
                    class="mt-1 w-full"
                    required
                    autofocus
                    autocomplete="name"
                />
                <InputError class="mt-2" :message="form.errors.name" />
            </div>

            <div class="mt-4">
                <InputLabel for="email" value="Email" />
                <TextInput
                    id="email"
                    v-model="form.email"
                    type="email"
                    class="mt-1 w-full"
                    required
                    autocomplete="username"
                />
                <InputError class="mt-2" :message="form.errors.email" />
            </div>

            <div class="mt-4">
                <InputLabel for="icon_id" value="Icon" />
                <ItemPicker id="icon_id" v-model="form.icon_id" :model-item="defaultIcon" class="mt-1"
                            :error="form.errors.icon_id !== undefined" placeholder="Search for an item…" random />
                <p class="mt-1 text-xs text-base-content/60">Shown next to your accounts. You can change it later.</p>
                <InputError class="mt-2" :message="form.errors.icon_id" />
            </div>

            <div class="mt-4">
                <InputLabel for="password" value="Password" />
                <TextInput
                    id="password"
                    v-model="form.password"
                    type="password"
                    class="mt-1 w-full"
                    required
                    autocomplete="new-password"
                />
                <InputError class="mt-2" :message="form.errors.password" />
            </div>

            <div class="mt-4">
                <InputLabel for="password_confirmation" value="Confirm Password" />
                <TextInput
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    type="password"
                    class="mt-1 w-full"
                    required
                    autocomplete="new-password"
                />
                <InputError class="mt-2" :message="form.errors.password_confirmation" />
            </div>

            <div v-if="$page.props.jetstream.hasTermsAndPrivacyPolicyFeature" class="mt-4">
                <InputLabel for="terms">
                    <div class="flex items-center">
                        <Checkbox id="terms" v-model:checked="form.terms" name="terms" required />

                        <div class="ms-2">
                            I agree to the <a target="_blank" :href="route('terms.show')" class="link link-hover">Terms of Service</a> and <a target="_blank" :href="route('policy.show')" class="link link-hover">Privacy Policy</a>
                        </div>
                    </div>
                    <InputError class="mt-2" :message="form.errors.terms" />
                </InputLabel>
            </div>

            <div class="mt-4">
                <InputLabel for="age_confirmed">
                    <div class="flex items-center">
                        <Checkbox id="age_confirmed" v-model:checked="form.age_confirmed" name="age_confirmed" required />

                        <div class="ms-2">I am at least 13 years old</div>
                    </div>
                    <InputError class="mt-2" :message="form.errors.age_confirmed" />
                </InputLabel>
            </div>

            <div class="flex items-center justify-end mt-4">
                <Link :href="route('login')" class="link link-hover text-sm text-base-content/70">
                    Already registered?
                </Link>

                <PrimaryButton class="ms-4" :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                    Register
                </PrimaryButton>
            </div>
        </form>
    </AuthenticationCard>
</template>
