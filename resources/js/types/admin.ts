import type { Role } from '@/types/auth';

export type AdminUser = {
    id: number;
    name: string;
    email: string;
    role: Role;
    createdAt: string | null;
    isCurrentUser: boolean;
};

export type PendingInvite = {
    id: number;
    role: Role;
    expiresAt: string;
    createdAt: string | null;
};
