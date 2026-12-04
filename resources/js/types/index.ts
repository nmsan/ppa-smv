import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    roles: string[];
    /** Whether this person works in the admin portal. Members and applicants use My account instead. */
    adminPortal: boolean;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    flash: { success: string | null };
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string | null;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}

/** An account as shown on the Roles page. */
export interface Account {
    id: number;
    name: string;
    email: string;
}

/** An office on the Roles page. Roles come from migrations and seeders, never from the page. */
export interface Office {
    name: string;
    label: string;
    /** Why holders cannot be changed here (e.g. event admins), or null. */
    appointedElsewhere: string | null;
    holders: Account[];
}
