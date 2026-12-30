import type Pusher from 'pusher-js';
import { ref } from 'vue';
import type { ChatSocket } from '@/types/chat';

/** False also when this shop has no WebSocket server; then ask for news instead. */
export const isLive = ref(false);

let opening: Promise<Pusher> | undefined;

export function xsrfToken(): string {
    const value = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1];

    return value ? decodeURIComponent(value) : '';
}

/** One connection for the whole page, made when the first chat needs it. */
export function openSocket(config: ChatSocket): Promise<Pusher> {
    opening ??= import('pusher-js').then(({ default: Client }) => {
        const isSecure = location.protocol === 'https:';
        const port =
            config.port ?? (Number(location.port) || (isSecure ? 443 : 80));
        const socket = new Client(config.key, {
            cluster: '',
            wsHost: config.host ?? location.hostname,
            wsPort: port,
            wssPort: port,
            forceTLS: isSecure,
            enabledTransports: ['ws', 'wss'],
            disableStats: true,
            channelAuthorization: {
                endpoint: '/broadcasting/auth',
                transport: 'ajax',
                headersProvider: () => ({ 'X-XSRF-TOKEN': xsrfToken() }),
            },
        });
        socket.connection.bind(
            'state_change',
            ({ current }: { current: string }) => {
                isLive.value = current === 'connected';
            },
        );

        return socket;
    });

    return opening;
}
