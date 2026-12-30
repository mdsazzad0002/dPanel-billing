<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { useIntervalFn } from '@vueuse/core';
import {
    ArrowLeft,
    Bot,
    ChartNoAxesColumn,
    MessageCircle,
    SendHorizontal,
} from '@lucide/vue';
import type { Channel } from 'pusher-js';
import { onBeforeUnmount, onMounted } from 'vue';
import ChatVisitorDetails from '@/components/admin/ChatVisitorDetails.vue';
import ChatMessages from '@/components/ChatMessages.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import TicketStatusBadge from '@/components/TicketStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { countryName, formatDateTime } from '@/lib/format';
import { isLive, openSocket } from '@/lib/socket';
import { close, index, reply, report, show } from '@/routes/admin/chats';
import { show as showCustomer } from '@/routes/admin/customers';
import type { ChatMessage, ChatVisitor } from '@/types/chat';
import type { TicketStatus } from '@/types/ticket';

defineProps<{
    chats: {
        id: number;
        name: string;
        status: TicketStatus;
        country: string | null;
        last_message: string | null;
        last_message_at: string | null;
    }[];
    chat:
        | ({
              id: number;
              name: string;
              email: string;
              status: TicketStatus;
              user_id: number | null;
              assignee: string | null;
              started_at: string | null;
              /** Other chats from the same address. */
              same_ip: number;
              has_ai: boolean;
              messages: ChatMessage[];
          } & ChatVisitor)
        | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Live chat', href: index() }] },
});

const page = usePage();
let channel: Channel | undefined;

function refresh(): void {
    router.reload({ only: ['chats', 'chat', 'open_chats'] });
}

// Every visit of this page tells the store that somebody is here (ChatDesk),
// so it also asks while the socket works; without one it asks much more often.
let ticks = 0;
useIntervalFn(() => {
    ticks++;

    if (ticks % 9 === 0 || (!isLive.value && !document.hidden)) {
        refresh();
    }
}, 5000);

onMounted(async () => {
    const config = page.props.live_chat.socket;

    if (config) {
        const socket = await openSocket(config);
        channel = socket.subscribe('private-support');
        channel.bind('chat.changed', refresh);
        // What was said while the connection was away.
        channel.bind('pusher:subscription_succeeded', refresh);
    }
});
onBeforeUnmount(() => {
    channel?.unbind_all();
    channel?.unsubscribe();
});

function onEnter(event: KeyboardEvent): void {
    if (!event.shiftKey && !event.isComposing) {
        event.preventDefault();
        (event.target as HTMLTextAreaElement).form?.requestSubmit();
    }
}
</script>

<template>
    <Head title="Live chat" />

    <div class="mx-auto w-full px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex flex-wrap items-start justify-between gap-x-4">
            <Heading
                title="Live chat"
                description="Visitors see that you are online while this page is open"
            />
            <Button
                v-if="page.props.auth.user.role === 'admin'"
                variant="outline"
                class="mb-6"
                as-child
                ><Link :href="report()"
                    ><ChartNoAxesColumn aria-hidden="true" /> Report</Link
                ></Button
            >
        </div>

        <div
            class="grid h-[calc(100svh-14rem)] min-h-[28rem] overflow-hidden rounded-2xl border bg-card shadow-sm lg:grid-cols-[20rem_minmax(0,1fr)]"
        >
            <!-- On a phone: the list, or one chat. -->
            <div
                class="min-h-0 overflow-y-auto lg:border-r"
                :class="{ 'hidden lg:block': chat }"
            >
                <p
                    v-if="!chats.length"
                    class="p-8 text-center text-sm text-muted-foreground"
                >
                    No chats yet.
                </p>
                <ul>
                    <li v-for="item in chats" :key="item.id" class="border-b">
                        <Link
                            :href="show(item.id)"
                            class="block px-4 py-3 outline-none hover:bg-muted/60 focus-visible:bg-muted"
                            :class="{ 'bg-primary/5': item.id === chat?.id }"
                            :aria-current="
                                item.id === chat?.id ? 'page' : undefined
                            "
                        >
                            <span
                                class="flex items-center justify-between gap-2"
                            >
                                <span class="truncate text-sm font-semibold">{{
                                    item.name
                                }}</span>
                                <TicketStatusBadge :status="item.status" />
                            </span>
                            <span
                                class="mt-1 block truncate text-sm text-muted-foreground"
                                >{{ item.last_message }}</span
                            >
                            <span
                                class="mt-0.5 block text-xs text-muted-foreground"
                                >{{ formatDateTime(item.last_message_at)
                                }}<template v-if="item.country">
                                    · {{ countryName(item.country) }}</template
                                ></span
                            >
                        </Link>
                    </li>
                </ul>
            </div>

            <section
                v-if="chat"
                class="flex min-h-0 flex-col"
                :aria-label="`Chat with ${chat.name}`"
            >
                <header class="flex items-center gap-3 border-b px-4 py-3">
                    <Button
                        variant="ghost"
                        size="icon"
                        class="lg:hidden"
                        as-child
                    >
                        <Link :href="index()" aria-label="All chats"
                            ><ArrowLeft aria-hidden="true"
                        /></Link>
                    </Button>
                    <div class="min-w-0 flex-1">
                        <h2 class="truncate font-bold">{{ chat.name }}</h2>
                        <p class="truncate text-xs text-muted-foreground">
                            <a
                                :href="`mailto:${chat.email}`"
                                class="hover:underline"
                                >{{ chat.email }}</a
                            ><template v-if="!chat.user_id">
                                · not logged in</template
                            ><template v-if="chat.assignee">
                                · {{ chat.assignee }}</template
                            >
                        </p>
                    </div>
                    <Button
                        v-if="
                            chat.user_id &&
                            page.props.auth.user.role === 'admin'
                        "
                        size="sm"
                        variant="outline"
                        as-child
                        ><Link :href="showCustomer(chat.user_id)"
                            >Customer</Link
                        ></Button
                    >
                    <Form
                        v-if="chat.status !== 'closed'"
                        v-bind="close.form(chat.id)"
                        v-slot="{ processing }"
                        ><Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            :disabled="processing"
                            >Close</Button
                        ></Form
                    >
                </header>
                <ChatVisitorDetails :chat="chat" />
                <p
                    v-if="chat.has_ai && chat.status !== 'closed'"
                    class="flex items-center gap-2 border-b bg-primary/5 px-4 py-2 text-xs"
                >
                    <Bot
                        class="size-4 shrink-0 text-primary"
                        aria-hidden="true"
                    />
                    The AI answers here. When you write, it stops until the chat
                    is closed.
                </p>
                <ChatMessages
                    :key="chat.id"
                    :messages="chat.messages"
                    side="staff"
                />
                <Form
                    :key="`answer-${chat.id}`"
                    v-bind="reply.form(chat.id)"
                    class="border-t p-3"
                    reset-on-success
                    :options="{ preserveScroll: true, preserveState: true }"
                    v-slot="{ errors, processing }"
                >
                    <div class="flex items-end gap-2">
                        <textarea
                            name="message"
                            rows="1"
                            required
                            maxlength="2000"
                            placeholder="Write an answer"
                            aria-label="Answer"
                            class="field-sizing-content max-h-40 min-h-10 flex-1 resize-none rounded-xl border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20"
                            @keydown.enter="onEnter"
                        />
                        <Button type="submit" :disabled="processing">
                            <SendHorizontal aria-hidden="true" /> Send
                        </Button>
                    </div>
                    <InputError :message="errors.message" />
                </Form>
            </section>
            <div
                v-else
                class="hidden flex-col items-center justify-center gap-3 text-sm text-muted-foreground lg:flex"
            >
                <MessageCircle class="size-8" aria-hidden="true" />
                Choose a chat to answer.
            </div>
        </div>
    </div>
</template>
