import { ref } from 'vue';

export type AuthTab = 'login' | 'register';

/** Which form is open over the page; null when none is. */
export const authTab = ref<AuthTab | null>(null);
