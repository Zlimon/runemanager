<script setup>
/*
 * The Jagex Fan Content Policy disclaimer (section 8.1) plus links to the
 * privacy policy and terms. Shown on every page and deliberately not
 * configurable: the wording is required by the policy.
 */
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
        </p>
    </footer>
</template>
