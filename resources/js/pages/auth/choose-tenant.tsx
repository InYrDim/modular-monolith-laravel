import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import TextLink from '@/components/text-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import { enter } from '@/routes/tenants';

type Props = {
    tenants: { id: number; name: string; isSuspended: boolean }[];
};

export default function ChooseTenant({ tenants }: Props) {
    return (
        <>
            <Head title="Choose where to work" />

            <ul className="space-y-2">
                {tenants.map((tenant) => (
                    <li key={tenant.id}>
                        {tenant.isSuspended ? (
                            <div className="flex min-h-11 items-center justify-between gap-4 rounded-md border px-3 text-sm text-muted-foreground">
                                <span className="truncate">{tenant.name}</span>
                                <Badge variant="outline">Suspended</Badge>
                            </div>
                        ) : (
                            <Button
                                asChild
                                variant="outline"
                                className="h-11 w-full justify-between"
                            >
                                <Link href={enter(tenant.id)} as="button">
                                    <span className="truncate">
                                        {tenant.name}
                                    </span>
                                    <ChevronRight />
                                </Link>
                            </Button>
                        )}
                    </li>
                ))}
            </ul>

            <div className="mt-6 flex justify-center gap-6 text-sm">
                <TextLink href={edit()}>Account settings</TextLink>
                <TextLink href={logout()}>Log out</TextLink>
            </div>
        </>
    );
}

ChooseTenant.layout = {
    title: 'Where do you want to work?',
    description: 'You have access to more than one place',
};
