<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { search } from '@/routes/domains';

/** The small search box in the store header. */
defineProps<{ id: string }>();
</script>

<template>
    <Form
        v-bind="search.form()"
        role="search"
        class="flex items-center rounded-lg border bg-background shadow-xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50"
        v-slot="{ processing }"
    >
        <label :for="id" class="sr-only">Domain name</label>
        <input
            :id="id"
            name="q"
            type="text"
            required
            maxlength="255"
            placeholder="Find a domain"
            autocapitalize="none"
            autocomplete="off"
            spellcheck="false"
            class="h-9 w-full min-w-0 flex-1 bg-transparent pl-3 text-sm outline-none placeholder:text-muted-foreground"
        />
        <button
            type="submit"
            class="flex size-9 shrink-0 items-center justify-center rounded-r-lg text-muted-foreground outline-none hover:text-foreground focus-visible:text-foreground"
            aria-label="Search for a domain"
            :disabled="processing"
        >
            <Search class="size-4" aria-hidden="true" />
        </button>
    </Form>
</template>
