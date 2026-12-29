import { usePage } from '@inertiajs/react';
import { LayoutGrid, Users } from 'lucide-react';
import { dashboard } from '@/routes';
import { index as users } from '@/routes/users';
import type { NavItem } from '@/types';

/**
 * The main menu. An item with a permission is hidden from users who lack it;
 * the server still checks the permission on the page itself.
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

export function useMainNav(): NavItem[] {
    const { can } = usePage().props.auth;

    return items.filter(
        ({ permission }) =>
            permission === undefined || can.includes(permission),
    );
}
