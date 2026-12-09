export type UserRole = 'sales' | 'mpc' | 'admin';

export type User = {
    ulid: string;
    name: string;
    username: string;
    email: string | null;
    avatar?: string | null;
    role: UserRole;
    role_label: string;
    employee_id: number | null;
    two_factor_enabled: boolean;
    requires_two_factor: boolean;
};

export type Abilities = {
    create_orders: boolean;
    manage_all_orders: boolean;
    approve_orders: boolean;
    admin: boolean;
};

export type Auth = {
    user: User;
    can: Abilities;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
