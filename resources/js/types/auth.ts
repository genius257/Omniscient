export type Role = 'user' | 'admin';

export type User = {
    id: number;
    name: string;
    email: string;
    role: Role;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

/**
 * The shared `auth` prop. `user` is null when a guest browses (guest browsing).
 */
export type SharedAuth = {
    user: User | null;
    isAdmin: boolean;
};

/**
 * The `auth` prop on pages behind the `auth` middleware, where someone is always signed in.
 */
export type Auth = SharedAuth & {
    user: User;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
