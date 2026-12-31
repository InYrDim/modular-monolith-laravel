import { usePage } from '@inertiajs/react';
import { Layers, LayoutGrid, Users } from 'lucide-react';
import { dashboard } from '@/routes';
import { index as tenants } from '@/routes/tenants';
import { index as users } from '@/routes/users';
import type { NavItem } from '@/types';

/**
 * The main menu of a tenant, or of the whole product when it has no tenants. An
 * item with a permission is hidden from users who lack it; the server still checks
 * the permission on the page itself.
 */
const items: (NavItem & { permission?: string })[] = [
    { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
    {
        title: 'Users',
        href: users(),
        icon: Users,
        permission: 'users.view',
    },
];

const tenantsItem: NavItem = {
    title: 'Tenants',
    href: tenants(),
    icon: Layers,
};

export function useMainNav(): NavItem[] {
    const {
        auth: { can },
        tenancy,
    } = usePage().props;

    const visibleItems = items.filter(
        ({ permission }) =>
            permission === undefined || can.includes(permission),
    );

    if (tenancy === null) {
        return visibleItems;
    }

    return [
        ...(can.includes('superadmin') ? [tenantsItem] : []),
        ...(tenancy.current === null ? [] : visibleItems),
    ];
}
