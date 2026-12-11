export type UserRole = 'sales' | 'mpc' | 'admin';

/**
 * Pengguna yang login (tabel user). `id` = user.ID sebagai teks, dipakai sebagai
 * pemilik data IndexedDB; `username` = user.SW. Kata sandi tidak pernah dikirim.
 */
export type User = {
    id: string;
    name: string;
    username: string;
    role: UserRole | null;
    role_label: string | null;
};

export type Abilities = {
    create_orders: boolean;
    manage_all_orders: boolean;
    view_recap: boolean;
    admin: boolean;
};

export type Auth = {
    user: User;
    can: Abilities;
};
