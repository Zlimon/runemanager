<script setup>
import ActionSection from '@/Components/Form/ActionSection.vue';
</script>

<template>
    <ActionSection>
        <template #title>
            Download Your Data
        </template>

        <template #description>
            Get a copy of everything this site holds about you.
        </template>

        <template #content>
            <div class="max-w-xl text-sm text-base-content/70">
                One JSON file with your profile, sessions and API tokens, and every OSRS account you have claimed:
                its hiscores, bank, inventory, quests, collection log, loot, feed events and history. Screenshots are
                listed, not included; save them from Settings → Screenshots.
            </div>

            <div class="mt-5">
                <a :href="route('user.data-export')" class="btn btn-outline" download>
                    Download My Data
                </a>
            </div>
        </template>
    </ActionSection>
</template>
