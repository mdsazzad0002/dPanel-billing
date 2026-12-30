<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { authTab } from '@/lib/authDialog';
import type { AuthTab } from '@/lib/authDialog';
import { login, register } from '@/routes';

/** To log in or sign up without leaving the page. It stays a link, for a new tab. */
const props = defineProps<{ to: AuthTab }>();

const page = usePage();
const urls = { login: login.url(), register: register.url() };

function open(event: MouseEvent): void {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
        return;
    }
    event.preventDefault();
    // These pages show such a form themselves.
    if (page.component.startsWith('auth/')) {
        router.visit(urls[props.to]);
    } else {
        // A menu that this link is in closes first and takes the focus.
        setTimeout(() => (authTab.value = props.to));
    }
}
</script>

<template>
    <a :href="urls[to]" @click="open"><slot /></a>
</template>
