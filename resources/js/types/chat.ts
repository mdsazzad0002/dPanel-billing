import type { TicketStatus } from '@/types/ticket';

export type ChatMessage = {
    id: number;
    /** The side that answers, also when it is the AI. */
    is_staff: boolean;
    is_ai: boolean;
    message: string;
    /** The name of who answered; null for the customer. */
    by: string | null;
    created_at: string;
};

/** Where somebody chats from; every part can be unknown. */
export type ChatVisitor = {
    ip: string | null;
    country: string | null;
    device: string | null;
    browser: string | null;
    platform: string | null;
    page: string | null;
    referrer: string | null;
};

export type ChatSocket = {
    key: string;
    host: string | null;
    port: number | null;
};

/** What the WebSocket server sends as `chat.changed`. */
export type ChatChange = {
    chat_id: number;
    status: TicketStatus;
    message: ChatMessage | null;
};

export type ChatAnswer = {
    chat: { id: number; channel: string; status: TicketStatus } | null;
    messages: ChatMessage[];
    online: boolean;
    /** Its answer comes in a few seconds. */
    is_ai_writing: boolean;
};
