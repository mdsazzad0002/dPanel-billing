<script setup lang="ts">
import { Globe, Link2, MapPin, MonitorSmartphone } from '@lucide/vue';
import { computed } from 'vue';
import { countryName } from '@/lib/format';
import type { ChatVisitor } from '@/types/chat';

/** Where somebody chats from, in one line above the messages. */
const props = defineProps<{ chat: ChatVisitor & { same_ip: number } }>();

const parts = computed(() =>
    [
        {
            label: 'Country',
            icon: MapPin,
            text: countryName(props.chat.country) || 'Unknown country',
        },
        {
            label: 'IP address',
            icon: Globe,
            text:
                props.chat.ip &&
                props.chat.ip +
                    (props.chat.same_ip
                        ? ` (${props.chat.same_ip} other ${props.chat.same_ip === 1 ? 'chat' : 'chats'})`
                        : ''),
        },
        {
            label: 'Device',
            icon: MonitorSmartphone,
            text: [props.chat.browser, props.chat.platform, props.chat.device]
                .filter(Boolean)
                .join(', '),
        },
        {
            label: 'Began on page',
            icon: Link2,
            text:
                props.chat.page &&
                props.chat.page +
                    (props.chat.referrer
                        ? `, came from ${props.chat.referrer}`
                        : ''),
        },
    ].filter((part) => part.text),
);
</script>

<template>
    <dl
        v-if="chat.ip || chat.country"
        class="flex flex-wrap gap-x-5 gap-y-1.5 border-b bg-muted/40 px-4 py-2.5 text-xs"
    >
        <div
            v-for="part in parts"
            :key="part.label"
            class="flex min-w-0 items-center gap-1.5"
            :title="part.label"
        >
            <dt>
                <component
                    :is="part.icon"
                    class="size-3.5 text-muted-foreground"
                    aria-hidden="true"
                /><span class="sr-only">{{ part.label }}</span>
            </dt>
            <dd class="wrap-anywhere">{{ part.text }}</dd>
        </div>
    </dl>
</template>
