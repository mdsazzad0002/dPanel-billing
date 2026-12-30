<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Pencil } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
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
import { update } from '@/routes/admin/services';

/** Our record of a service, for when it was moved by hand or something in it is wrong. */
const props = defineProps<{
    service: {
        id: number;
        status: string;
        currency: string;
        package_slug: string;
        external_id: string;
        panel_user_id: number | null;
        next_due_at: string | null;
    };
    amount: string;
    email: string;
    server: { id: number; name: string } | null;
    servers: { id: number; name: string; type: 'dpanel' | 'proxmox' }[];
    vps: { vm_id: number | null; ip_address: string | null } | null;
}>();

const isOpen = ref(false);
const serverId = ref<number | ''>(props.server?.id ?? '');
const accountId = ref('');
const address = ref('');
const vmId = ref('');
const text = (value: string | number | null | undefined) =>
    value === null || value === undefined ? '' : String(value);

watch(isOpen, (open) => {
    if (open) {
        serverId.value = props.server?.id ?? '';
    }
});
const isMoved = computed(() => serverId.value !== (props.server?.id ?? ''));
// The numbers of the old server mean nothing on the new one.
watch(
    [isOpen, isMoved],
    () => {
        accountId.value = isMoved.value
            ? ''
            : text(props.service.panel_user_id);
        address.value = isMoved.value ? '' : text(props.vps?.ip_address);
        vmId.value = isMoved.value ? '' : text(props.vps?.vm_id);
    },
    { immediate: true },
);

const statuses = computed(() => {
    const known = ['active', 'suspended', 'terminated'];

    return known.includes(props.service.status)
        ? known
        : [props.service.status, ...known];
});
const control =
    'h-9 w-full rounded-lg border border-input bg-card px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-4 focus-visible:ring-ring/20 dark:bg-input/30';
</script>

<template>
    <Button type="button" variant="outline" @click="isOpen = true">
        <Pencil aria-hidden="true" />
        Edit
    </Button>
    <Dialog v-model:open="isOpen">
        <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-xl">
            <DialogTitle>Edit this hosting</DialogTitle>
            <DialogDescription>
                For hosting you moved yourself, or details that are wrong. Only
                billing changes: nothing is copied, stopped or deleted on a
                server, and the customer gets no email.
            </DialogDescription>
            <Form
                v-bind="update.form(service.id)"
                class="space-y-5"
                v-slot="{ errors, processing }"
                @success="isOpen = false"
            >
                <div class="grid gap-2">
                    <Label for="edit-server">Server it is on now</Label>
                    <select
                        id="edit-server"
                        v-model="serverId"
                        name="server_id"
                        required
                        :class="control"
                    >
                        <option value="" disabled>Choose a server</option>
                        <option
                            v-for="item in servers"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.name }}
                        </option>
                    </select>
                    <InputError :message="errors.server_id" />
                </div>
                <Label
                    v-if="!vps"
                    class="flex items-start gap-2 leading-normal"
                    for="edit-connect"
                >
                    <Checkbox
                        id="edit-connect"
                        :key="String(isMoved)"
                        name="connect"
                        value="1"
                        :default-value="isMoved"
                        class="mt-0.5"
                    />
                    <span
                        >Connect the account of {{ email || 'the customer' }} on
                        this server. Then logging in, suspending and the rest
                        work there.</span
                    >
                </Label>
                <div class="grid gap-5 sm:grid-cols-2">
                    <template v-if="vps">
                        <div class="grid content-start gap-2">
                            <Label for="edit-vm">VM ID</Label>
                            <Input
                                id="edit-vm"
                                v-model="vmId"
                                name="vm_id"
                                type="number"
                                min="1"
                            />
                            <InputError :message="errors.vm_id" />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="edit-ip">IP address</Label>
                            <Input
                                id="edit-ip"
                                v-model="address"
                                name="ip_address"
                                maxlength="45"
                            />
                            <p class="text-xs text-muted-foreground">
                                A free one from the pool of the server.
                            </p>
                            <InputError :message="errors.ip_address" />
                        </div>
                    </template>
                    <div v-else class="grid content-start gap-2">
                        <Label for="edit-user">dPanel user ID</Label>
                        <Input
                            id="edit-user"
                            v-model="accountId"
                            name="panel_user_id"
                            type="number"
                            min="1"
                        />
                        <p class="text-xs text-muted-foreground">
                            Filled in by itself when you connect.
                        </p>
                        <InputError :message="errors.panel_user_id" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="edit-external">External ID</Label>
                        <Input
                            id="edit-external"
                            name="external_id"
                            :default-value="service.external_id"
                            maxlength="100"
                            required
                        />
                        <InputError :message="errors.external_id" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="edit-package">Package</Label>
                        <Input
                            id="edit-package"
                            name="package_slug"
                            :default-value="service.package_slug"
                            maxlength="100"
                            required
                        />
                        <InputError :message="errors.package_slug" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="edit-status">Status</Label>
                        <select
                            id="edit-status"
                            name="status"
                            :class="control"
                            :value="service.status"
                        >
                            <option
                                v-for="item in statuses"
                                :key="item"
                                :value="item"
                            >
                                {{ item[0].toUpperCase() + item.slice(1) }}
                            </option>
                        </select>
                        <InputError :message="errors.status" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="edit-amount"
                            >Price without tax ({{ service.currency }})</Label
                        >
                        <Input
                            id="edit-amount"
                            name="amount"
                            inputmode="decimal"
                            :default-value="amount"
                            required
                        />
                        <InputError :message="errors.amount" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="edit-due">Next due</Label>
                        <Input
                            id="edit-due"
                            name="next_due_at"
                            type="date"
                            :default-value="
                                service.next_due_at?.slice(0, 10) ?? ''
                            "
                        />
                        <InputError :message="errors.next_due_at" />
                    </div>
                </div>
                <InputError role="alert" :message="errors.service" />
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Save
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
