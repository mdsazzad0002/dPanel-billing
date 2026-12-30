<script setup lang="ts">
import Heading from '@/components/Heading.vue';
import SettingsNav from '@/components/SettingsNav.vue';
import { settingPages } from '@/lib/settingPages';

// The breadcrumbs are for the layout around this one.
defineOptions({ inheritAttrs: false });
</script>

<template>
    <div class="mx-auto w-full px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="Settings"
            description="How your company, your shop and your customers' accounts work"
        />
        <div class="xl:flex xl:items-start xl:gap-8">
            <SettingsNav :pages="settingPages" />
            <div class="min-w-0 xl:flex-1">
                <slot />
            </div>
        </div>
    </div>
</template>
