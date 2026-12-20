<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { ExternalLink } from '@lucide/vue';
import { computed, ref } from 'vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import InputError from '@/components/InputError.vue';
import InvoiceStatusBadge from '@/components/InvoiceStatusBadge.vue';
import ServiceStatusBadge from '@/components/ServiceStatusBadge.vue';
import ServiceUsage from '@/components/ServiceUsage.vue';
import { Button } from '@/components/ui/button';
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
import { cycleLabels, formatDate, formatMoney } from '@/lib/format';
import { show as showInvoice } from '@/routes/invoices';
import { show as showCustomer } from '@/routes/reseller/customers';
import {
    index,
    login,
    price,
    restore,
    suspend,
    terminate,
    upgrade,
} from '@/routes/reseller/services';
import type { InvoiceRow } from '@/types/billing';
import type { SoldServiceRow } from '@/types/service';
import type { ServiceUsage as ServiceUsageData } from '@/types/usage';

const props = defineProps<{
    service: SoldServiceRow & {
        panel_email: string;
        suspend_reason: string | null;
        delete_after: string | null;
        /** As it is typed. */
        resale_input: string;
    };
    can: {
        login: boolean;
        suspend: boolean;
        restore: boolean;
        terminate: boolean;
    };
    usage?: ServiceUsageData | null;
    /** A renewal or an upgrade. */
    unpaid: InvoiceRow[];
    upgrades: {
        id: number;
        name: string;
        /** Each cycle, without tax. */
        amount: number;
        /** To pay now, with tax. */
        total: number;
    }[];
    invoices: InvoiceRow[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Sold hosting', href: index() }] },
});

const page = usePage();
const card = 'rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6';
const dialog = ref<'suspend' | 'terminate' | null>(null);
const close = () => (dialog.value = null);
const onOpenChange = (open: boolean) => {
    if (!open) {
        close();
    }
};

const details = computed(() => [
    {
        label: 'You pay, without tax',
        value: `${formatMoney(props.service.amount, props.service.currency)}, ${cycleLabels[props.service.cycle]}`,
    },
    { label: 'Ordered', value: formatDate(props.service.created_at) },
    ...(props.service.status === 'terminated'
        ? []
        : [
              {
                  label: 'Next due date',
                  value: formatDate(props.service.next_due_at),
              },
          ]),
    { label: 'Email in the control panel', value: props.service.panel_email },
]);
</script>

<template>
    <Head :title="`${service.plan_name}, ${service.customer.name}`" />

    <div
        class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8"
    >
        <PageHeader
            :title="service.plan_name"
            :description="`${service.customer.name}, ${service.customer.email}`"
        >
            <template #status
                ><ServiceStatusBadge :status="service.status" for-customer
            /></template>
            <Button variant="outline" as-child
                ><Link :href="showCustomer(service.customer.id)"
                    >Customer</Link
                ></Button
            >
            <Form
                v-if="can.login"
                v-bind="login.form(service.id)"
                v-slot="{ processing }"
            >
                <Button type="submit" :disabled="processing">
                    <Spinner v-if="processing" />
                    <ExternalLink v-else aria-hidden="true" />
                    Open control panel
                </Button>
            </Form>
            <Form
                v-if="can.restore"
                v-bind="restore.form(service.id)"
                v-slot="{ processing }"
            >
                <Button type="submit" :disabled="processing">
                    <Spinner v-if="processing" />
                    Open again
                </Button>
            </Form>
            <Button
                v-if="can.suspend"
                variant="outline"
                @click="dialog = 'suspend'"
                >Suspend</Button
            >
            <Button
                v-if="can.terminate"
                variant="outline"
                class="text-destructive hover:text-destructive dark:text-red-400"
                @click="dialog = 'terminate'"
                >Close</Button
            >
        </PageHeader>
        <InputError role="alert" :message="page.props.errors.service" />

        <p
            v-if="service.status === 'pending'"
            class="rounded-xl border border-sky-500/30 bg-sky-500/10 p-4 text-sm"
        >
            We are setting it up. {{ service.customer.name }} gets an email when
            it is ready.
        </p>
        <p
            v-else-if="service.status === 'suspended'"
            class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm wrap-anywhere"
        >
            Websites and mail are stopped. The data is kept.
            <template v-if="service.suspend_reason"
                >Reason: {{ service.suspend_reason }}</template
            >
        </p>
        <p
            v-else-if="service.status === 'terminated'"
            class="rounded-xl border bg-muted/40 p-4 text-sm"
        >
            This hosting is closed.
            <template
                v-if="
                    service.delete_after &&
                    new Date(service.delete_after) > new Date()
                "
                >We keep the data until {{ formatDate(service.delete_after) }}.
                Contact us before then if you want it back.</template
            >
        </p>

        <div
            v-for="invoice in unpaid"
            :key="invoice.id"
            class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm"
        >
            <p>
                Invoice {{ invoice.number }} of
                {{ formatMoney(invoice.total, invoice.currency) }} is not paid,
                due on {{ formatDate(invoice.due_at) }}.
            </p>
            <Button size="sm" as-child
                ><Link :href="showInvoice(invoice.id)"
                    >Pay invoice</Link
                ></Button
            >
        </div>

        <div class="grid items-start gap-6 lg:grid-cols-2">
            <section :class="card">
                <h2 class="mb-4 font-medium">Billing</h2>
                <dl class="space-y-3">
                    <div
                        v-for="item in details"
                        :key="item.label"
                        class="flex justify-between gap-6"
                    >
                        <dt class="text-muted-foreground">{{ item.label }}</dt>
                        <dd class="text-right wrap-anywhere tabular-nums">
                            {{ item.value }}
                        </dd>
                    </div>
                </dl>
            </section>
            <Form
                v-bind="price.form(service.id)"
                :class="[card, 'grid gap-2']"
                :options="{ preserveScroll: true }"
                v-slot="{ errors, processing }"
            >
                <Label for="resale"
                    >Your selling price in {{ service.currency }}</Label
                >
                <div class="flex gap-2">
                    <Input
                        id="resale"
                        name="resale"
                        inputmode="decimal"
                        autocomplete="off"
                        :default-value="service.resale_input"
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        :disabled="processing"
                        >Save</Button
                    >
                </div>
                <InputError :message="errors.resale" />
                <p class="text-muted-foreground">
                    {{ cycleLabels[service.cycle] }}. The customer sees this
                    price and pays it to you; we do not ask them for money.
                </p>
            </Form>
        </div>

        <ServiceUsage :usage="usage" />

        <section v-if="upgrades.length" :class="card">
            <h2 class="font-medium">Upgrade</h2>
            <p class="mt-1 text-muted-foreground">
                You pay the difference for the days left until
                {{ formatDate(service.next_due_at) }}. The plan changes when the
                invoice is paid.
            </p>
            <ul class="mt-3 divide-y">
                <li
                    v-for="option in upgrades"
                    :key="option.id"
                    class="flex flex-wrap items-center justify-between gap-3 py-3 last:pb-0"
                >
                    <span class="min-w-0"
                        ><span class="font-medium break-words">{{
                            option.name
                        }}</span>
                        <span class="block text-muted-foreground tabular-nums"
                            >{{ formatMoney(option.amount, service.currency) }},
                            {{ cycleLabels[service.cycle] }}</span
                        ></span
                    >
                    <Form
                        v-bind="upgrade.form(service.id)"
                        :transform="
                            () => ({ plan: option.id, total: option.total })
                        "
                        v-slot="{ processing }"
                    >
                        <Button
                            type="submit"
                            variant="outline"
                            size="sm"
                            :disabled="processing"
                            :aria-label="`Upgrade to ${option.name}`"
                            >Upgrade, pay
                            {{ formatMoney(option.total, service.currency) }}
                            now</Button
                        >
                    </Form>
                </li>
            </ul>
        </section>

        <section v-if="invoices.length" :class="card">
            <h2 class="mb-3 font-medium">Invoices</h2>
            <ul class="divide-y">
                <li v-for="invoice in invoices" :key="invoice.id">
                    <Link
                        :href="showInvoice(invoice.id)"
                        class="flex flex-wrap items-center justify-between gap-3 py-3 underline-offset-4 hover:underline"
                    >
                        <span
                            ><span class="font-medium">{{
                                invoice.number
                            }}</span>
                            <span class="ml-2 text-muted-foreground">{{
                                formatDate(invoice.created_at)
                            }}</span></span
                        >
                        <span class="flex items-center gap-3 tabular-nums"
                            ><InvoiceStatusBadge :invoice="invoice" />{{
                                formatMoney(invoice.total, invoice.currency)
                            }}</span
                        >
                    </Link>
                </li>
            </ul>
        </section>
    </div>

    <Dialog :open="dialog === 'suspend'" @update:open="onOpenChange">
        <DialogContent>
            <DialogTitle>Suspend this hosting?</DialogTitle>
            <DialogDescription>
                The websites and mail of {{ service.customer.name }} stop now.
                All data is kept, and you can open it again later. You still pay
                for it.
            </DialogDescription>
            <Form
                v-bind="suspend.form(service.id)"
                class="space-y-6"
                v-slot="{ errors, processing }"
                @success="close"
            >
                <div class="grid gap-2">
                    <Label for="reason">Reason (optional)</Label>
                    <Input id="reason" name="reason" maxlength="255" />
                    <p class="text-sm text-muted-foreground">
                        The customer sees this.
                    </p>
                    <InputError :message="errors.reason ?? errors.service" />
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
                        ><Spinner v-if="processing" /> Suspend</Button
                    >
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>

    <Dialog :open="dialog === 'terminate'" @update:open="onOpenChange">
        <DialogContent>
            <DialogTitle>Close this hosting?</DialogTitle>
            <DialogDescription>
                The websites and mail of {{ service.customer.name }} stop now,
                and it is not renewed. The data is deleted after 30 days. Only
                we can bring it back before then. The paid time is not given
                back.
            </DialogDescription>
            <Form
                v-bind="terminate.form(service.id)"
                class="space-y-6"
                v-slot="{ errors, processing }"
                @success="close"
            >
                <label class="flex items-start gap-3 text-sm">
                    <input
                        type="checkbox"
                        name="confirm"
                        value="1"
                        required
                        class="mt-0.5 size-4"
                    />
                    I want to close the hosting of {{ service.customer.name }}
                </label>
                <InputError :message="errors.confirm ?? errors.service" />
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
                        ><Spinner v-if="processing" /> Close hosting</Button
                    >
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
