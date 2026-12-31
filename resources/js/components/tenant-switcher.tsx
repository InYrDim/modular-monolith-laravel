import { Link, usePage } from '@inertiajs/react';
import { Building2, ChevronsUpDown, LogOut } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { cn } from '@/lib/utils';
import { enter, leave } from '@/routes/tenants';

/**
 * Shows the current tenant, with a menu for those who can go to another one.
 */
export function TenantSwitcher({ className }: { className?: string }) {
    const { auth, tenancy } = usePage().props;
    const cleanup = useMobileNavigation();

    if (!tenancy?.current) {
        return null;
    }

    const { current, others } = tenancy;
    const isVisiting = auth.can.includes('superadmin');

    if (!isVisiting && others.length === 0) {
        return (
            <div
                title={current.name}
                className={cn(
                    'flex h-9 items-center gap-2 px-2 text-sm',
                    className,
                )}
            >
                <Building2 className="size-4 shrink-0" />
                <span className="truncate group-data-[collapsible=icon]:hidden">
                    {current.name}
                </span>
            </div>
        );
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="outline"
                    className={cn('min-w-0 gap-2 px-2', className)}
                    aria-label={`Current tenant: ${current.name}`}
                    title={current.name}
                    data-test="tenant-switcher"
                >
                    <Building2 className="size-4 shrink-0" />
                    <span className="truncate group-data-[collapsible=icon]:hidden">
                        {current.name}
                    </span>
                    <ChevronsUpDown className="ml-auto size-4 shrink-0 group-data-[collapsible=icon]:hidden" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="start"
                className="w-(--radix-dropdown-menu-trigger-width) min-w-56"
            >
                {isVisiting ? (
                    <DropdownMenuItem asChild>
                        <Link
                            href={leave()}
                            as="button"
                            className="w-full cursor-pointer"
                            onClick={cleanup}
                        >
                            <LogOut className="mr-2" />
                            Leave {current.name}
                        </Link>
                    </DropdownMenuItem>
                ) : (
                    <>
                        <DropdownMenuLabel className="text-xs text-muted-foreground">
                            Switch to
                        </DropdownMenuLabel>
                        {others.map((tenant) => (
                            <DropdownMenuItem key={tenant.id} asChild>
                                <Link
                                    href={enter(tenant.id)}
                                    as="button"
                                    className="w-full cursor-pointer"
                                    onClick={cleanup}
                                >
                                    <Building2 className="mr-2" />
                                    <span className="truncate">
                                        {tenant.name}
                                    </span>
                                </Link>
                            </DropdownMenuItem>
                        ))}
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
