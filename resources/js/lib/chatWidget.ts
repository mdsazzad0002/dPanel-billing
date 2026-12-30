import { ref } from 'vue';

export type ChatTab = 'home' | 'messages' | 'help';

export const isChatOpen = ref(false);
export const chatTab = ref<ChatTab>('home');

/** For the chat buttons elsewhere on the page. */
export function openChat(tab: ChatTab = 'messages'): void {
    chatTab.value = tab;
    isChatOpen.value = true;
}
