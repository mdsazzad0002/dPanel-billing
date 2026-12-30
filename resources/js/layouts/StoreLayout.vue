<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AuthDialog from '@/components/AuthDialog.vue';
import ChatWidget from '@/components/ChatWidget.vue';
import ImpersonationBar from '@/components/ImpersonationBar.vue';
import StoreFooter from '@/components/StoreFooter.vue';
import StoreHeader from '@/components/StoreHeader.vue';

const page = usePage();
// They answer chats; they do not start one.
const isStaff = computed(
    () => (page.props.auth.user?.role ?? 'client') !== 'client',
);
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background text-foreground">
        <ImpersonationBar />
        <StoreHeader />

        <!-- The pages set their own width: the hero goes from edge to edge. -->
        <main class="flex-1">
            <slot />
        </main>

        <StoreFooter />
        <ChatWidget v-if="!isStaff" />
        <AuthDialog />
    </div>
</template>
