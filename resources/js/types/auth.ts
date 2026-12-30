export type User = {
    id: number;
    name: string;
    email: string;
    role: 'admin' | 'staff' | 'client';
    /** The picture from Dengrweb Accounts. */
    avatar?: string | null;
    email_verified_at: string | null;
    phone: string | null;
    phone_verified_at: string | null;
    /* @chisel-2fa */
    two_factor_enabled?: boolean;
    /* @end-chisel-2fa */
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

/** What Dengrweb Accounts said about someone at the last login. */
export type DengrwebDetails = {
    avatar: string | null;
    phone: string | null;
    gender: 'female' | 'male' | 'non_binary' | 'prefer_not_to_say' | null;
};

export type SocialProvider = {
    key: 'dengrweb' | 'google' | 'facebook';
    label: string;
};

/** For the form over the store pages. */
export type LoginOptions = {
    providers: SocialProvider[];
    can_reset_password: boolean;
    can_use_link: boolean;
    password_rules: string;
};

export type Auth = {
    user: User;
    /** An administrator looks at the account of this customer. */
    is_impersonated: boolean;
};

/* @chisel-2fa */
export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
/* @end-chisel-2fa */
