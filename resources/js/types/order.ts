import type { InvoiceRow } from '@/types/billing';

export type OrderStage =
    | 'unpaid'
    | 'working'
    | 'problem'
    | 'done'
    | 'cancelled';

export type OrderRow = {
    id: number;
    currency: string;
    total: number;
    /** A customer never sees `problem`. */
    stage: OrderStage;
    created_at: string;
    /** What was ordered: plans and domain names. */
    titles: string[];
    invoice_id: number | null;
};

export type OrderLine = {
    key: string;
    type: 'service' | 'domain';
    title: string;
    what: string;
    /** Without tax and discount. */
    amount: number;
    /** The hosting or the domain; null until the order is paid. */
    target_id: number | null;
    is_done: boolean;
    done_at: string | null;
    /** Only for the staff. */
    error: string | null;
};

export type OrderInvoice = InvoiceRow & { balance: number };
