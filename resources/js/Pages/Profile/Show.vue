<script setup>
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import DeleteUserForm from '@/Pages/Profile/Partials/DeleteUserForm.vue';
import DownloadDataForm from '@/Pages/Profile/Partials/DownloadDataForm.vue';
import PluginConnectionForm from '@/Pages/Profile/Partials/PluginConnectionForm.vue';
import LogoutOtherBrowserSessionsForm from '@/Pages/Profile/Partials/LogoutOtherBrowserSessionsForm.vue';
import SectionBorder from '@/Components/Form/SectionBorder.vue';
import TwoFactorAuthenticationForm from '@/Pages/Profile/Partials/TwoFactorAuthenticationForm.vue';
import UpdatePasswordForm from '@/Pages/Profile/Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from '@/Pages/Profile/Partials/UpdateProfileInformationForm.vue';

defineProps({
    confirmsTwoFactorAuthentication: Boolean,
    sessions: Array,
    iconItem: { type: Object, default: null }, // { id, name, icon } of the avatar item
});
</script>

<template>
    <SettingsLayout title="Profile">
        <div class="space-y-10">
            <div v-if="$page.props.jetstream.canUpdateProfileInformation">
                <UpdateProfileInformationForm :user="$page.props.auth.user" :icon-item="iconItem" />
                <SectionBorder />
            </div>

            <PluginConnectionForm />
            <SectionBorder />

            <div v-if="$page.props.jetstream.canUpdatePassword">
                <UpdatePasswordForm />
                <SectionBorder />
            </div>

            <div v-if="$page.props.jetstream.canManageTwoFactorAuthentication">
                <TwoFactorAuthenticationForm :requires-confirmation="confirmsTwoFactorAuthentication" />
                <SectionBorder />
            </div>

            <LogoutOtherBrowserSessionsForm :sessions="sessions" />

            <SectionBorder />
            <DownloadDataForm />

            <template v-if="$page.props.jetstream.hasAccountDeletionFeatures">
                <SectionBorder />
                <DeleteUserForm />
            </template>
        </div>
    </SettingsLayout>
</template>
