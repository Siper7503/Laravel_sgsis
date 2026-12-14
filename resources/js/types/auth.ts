export type User = {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type UserRole = 'superadmin' | 'admin' | 'agent' | 'usager';

export const userRoleLabels: Record<UserRole, string> = {
    superadmin: 'Superadmin',
    admin: 'Admin',
    agent: 'Agent',
    usager: 'Usager',
};

export type Auth = {
    user: User;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
