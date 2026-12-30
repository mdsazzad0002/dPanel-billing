<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    ChevronRight,
    CircleHelp,
    House,
    LifeBuoy,
    Mail,
    MessageCircle,
    MessageSquare,
    Phone,
    SendHorizontal,
    X,
} from '@lucide/vue';
import { useEventListener } from '@vueuse/core';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import ChatMessages from '@/components/ChatMessages.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useChat } from '@/composables/useChat';
import { chatTab as tab, isChatOpen as isOpen } from '@/lib/chatWidget';
import type { ChatTab } from '@/lib/chatWidget';
import { home } from '@/routes';
import { create as openTicket } from '@/routes/tickets';

const page = usePage();
const isReading = computed(() => isOpen.value && tab.value === 'messages');
const {
    chat,
    messages,
    online,
    unread,
    isLoaded,
    isSending,
    isAiWriting,
    errors,
    send,
} = useChat(isReading, isOpen);

const form = reactive({ message: '', name: '', email: '' });
const launcher = ref<HTMLButtonElement>();
const panel = ref<HTMLElement>();
const support = computed(() => page.props.support);
const phoneUrl = computed(
    () => `tel:${support.value.phone?.replace(/[^0-9+]/g, '')}`,
);
// Only the first time, and only from someone who is not logged in.
const asksWho = computed(
    () => isLoaded.value && !chat.value && !page.props.auth.user,
);
const presence = computed(() =>
    online.value
        ? 'We are online now'
        : page.props.live_chat.has_ai
          ? 'Our AI assistant answers right away'
          : 'Leave a message, we answer here',
);

const tabs: { value: ChatTab; label: string; icon: typeof House }[] = [
    { value: 'home', label: 'Home', icon: House },
    { value: 'messages', label: 'Messages', icon: MessageSquare },
    { value: 'help', label: 'Help', icon: CircleHelp },
];

const helpLinks = computed(() => [
    {
        title: 'Questions and answers',
        text: 'Plans, payment and getting started.',
        href: `${home.url()}#faq`,
        icon: CircleHelp,
    },
    {
        title: 'Open a ticket',
        text: 'For anything that takes longer.',
        href: openTicket.url(),
        icon: LifeBuoy,
    },
]);

const row =
    'flex w-full items-center gap-3 rounded-2xl border bg-card p-4 text-left shadow-sm outline-none transition hover:border-primary/40 hover:shadow-md focus-visible:ring-4 focus-visible:ring-ring/20';

async function submit(): Promise<void> {
    if (form.message.trim() && !isSending.value && (await send(form))) {
        form.message = '';
    }
}

function onEnter(event: KeyboardEvent): void {
    // Enter also ends a word in Bangla and other input methods.
    if (!event.shiftKey && !event.isComposing) {
        event.preventDefault();
        void submit();
    }
}

function close(): void {
    isOpen.value = false;
    launcher.value?.focus();
}

watch([isOpen, tab], async () => {
    if (isOpen.value) {
        await nextTick();
        (
            panel.value?.querySelector<HTMLElement>('textarea') ?? panel.value
        )?.focus({ preventScroll: true });
    }
});

useEventListener('keydown', (event: KeyboardEvent) => {
    if (event.key === 'Escape' && isOpen.value) {
        close();
    }
});
</script>

<template>
    <Transition
        enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
        enter-from-class="translate-y-3 opacity-0"
        leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
        leave-to-class="translate-y-3 opacity-0"
    >
        <section
            v-if="isOpen"
            id="chat-panel"
            ref="panel"
            class="fixed inset-x-3 top-3 bottom-24 z-50 flex flex-col overflow-hidden rounded-3xl border bg-background shadow-lg outline-none sm:top-auto sm:right-6 sm:left-auto sm:h-[min(38rem,calc(100svh-8rem))] sm:w-[24.5rem]"
            role="dialog"
            aria-label="Chat"
            tabindex="-1"
        >
            <!-- Home -->
            <div
                v-if="tab === 'home'"
                class="bg-tint flex-1 overflow-y-auto p-5"
            >
                <div class="flex items-center">
                    <AppLogo />
                </div>
                <h2 class="mt-8 text-3xl font-extrabold tracking-tight">
                    Hello! 👋
                </h2>
                <p class="mt-1.5 text-muted-foreground">
                    How can we help you today?
                </p>
                <div class="mt-6 space-y-3">
                    <button
                        type="button"
                        :class="row"
                        @click="tab = 'messages'"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="block font-bold">{{
                                chat ? 'Continue your chat' : 'Chat with us'
                            }}</span>
                            <span
                                class="mt-0.5 flex items-center gap-1.5 text-sm text-muted-foreground"
                            >
                                <span
                                    v-if="online"
                                    class="size-2 rounded-full bg-success"
                                    aria-hidden="true"
                                />{{ presence }}
                            </span>
                        </span>
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground"
                        >
                            <ArrowUpRight class="size-5" aria-hidden="true" />
                        </span>
                    </button>
                    <a v-if="support.phone" :href="phoneUrl" :class="row">
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary"
                        >
                            <Phone class="size-5" aria-hidden="true" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-bold">Call us</span>
                            <span class="block text-sm text-muted-foreground">{{
                                support.phone
                            }}</span>
                        </span>
                        <ChevronRight
                            class="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </a>
                    <a
                        v-if="support.email"
                        :href="`mailto:${support.email}`"
                        :class="row"
                    >
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary"
                        >
                            <Mail class="size-5" aria-hidden="true" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-bold"
                                >Send an email</span
                            >
                            <span
                                class="block text-sm break-all text-muted-foreground"
                                >{{ support.email }}</span
                            >
                        </span>
                        <ChevronRight
                            class="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </a>
                </div>
            </div>

            <!-- Messages -->
            <template v-else-if="tab === 'messages'">
                <header class="bg-tint border-b px-5 py-4">
                    <h2 class="font-bold">{{ page.props.name }}</h2>
                    <p
                        class="flex items-center gap-1.5 text-xs text-muted-foreground"
                    >
                        <span
                            v-if="online"
                            class="size-2 rounded-full bg-success"
                            aria-hidden="true"
                        />{{ presence }}
                    </p>
                </header>
                <ChatMessages
                    :messages="messages"
                    side="customer"
                    :is-ai-writing="isAiWriting"
                >
                    <p
                        class="max-w-[85%] rounded-2xl rounded-bl-md bg-muted px-3.5 py-2.5 text-sm"
                    >
                        Hello! Ask us anything about hosting, domains or your
                        account.
                    </p>
                </ChatMessages>
                <form class="space-y-2 border-t p-3" @submit.prevent="submit">
                    <template v-if="asksWho">
                        <Input
                            v-model="form.name"
                            required
                            maxlength="100"
                            autocomplete="name"
                            placeholder="Your name"
                            aria-label="Your name"
                        />
                        <InputError :message="errors.name" />
                        <Input
                            v-model="form.email"
                            type="email"
                            required
                            maxlength="255"
                            autocomplete="email"
                            placeholder="Your email address"
                            aria-label="Your email address"
                        />
                        <InputError :message="errors.email" />
                    </template>
                    <div class="flex items-end gap-2">
                        <textarea
                            v-model="form.message"
                            rows="1"
                            required
                            maxlength="2000"
                            placeholder="Write a message"
                            aria-label="Message"
                            class="field-sizing-content max-h-32 min-h-10 flex-1 resize-none rounded-xl border border-input bg-card px-3 py-2 text-base outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 sm:text-sm"
                            @keydown.enter="onEnter"
                        />
                        <Button
                            type="submit"
                            size="icon"
                            class="size-10 rounded-xl"
                            aria-label="Send"
                            :disabled="isSending || !form.message.trim()"
                        >
                            <SendHorizontal aria-hidden="true" />
                        </Button>
                    </div>
                    <InputError :message="errors.message" />
                </form>
            </template>

            <!-- Help -->
            <div v-else class="flex-1 space-y-3 overflow-y-auto p-5">
                <h2 class="mb-4 text-xl font-bold">Help</h2>
                <Link
                    v-for="item in helpLinks"
                    :key="item.title"
                    :href="item.href"
                    :class="row"
                    @click="isOpen = false"
                >
                    <component
                        :is="item.icon"
                        class="size-5 shrink-0 text-primary"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-bold">{{
                            item.title
                        }}</span>
                        <span class="block text-sm text-muted-foreground">{{
                            item.text
                        }}</span>
                    </span>
                    <ChevronRight
                        class="size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                </Link>
            </div>

            <nav class="grid grid-cols-3 border-t bg-card" aria-label="Chat">
                <button
                    v-for="item in tabs"
                    :key="item.value"
                    type="button"
                    class="relative flex flex-col items-center gap-1 py-2.5 text-xs font-semibold outline-none focus-visible:bg-accent"
                    :class="
                        tab === item.value
                            ? 'text-primary'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-current="tab === item.value ? 'true' : undefined"
                    @click="tab = item.value"
                >
                    <component
                        :is="item.icon"
                        class="size-5"
                        aria-hidden="true"
                    />
                    {{ item.label }}
                    <span
                        v-if="item.value === 'messages' && unread"
                        class="absolute top-1.5 left-1/2 ml-2 size-2.5 rounded-full bg-red-600"
                        aria-hidden="true"
                    />
                </button>
            </nav>
        </section>
    </Transition>

    <button
        ref="launcher"
        type="button"
        class="fixed right-4 bottom-5 z-50 flex size-14 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-lg ring-4 ring-background/60 transition outline-none hover:scale-105 focus-visible:ring-ring/50 motion-reduce:transition-none sm:right-6"
        :aria-label="
            isOpen
                ? 'Close the chat'
                : unread
                  ? `Open the chat, ${unread} new`
                  : 'Open the chat'
        "
        :aria-expanded="isOpen"
        aria-controls="chat-panel"
        @click="isOpen ? close() : (isOpen = true)"
    >
        <X v-if="isOpen" class="size-6" aria-hidden="true" />
        <MessageCircle v-else class="size-6" aria-hidden="true" />
        <span
            v-if="!isOpen && unread"
            class="absolute -top-1 -right-1 flex h-6 min-w-6 items-center justify-center rounded-full bg-red-600 px-1.5 text-xs font-bold text-white"
            aria-hidden="true"
            >{{ unread }}</span
        >
        <span
            v-else-if="!isOpen && online"
            class="absolute right-0.5 bottom-0.5 size-3.5 rounded-full border-2 border-background bg-success"
            aria-hidden="true"
        />
    </button>
</template>
