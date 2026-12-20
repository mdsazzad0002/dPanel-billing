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
    /** Bought by a reseller for a customer. */
    is_resold: boolean;
    /** Bought for somebody else, who has it now. */
    is_gift: boolean;
    is_done: boolean;
    done_at: string | null;
    /** Only for the staff. */
    error: string | null;
};

export type OrderInvoice = InvoiceRow & { balance: number };

export type CartLine = { id: string; title: string; amount: number } & (
    | {
          type: 'hosting';
          cycle: string;
          /** Part of `amount`. */
          setup_fee: number;
          prices: { cycle: string; amount: number; setup_fee: number }[];
          /** Only for a VPS. */
          operating_systems: { key: string; name: string }[] | null;
          os: string | null;
          hostname: string | null;
      }
    | {
          type: 'domain';
          action: 'register' | 'transfer';
          years: number;
          max_years: number;
          renew_price: number;
      }
);

export type CartQuote = {
    subtotal: number;
    discount: number;
    tax_name: string | null;
    /** Hundredths of a percent. */
    tax_rate: number;
    tax: number;
    total: number;
};
