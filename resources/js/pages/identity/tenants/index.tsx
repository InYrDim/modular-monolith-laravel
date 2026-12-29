import { Form, Head, Link, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PageLinks from '@/components/page-links';
import Superadmins from '@/components/superadmins';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { describeTenant } from '@/lib/tenants';
import { enter, index, show, store } from '@/routes/tenants';
import type { Superadmins as SuperadminsProps, Tenant } from '@/types/auth';
import type { Paginated } from '@/types/ui';

type Props = {
    tenants: Paginated<Tenant>;
    superadmins: SuperadminsProps;
};

export default function Tenants({ tenants, superadmins }: Props) {
    const { errors } = usePage().props;

    return (
        <>
            <Head title="Tenants" />

            <div className="mx-auto w-full max-w-4xl space-y-10 p-4">
                <h1 className="sr-only">Tenants</h1>

                <section className="space-y-6">
                    <Heading
                        variant="small"
                        title="Tenants"
                        description="Organizations with their own users and data. Entering one is recorded."
                    />

                    <CreateTenant />

                    {tenants.data.length > 0 && (
                        <ul className="divide-y rounded-lg border">
                            {tenants.data.map((tenant) => (
                                <TenantItem key={tenant.id} tenant={tenant} />
                            ))}
                        </ul>
                    )}

                    <PageLinks label="Pages of tenants" list={tenants} />
                </section>

                <Superadmins {...superadmins} error={errors.superadmin} />
            </div>
        </>
    );
}

function CreateTenant() {
    return (
        <Form
            {...store.form()}
            options={{ preserveScroll: true }}
            resetOnSuccess
            className="flex flex-col gap-4 sm:flex-row sm:items-start"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid flex-1 gap-2">
                        <Label htmlFor="tenant-name">Name</Label>
                        <Input
                            id="tenant-name"
                            name="name"
                            required
                            maxLength={255}
                            autoComplete="off"
                            placeholder="Acme"
                        />
                        <InputError message={errors.name} />
                    </div>

                    <div className="grid flex-1 gap-2">
                        <Label htmlFor="tenant-email">Email of its admin</Label>
                        <Input
                            id="tenant-email"
                            type="email"
                            name="email"
                            required
                            autoComplete="off"
                            placeholder="email@example.com"
                        />
                        <InputError message={errors.email} />
                    </div>

                    <Button disabled={processing} className="sm:mt-5.5">
                        Create tenant
                    </Button>
                </>
            )}
        </Form>
    );
}

function TenantItem({ tenant }: { tenant: Tenant }) {
    return (
        <li className="flex items-center justify-between gap-4 p-4">
            <div className="min-w-0">
                <p className="flex flex-wrap items-center gap-2 font-medium">
                    <Link
                        href={show(tenant.id)}
                        className="break-words underline-offset-4 hover:underline"
                    >
                        {tenant.name}
                    </Link>
                    {tenant.isSuspended && (
                        <Badge variant="outline">Suspended</Badge>
                    )}
                </p>
                <p className="text-sm break-words text-muted-foreground">
                    {describeTenant(tenant)}
                </p>
            </div>

            <Button asChild variant="outline" size="sm">
                <Link
                    href={enter(tenant.id)}
                    as="button"
                    aria-label={`Enter ${tenant.name}`}
                >
                    Enter
                </Link>
            </Button>
        </li>
    );
}

Tenants.layout = {
    breadcrumbs: [{ title: 'Tenants', href: index() }],
};
