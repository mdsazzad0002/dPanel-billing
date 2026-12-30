<script setup lang="ts">
import { nextTick, onMounted, ref, watch } from 'vue';
import { formatDateTime } from '@/lib/format';
import type { ChatMessage } from '@/types/chat';

const props = defineProps<{
    messages: ChatMessage[];
    /** Whose messages are on the right. */
    side: 'customer' | 'staff';
}>();

const box = ref<HTMLElement>();

const isMine = (item: ChatMessage) =>
    item.is_staff === (props.side === 'staff');

async function toEnd(): Promise<void> {
    await nextTick();
    box.value?.scrollTo({ top: box.value.scrollHeight });
}

onMounted(toEnd);
watch(() => props.messages.at(-1)?.id, toEnd);
</script>

<template>
    <div
        ref="box"
        class="flex-1 space-y-3 overflow-y-auto p-4"
        role="log"
        aria-label="Messages"
        tabindex="0"
    >
        <slot />
        <div
            v-for="item in messages"
            :key="item.id"
            class="flex flex-col"
            :class="isMine(item) ? 'items-end' : 'items-start'"
        >
            <p
                class="max-w-[85%] rounded-2xl px-3.5 py-2.5 text-sm wrap-anywhere whitespace-pre-line"
                :class="
                    isMine(item)
                        ? 'rounded-br-md bg-primary text-primary-foreground'
                        : 'rounded-bl-md bg-muted'
                "
            >
                {{ item.message }}
            </p>
            <p class="mt-1 px-1 text-[0.6875rem] text-muted-foreground">
                <template v-if="item.by">{{ item.by }} · </template
                ><time :datetime="item.created_at">{{
                    formatDateTime(item.created_at)
                }}</time>
            </p>
        </div>
    </div>
</template>
