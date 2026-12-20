export type ServiceStatus =
    | 'pending'
    | 'failed'
    | 'active'
    | 'suspended'
    | 'terminated';

export type ServiceRow = {
    id: number;
    plan_name: string;
    status: ServiceStatus;
    cycle: string;
    currency: string;
    /** Each cycle, without tax. */
    amount: number;
    next_due_at: string | null;
    created_at: string;
};

/** In the customer's own pages. */
export type CustomerServiceRow = Omit<ServiceRow, 'amount'> & {
    /** Null when their reseller did not say what it costs. */
    amount: number | null;
    /** The reseller they bought it from. */
    sold_by: string | null;
    /** The control panel can be opened now. */
    has_panel: boolean;
};

/** Hosting that a reseller pays for; `amount` is what they pay us. */
export type SoldServiceRow = ServiceRow & {
    resale_amount: number | null;
    customer: { id: number; name: string; email: string };
};

/** How to reach a virtual server. */
export type VpsDetails = {
    hostname: string | null;
    os: string | null;
    ip_address: string | null;
    username: string;
    /** Only while it is active. */
    root_password: string | null;
};

/** The live state from Proxmox. */
export type VpsState = {
    /** 'running', 'stopped' or another word of Proxmox. */
    status: string;
    uptime: number;
    cpu_percent: number;
    cpus: number;
    memory_used_mb: number;
    memory_total_mb: number;
    disk_total_gb: number;
    net_in_mb: number;
    net_out_mb: number;
};
