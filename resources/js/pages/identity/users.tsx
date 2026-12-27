import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmButton from '@/components/confirm-button';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import InvitationList from '@/components/invitation-list';
import InviteUser from '@/components/invite-user';
import RoleSelect from '@/components/role-select';
import Superadmins from '@/components/superadmins';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { roleLabel } from '@/lib/roles';
import { destroy, index, update } from '@/routes/users';
import type {
    Invitation,
    Member,
    Superadmins as SuperadminsProps,
} from '@/types/auth';

type Props = {
    members: {
        data: Member[];
        prev_page_url: string | null;
        next_page_url: string | null;
        total: number;
    };
    invitations: Invitation[];
    roles: string[];
    superadmins: SuperadminsProps | null;
};

export default function Users({
    members,
    invitations,
    roles,
    superadmins,
}: Props) {
    const { errors } = usePage().props;

    return (
        <>
            <Head title="Users" />

            <div className="mx-auto w-full max-w-4xl space-y-10 p-4">
                <h1 className="sr-only">Users</h1>

                <section className="space-y-6">
                    <Heading
                        variant="small"
                        title="Users"
                        description={
                            members.total === 1
                                ? '1 person has a role here'
                                : `${members.total} people have a role here`
                        }
                    />

                    {members.data.length > 0 && (
                        <ul className="divide-y rounded-lg border">
                            {members.data.map((member) => (
                                <MemberItem
                                    key={member.id}
                                    member={member}
                                    roles={roles}
                                />
                            ))}
                        </ul>
                    )}

                    {(members.prev_page_url ?? members.next_page_url) !==
                        null && (
                        <nav
                            aria-label="Pages of users"
                            className="flex justify-between"
                        >
                            <PageLink
                                href={members.prev_page_url}
                                label="Previous"
                            />
                            <PageLink
                                href={members.next_page_url}
                                label="Next"
                            />
                        </nav>
                    )}
                </section>

                {(roles.length > 0 || invitations.length > 0) && (
                    <section className="space-y-6">
                        <Heading
                            variant="small"
                            title="Invitations"
                            description="An invitation is sent by email, and works for 7 days"
                        />

                        {roles.length > 0 && <InviteUser roles={roles} />}

                        {invitations.length > 0 && (
                            <InvitationList invitations={invitations} />
                        )}
                    </section>
                )}

                {superadmins && (
                    <Superadmins {...superadmins} error={errors.superadmin} />
                )}
            </div>
        </>
    );
}

function MemberItem({ member, roles }: { member: Member; roles: string[] }) {
    const [error, setError] = useState<string>();

    const options = {
        preserveScroll: true,
        onStart: () => setError(undefined),
        onError: (errors: Record<string, string>) =>
            setError(errors.member ?? errors.role),
    };

    return (
        <li className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 p-4">
            <div className="min-w-0">
                <p className="font-medium">
                    {member.name}
                    {member.isYou && (
                        <span className="text-muted-foreground"> (you)</span>
                    )}
                    {!member.isVerified && (
                        <Badge variant="outline" className="ml-2 align-middle">
                            Email not verified
                        </Badge>
                    )}
                </p>
                <p className="text-sm break-all text-muted-foreground">
                    {member.email}
                </p>
            </div>

            {member.canManage ? (
                <div className="flex items-center gap-2">
                    <RoleSelect
                        label={`Role of ${member.name}`}
                        roles={roles}
                        value={member.role}
                        onChange={(role) =>
                            router.patch(update(member.id), { role }, options)
                        }
                    />
                    <ConfirmButton
                        label="Remove"
                        accessibleLabel={`Remove ${member.name}`}
                        title="Remove user"
                        description={
                            member.isYou
                                ? 'You will lose your access at once.'
                                : `${member.name} will lose their access at once. Their account and the records they made stay.`
                        }
                        onConfirm={(onFinish) =>
                            router.delete(destroy(member.id), {
                                ...options,
                                onFinish,
                            })
                        }
                    />
                </div>
            ) : (
                <span className="text-sm text-muted-foreground">
                    {roleLabel(member.role)}
                </span>
            )}

            <InputError message={error} role="alert" className="w-full" />
        </li>
    );
}

function PageLink({ href, label }: { href: string | null; label: string }) {
    return href === null ? (
        <Button variant="outline" size="sm" disabled>
            {label}
        </Button>
    ) : (
        <Button variant="outline" size="sm" asChild>
            <Link href={href}>{label}</Link>
        </Button>
    );
}

Users.layout = {
    breadcrumbs: [
        {
            title: 'Users',
            href: index(),
        },
    ],
};
