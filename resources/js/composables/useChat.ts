import { usePage } from '@inertiajs/vue3';
import { useIntervalFn } from '@vueuse/core';
import type { Channel } from 'pusher-js';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { Ref } from 'vue';
import { isLive, openSocket, xsrfToken } from '@/lib/socket';
import { show, store } from '@/routes/chat';
import type { ChatAnswer, ChatChange, ChatMessage } from '@/types/chat';

// Only to know whether there is something to load, and what was read.
const STARTED = 'chat.started';
const SEEN = 'chat.seen';

type Fields = Record<'message' | 'name' | 'email', string>;

/** The AI gives up earlier. */
const AI_SECONDS = 60;

/** The own conversation of a visitor or customer. */
export function useChat(isReading: Ref<boolean>, isOpen: Ref<boolean>) {
    const page = usePage();
    const messages = ref<ChatMessage[]>([]);
    const chat = ref<ChatAnswer['chat']>(null);
    const online = ref(page.props.live_chat.online);
    const isLoaded = ref(false);
    const isSending = ref(false);
    const isAiWriting = ref(false);
    let aiTimer: ReturnType<typeof setTimeout> | undefined;
    const errors = ref<Partial<Fields>>({});
    const seen = ref(0);
    let channel: Channel | undefined;

    const lastId = () => messages.value.at(-1)?.id ?? 0;
    const unread = computed(
        () =>
            messages.value.filter(
                (item) => item.is_staff && item.id > seen.value,
            ).length,
    );

    /** The same message can come over the socket and with an answer. */
    function add(items: ChatMessage[]): void {
        const known = new Set(messages.value.map((item) => item.id));
        const fresh = items.filter((item) => !known.has(item.id));

        if (fresh.length) {
            messages.value = [...messages.value, ...fresh].sort(
                (a, b) => a.id - b.id,
            );

            if (fresh.some((item) => item.is_staff)) {
                isAiWriting.value = false;
            }
        }
    }

    async function take(answer: ChatAnswer): Promise<void> {
        online.value = answer.online;

        if (answer.chat?.id !== chat.value?.id) {
            messages.value = [];
        }

        chat.value = answer.chat;
        add(answer.messages);
        isLoaded.value = true;

        if (answer.chat) {
            localStorage.setItem(STARTED, '1');
            await listen(answer.chat.channel);
        }
    }

    async function listen(name: string): Promise<void> {
        const config = page.props.live_chat.socket;

        if (!config || channel?.name === `chat.${name}`) {
            return;
        }

        const socket = await openSocket(config);
        channel?.unbind_all();
        channel = socket.subscribe(`chat.${name}`);
        channel.bind('chat.changed', (change: ChatChange) => {
            if (chat.value) {
                chat.value.status = change.status;
            }

            if (change.message) {
                add([change.message]);
            }
        });
    }

    async function load(): Promise<void> {
        try {
            const response = await fetch(
                show.url({ query: { after: lastId() } }),
                { headers: { Accept: 'application/json' } },
            );

            if (response.ok) {
                await take((await response.json()) as ChatAnswer);
            }
        } catch {
            // Offline; the next try comes by itself.
        }
    }

    /** True when it arrived. */
    async function send(fields: Fields): Promise<boolean> {
        isSending.value = true;
        errors.value = {};

        try {
            const response = await fetch(store.url(), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                body: JSON.stringify({
                    ...fields,
                    after: lastId(),
                    referrer: document.referrer,
                }),
            });

            if (response.ok) {
                const answer = (await response.json()) as ChatAnswer;
                await take(answer);
                isAiWriting.value =
                    answer.is_ai_writing && !messages.value.at(-1)?.is_staff;
                clearTimeout(aiTimer);
                aiTimer = setTimeout(
                    () => (isAiWriting.value = false),
                    AI_SECONDS * 1000,
                );

                return true;
            }

            if (response.status === 422) {
                const body = (await response.json()) as {
                    errors: Record<string, string[]>;
                };
                errors.value = Object.fromEntries(
                    Object.entries(body.errors).map(([key, text]) => [
                        key,
                        text[0],
                    ]),
                );
            } else if (response.status === 429) {
                errors.value.message =
                    'That was fast. Wait a minute and send it again.';
            } else if (response.status === 419) {
                errors.value.message =
                    'This page is too old. Reload it and send it again.';
            } else {
                errors.value.message = 'It was not sent. Try again.';
            }
        } catch {
            errors.value.message = 'No connection. Try again.';
        } finally {
            isSending.value = false;
        }

        return false;
    }

    // Without a socket: often while they look at it, now and then when it is closed.
    let ticks = 0;
    useIntervalFn(() => {
        ticks++;

        if (
            chat.value &&
            !isLive.value &&
            !document.hidden &&
            (isOpen.value || ticks % 6 === 0)
        ) {
            void load();
        }
    }, 4000);

    // What was said while the connection was away.
    watch(isLive, (value) => {
        if (value && chat.value) {
            void load();
        }
    });
    watch(isOpen, (value) => {
        if (value) {
            void load();
        }
    });
    watch([isReading, messages], () => {
        if (isReading.value && lastId() > seen.value) {
            seen.value = lastId();
            localStorage.setItem(SEEN, String(seen.value));
        }
    });

    onMounted(() => {
        seen.value = Number(localStorage.getItem(SEEN)) || 0;

        if (localStorage.getItem(STARTED)) {
            void load();
        }
    });
    onBeforeUnmount(() => {
        clearTimeout(aiTimer);
        channel?.unbind_all();
        channel?.unsubscribe();
    });

    return {
        chat,
        messages,
        online,
        unread,
        isLoaded,
        isSending,
        isAiWriting,
        errors,
        send,
    };
}
