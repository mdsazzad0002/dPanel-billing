<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import { ref, useId } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

/** Deletes something that was added by mistake. What it says goes in the slot. */
defineProps<{
    title: string;
    form: { action: string; method: 'post' | 'get' };
    label?: string;
    /** Ask whether its invoices go too. */
    invoices?: boolean;
}>();

const isOpen = ref(false);
const id = useId();
</script>

<template>
    <Button
        type="button"
        variant="outline"
        class="text-destructive hover:text-destructive dark:text-red-400"
        @click="isOpen = true"
    >
        <Trash2 aria-hidden="true" />
        {{ label ?? 'Delete' }}
    </Button>
    <Dialog v-model:open="isOpen">
        <DialogContent>
            <DialogTitle class="wrap-anywhere">{{ title }}</DialogTitle>
            <DialogDescription><slot /></DialogDescription>
            <Form
                v-bind="form"
                class="space-y-5"
                v-slot="{ errors, processing }"
                @success="isOpen = false"
            >
                <Label
                    v-if="invoices"
                    class="flex items-start gap-2 leading-normal"
                    :for="`${id}-invoices`"
                >
                    <Checkbox
                        :id="`${id}-invoices`"
                        name="with_invoices"
                        value="1"
                        class="mt-0.5"
                    />
                    Also delete its invoices and their payments. Otherwise paid
                    invoices stay and unpaid ones are cancelled.
                </Label>
                <div class="grid gap-2">
                    <Label :for="`${id}-confirm`"
                        >Type DELETE to confirm. This cannot be undone.</Label
                    >
                    <Input
                        :id="`${id}-confirm`"
                        name="confirm"
                        autocomplete="off"
                        required
                    />
                    <InputError
                        role="alert"
                        :message="
                            errors.confirm ?? errors.service ?? errors.domain
                        "
                    />
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        Delete
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
