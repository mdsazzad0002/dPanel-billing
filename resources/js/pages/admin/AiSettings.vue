<script setup lang="ts">
import { Form, Head, useForm } from '@inertiajs/vue3';
import { Bot, CircleCheck } from '@lucide/vue';
import { computed, watch } from 'vue';
import FormSection from '@/components/admin/FormSection.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit, test, update } from '@/routes/admin/ai-settings';

const props = defineProps<{
    settings: {
        /** Empty when there is no gateway. */
        ai_provider: '' | 'claude' | 'openai';
        ai_model: string;
        ai_base_url: string;
        ai_chat: 'always' | 'away' | 'off';
        ai_daily_limit: string;
        ai_notes: string;
    };
    claude_models: Record<string, string>;
    answers_today: number;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Settings', href: edit() }] },
});

const form = useForm({ ...props.settings, ai_key: '' });
const isSaved = computed(() => Boolean(props.settings.ai_provider));
const isClaude = computed(() => form.ai_provider === 'claude');
const isOpenAi = computed(() => form.ai_provider === 'openai');
const keepsKey = computed(
    () =>
        isSaved.value &&
        form.ai_provider === props.settings.ai_provider &&
        (form.ai_provider !== 'openai' ||
            form.ai_base_url === props.settings.ai_base_url),
);

// The models of one service mean nothing to the other.
watch(
    () => form.ai_provider,
    (provider) => {
        form.ai_model =
            provider === props.settings.ai_provider
                ? props.settings.ai_model
                : provider === 'claude'
                  ? Object.keys(props.claude_models)[0]
                  : '';
    },
);

const submit = () =>
    form.submit(update(), {
        preserveScroll: true,
        onSuccess: () => form.reset('ai_key'),
    });
// Not in the template: the type check stumbles over an address there.
const openAiUrl = 'https://api.openai.com/v1';
const control =
    'h-9 w-full rounded-lg border border-input bg-card px-3 text-sm shadow-xs dark:bg-input/30';
const choices = [
    {
        value: 'always',
        label: 'Always',
        text: 'It answers at once, until one of you writes in the chat.',
    },
    {
        value: 'away',
        label: 'When nobody is there',
        text: 'Only while no one of you has the page Live chat open.',
    },
    { value: 'off', label: 'Never', text: 'You answer every chat yourself.' },
];
</script>

<template>
    <Head title="AI assistant" />

    <div class="space-y-6">
        <div
            class="flex flex-wrap items-center gap-4 rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-5"
            role="status"
        >
            <component
                :is="isSaved ? CircleCheck : Bot"
                class="size-5 shrink-0"
                :class="isSaved ? 'text-emerald-600' : 'text-muted-foreground'"
                aria-hidden="true"
            />
            <p class="min-w-0 flex-1">
                <template v-if="isSaved"
                    ><span class="font-medium">A gateway is set up.</span>
                    {{ answers_today }} of {{ settings.ai_daily_limit }} answers
                    used today.</template
                >
                <template v-else
                    ><span class="font-medium">No gateway yet.</span> Add one
                    below and the AI answers in the live chat.</template
                >
            </p>
            <Form
                v-if="isSaved"
                v-bind="test.form()"
                :options="{ preserveScroll: true }"
                v-slot="{ processing }"
            >
                <Button
                    type="submit"
                    variant="outline"
                    size="sm"
                    :disabled="processing"
                    >{{ processing ? 'Asking the AI…' : 'Test it' }}</Button
                >
            </Form>
        </div>

        <form class="space-y-6" @submit.prevent="submit">
            <FormSection
                title="Gateway"
                description="The service that thinks. You pay it for every answer. What is written in the chat goes to it; names, emails and IP addresses do not."
            >
                <div class="grid gap-2">
                    <Label for="ai_provider">Service</Label>
                    <select
                        id="ai_provider"
                        v-model="form.ai_provider"
                        :class="control"
                    >
                        <option value="">None</option>
                        <option value="claude">Claude (Anthropic)</option>
                        <option value="openai">
                            OpenAI, or another with the same API
                        </option>
                    </select>
                    <InputError :message="form.errors.ai_provider" />
                </div>
                <template v-if="isClaude || isOpenAi">
                    <div v-if="isOpenAi" class="grid gap-2">
                        <Label for="ai_base_url">Address of the API</Label>
                        <Input
                            id="ai_base_url"
                            v-model="form.ai_base_url"
                            type="url"
                            required
                            :placeholder="openAiUrl"
                        />
                        <p class="text-sm text-muted-foreground">
                            Without /chat/completions at the end.
                        </p>
                        <InputError :message="form.errors.ai_base_url" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="ai_key">API key</Label>
                        <PasswordInput
                            id="ai_key"
                            v-model="form.ai_key"
                            name="ai_key"
                            autocomplete="off"
                            :required="!keepsKey"
                            :placeholder="
                                keepsKey ? 'Saved. Empty keeps it.' : ''
                            "
                        />
                        <InputError :message="form.errors.ai_key" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="ai_model">Model</Label>
                        <select
                            v-if="isClaude"
                            id="ai_model"
                            v-model="form.ai_model"
                            :class="control"
                        >
                            <option
                                v-for="(name, id) in claude_models"
                                :key="id"
                                :value="id"
                            >
                                {{ name }}
                            </option>
                        </select>
                        <Input
                            v-else
                            id="ai_model"
                            v-model="form.ai_model"
                            required
                            maxlength="100"
                            placeholder="As the service calls it"
                        />
                        <InputError :message="form.errors.ai_model" />
                    </div>
                </template>
            </FormSection>

            <FormSection
                title="Live chat"
                description="The AI says that it is one. It calls a person for anything about an account, a payment or a problem, and when it does not know."
            >
                <fieldset class="grid gap-3">
                    <legend class="mb-2 text-sm font-medium">
                        The AI answers
                    </legend>
                    <label
                        v-for="choice in choices"
                        :key="choice.value"
                        class="flex cursor-pointer gap-3 rounded-xl border p-3.5 text-sm has-checked:border-primary has-checked:bg-primary/5"
                    >
                        <input
                            v-model="form.ai_chat"
                            type="radio"
                            name="ai_chat"
                            :value="choice.value"
                            class="mt-0.5 size-4 accent-primary"
                        />
                        <span
                            ><span class="block font-medium">{{
                                choice.label
                            }}</span>
                            <span class="text-muted-foreground">{{
                                choice.text
                            }}</span></span
                        >
                    </label>
                    <InputError :message="form.errors.ai_chat" />
                </fieldset>
                <div class="grid gap-2">
                    <Label for="ai_daily_limit">Most answers in a day</Label>
                    <Input
                        id="ai_daily_limit"
                        v-model="form.ai_daily_limit"
                        type="number"
                        min="1"
                        max="10000"
                        required
                        class="w-28 tabular-nums"
                    />
                    <p class="text-sm text-muted-foreground">
                        So that nobody can run up your bill. After that you get
                        the chats as without AI.
                    </p>
                    <InputError :message="form.errors.ai_daily_limit" />
                </div>
                <div class="grid gap-2">
                    <Label for="ai_notes">What it has to know (optional)</Label>
                    <textarea
                        id="ai_notes"
                        v-model="form.ai_notes"
                        rows="8"
                        maxlength="10000"
                        class="w-full rounded-lg border border-input bg-card px-3 py-2 text-sm shadow-xs dark:bg-input/30"
                        placeholder="Opening hours, refunds, free SSL, how to move a website to you…"
                    ></textarea>
                    <p class="text-sm text-muted-foreground">
                        It already knows your public plans, domain prices, ways
                        to pay and support contact. Write nothing secret:
                        visitors can get it to repeat this.
                    </p>
                    <InputError :message="form.errors.ai_notes" />
                </div>
            </FormSection>
            <div class="flex justify-end">
                <Button :disabled="form.processing">Save</Button>
            </div>
        </form>
    </div>
</template>
