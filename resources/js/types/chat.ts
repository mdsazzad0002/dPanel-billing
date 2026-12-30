import type { TicketStatus } from '@/types/ticket';

export type ChatMessage = {
    id: number;
    is_staff: boolean;
    message: string;
    /** The name of who answered; null for the customer. */
    by: string | null;
    created_at: string;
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
};
