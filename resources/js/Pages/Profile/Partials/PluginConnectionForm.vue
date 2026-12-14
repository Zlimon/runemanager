<script setup>
/*
 * Tells a member exactly what to enter in the RuneLite plugin. The Base URL is
 * the site's canonical address (APP_URL): a member who types a variant that
 * redirects (http://, a bare domain that forwards to www.) passes the plugin's
 * version check and then fails at login, because a redirected POST loses its
 * body and its token.
 */
import { ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import ActionSection from '@/Components/Form/ActionSection.vue';
import InputLabel from '@/Components/Form/InputLabel.vue';
import TextInput from '@/Components/Form/TextInput.vue';

const page = usePage();
const baseUrl = page.props.app.url;
const email = page.props.auth.user.email;
const copied = ref(null);

const copy = async (field, value) => {
    try {
        await navigator.clipboard.writeText(value);
        copied.value = field;
        setTimeout(() => (copied.value = null), 2000);
    } catch {
        // Clipboard unavailable (insecure context or denied): the field is
        // still selectable by hand.
    }
};
</script>

<template>
    <ActionSection>
        <template #title>
            Connect the RuneLite Plugin
        </template>

        <template #description>
            What to enter in the RuneManager plugin's settings in RuneLite.
        </template>

        <template #content>
            <div class="max-w-xl text-sm text-base-content/70">
                Install <span class="font-medium">RuneManager</span> from RuneLite's Plugin Hub, open its settings and
                fill in these two fields, then your password. Use the Base URL exactly as shown.
            </div>

            <div class="mt-5 max-w-xl space-y-4">
                <div>
                    <InputLabel for="plugin-base-url" value="Connection → Base URL" />
                    <div class="mt-1 flex gap-2">
                        <TextInput id="plugin-base-url" :model-value="baseUrl" readonly class="w-full font-mono"
                                   @focus="$event.target.select()" />
                        <button type="button" class="btn btn-outline" @click="copy('url', baseUrl)">
                            {{ copied === 'url' ? 'Copied' : 'Copy' }}
                        </button>
                    </div>
                </div>

                <div>
                    <InputLabel for="plugin-email" value="Credentials → Email" />
                    <div class="mt-1 flex gap-2">
                        <TextInput id="plugin-email" :model-value="email" readonly class="w-full font-mono"
                                   @focus="$event.target.select()" />
                        <button type="button" class="btn btn-outline" @click="copy('email', email)">
                            {{ copied === 'email' ? 'Copied' : 'Copy' }}
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </ActionSection>
</template>
