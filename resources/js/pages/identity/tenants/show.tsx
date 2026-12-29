import { Form, Head, Link, router } from '@inertiajs/react';
import ConfirmButton from '@/components/confirm-button';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PageLinks from '@/components/page-links';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { describeTenant } from '@/lib/tenants';
import { enter, index, show, update } from '@/routes/tenants';
import type { Tenant } from '@/types/auth';
import type { Paginated } from '@/types/ui';

type Entry = {
    id: number;
    name: string | null;
    email: string;
    enteredAt: string;
};

type Props = {
    tenant: Tenant;
    entries: Paginated<Entry>;
};

export default function ShowTenant({ tenant, entries }: Props) {
    return (
        <>
            <Head title={tenant.name} />

            <div className="mx-auto w-full max-w-4xl space-y-10 p-4">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div className="min-w-0">
                        <h1 className="flex flex-wrap items-center gap-2 text-xl font-semibold tracking-tight break-words">
                            {tenant.name}
                            {tenant.isSuspended && (
                                <Badge variant="outline">Suspended</Badge>
                            )}
                        </h1>
                        <p className="text-sm break-words text-muted-foreground">
                            {describeTenant(tenant)}
                        </p>
                    </div>

                    <Button asChild>
                        <Link href={enter(tenant.id)} as="button">
                            Enter
                        </Link>
                    </Button>
                </header>

                <section className="space-y-6">
                    <Heading variant="small" title="Name" />
                    <RenameTenant key={tenant.name} tenant={tenant} />
                </section>

                <section className="flex flex-wrap items-center justify-between gap-4">
                    <Heading
                        variant="small"
                        title={tenant.isSuspended ? 'Suspended' : 'Suspend'}
                        description={
                            tenant.isSuspended
                                ? 'Its members have no access. Their data is still there.'
                                : 'Its members lose their access until you activate it again. Nothing is deleted.'
                        }
                    />
                    <SuspendTenant tenant={tenant} />
                </section>

                <section className="space-y-6">
                    <Heading
                        variant="small"
                        title="Entered by superadmins"
                        description={
                            entries.data.length === 0
                                ? 'No superadmin has entered this tenant yet'
                                : 'This list cannot be changed'
                        }
                    />

                    {entries.data.length > 0 && (
                        <ul className="divide-y rounded-lg border">
                            {entries.data.map((entry) => (
                                <EntryItem key={entry.id} entry={entry} />
                            ))}
                        </ul>
                    )}

                    <PageLinks label="Pages of entries" list={entries} />
                </section>
            </div>
        </>
    );
}

function RenameTenant({ tenant }: { tenant: Tenant }) {
    return (
        <Form
            {...update.form(tenant.id)}
            options={{ preserveScroll: true }}
            className="flex flex-col gap-4 sm:flex-row sm:items-start"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid flex-1 gap-2">
                        <Label htmlFor="tenant-name" className="sr-only">
                            Name
                        </Label>
                        <Input
                            id="tenant-name"
                            name="name"
                            defaultValue={tenant.name}
                            required
                            maxLength={255}
                            autoComplete="off"
                        />
                        <InputError message={errors.name} />
                    </div>

                    <Button variant="secondary" disabled={processing}>
                        Rename
                    </Button>
                </>
            )}
        </Form>
    );
}

function SuspendTenant({ tenant }: { tenant: Tenant }) {
    const setSuspended = (suspended: boolean, onFinish?: () => void) =>
        router.patch(
            update(tenant.id),
            { suspended },
            { preserveScroll: true, onFinish },
        );

    return tenant.isSuspended ? (
        <Button variant="secondary" onClick={() => setSuspended(false)}>
            Activate
        </Button>
    ) : (
        <ConfirmButton
            label="Suspend"
            accessibleLabel={`Suspend ${tenant.name}`}
            title="Suspend tenant"
            description={`The members of ${tenant.name} will lose their access at once, until you activate it again.`}
            onConfirm={(onFinish) => setSuspended(true, onFinish)}
        />
    );
}

function EntryItem({ entry }: { entry: Entry }) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 p-4 text-sm">
            <span className="min-w-0 break-all">
                {entry.name === null
                    ? `${entry.email} (deleted account)`
                    : `${entry.name}, ${entry.email}`}
            </span>
            {/* The server does not know the time zone of the reader. */}
            <time
                dateTime={entry.enteredAt}
                className="text-muted-foreground"
                suppressHydrationWarning
            >
                {new Date(entry.enteredAt).toLocaleString(undefined, {
                    dateStyle: 'medium',
                    timeStyle: 'short',
                })}
            </time>
        </li>
    );
}

ShowTenant.layout = ({ tenant }: Props) => ({
    breadcrumbs: [
        { title: 'Tenants', href: index() },
        { title: tenant.name, href: show(tenant.id) },
    ],
});
