<script setup>
/*
 * The Jagex Fan Content Policy disclaimer (section 8.1) plus links to the
 * privacy policy and terms. Shown on every page and deliberately not
 * configurable: the wording is required by the policy. On a managed instance
 * it also carries the hosting provider's report link and contact, which the
 * DSA requires and the site owner cannot remove.
 */
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const props = defineProps({
    // Overrides the shared `hosting` prop; only the styleguide passes it, to
    // preview a managed instance's footer.
    hosting: { type: Object, default: undefined },
});

const page = usePage();
const hosting = computed(() => (props.hosting !== undefined ? props.hosting : page.props.hosting) ?? null);
</script>

<template>
    <footer class="px-4 py-6 text-center text-xs text-base-content/60">
        <p class="mx-auto max-w-3xl">
            Created using intellectual property belonging to Jagex Limited under the terms of Jagex's Fan Content
            Policy. This content is not endorsed by or affiliated with Jagex.
        </p>
        <p class="mt-2 space-x-3">
            <a :href="route('policy.show')" class="link link-hover">Privacy Policy</a>
            <a :href="route('terms.show')" class="link link-hover">Terms of Service</a>
            <a v-if="hosting?.report_url" :href="hosting.report_url" class="link link-hover"
               target="_blank" rel="noopener noreferrer">Report content</a>
            <a v-if="hosting?.contact_email" :href="`mailto:${hosting.contact_email}`" class="link link-hover">Contact the host</a>
        </p>
    </footer>
</template>
