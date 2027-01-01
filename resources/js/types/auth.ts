export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    /** The next email, until the link sent to it is opened. */
    pending_email: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    /** What the user may do, from config/access.php. Superadmins also have "superadmin". */
    can: string[];
};

export type Tenancy = {
    current: { id: number; name: string } | null;
    /** The other tenants of the user. Empty for a superadmin, who uses the list of tenants. */
    others: { id: number; name: string }[];
};

export type Tenant = {
    id: number;
    name: string;
    isSuspended: boolean;
    members: number;
    hasAdmin: boolean;
    invitedAdmin: string | null;
};

export type Member = {
    id: number;
    name: string;
    email: string;
    isVerified: boolean;
    role: string;
    isYou: boolean;
    canManage: boolean;
};

export type Invitation = {
    id: number;
    email: string;
    role: string;
    invitedBy: string | null;
    hasExpired: boolean;
    canManage: boolean;
};

export type Superadmins = {
    users: Pick<Member, 'id' | 'name' | 'email' | 'isYou'>[];
    invitations: Invitation[];
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
    destroy_url: string;
};

export type PasskeyRoutes = {
    options: string;
    submit: string;
};

export type SocialProvider = {
    name: string;
    label: string;
    url: string;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
