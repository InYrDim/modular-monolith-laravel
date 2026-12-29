import { Form, router } from '@inertiajs/react';
import ConfirmButton from '@/components/confirm-button';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import InvitationList from '@/components/invitation-list';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, store } from '@/routes/superadmins';
import type { Superadmins as Props } from '@/types/auth';

export default function Superadmins({
    users,
    invitations,
    error,
}: Props & { error?: string }) {
    return (
        <section className="space-y-6">
            <Heading
                variant="small"
                title="Superadmins"
                description="They can do everything. You may be asked for your password before you change this list."
            />

            <InputError message={error} role="alert" />

            <ul className="divide-y rounded-lg border">
                {users.map((user) => (
                    <li
                        key={user.id}
                        className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 p-4"
                    >
                        <div className="min-w-0">
                            <p className="font-medium">
                                {user.name}
                                {user.isYou && (
                                    <span className="text-muted-foreground">
                                        {' '}
                                        (you)
                                    </span>
                                )}
                            </p>
                            <p className="text-sm break-all text-muted-foreground">
                                {user.email}
                            </p>
                        </div>

                        <ConfirmButton
                            label="Remove"
                            accessibleLabel={`Remove ${user.name} as a superadmin`}
                            title="Remove superadmin"
                            description={
                                user.isYou
                                    ? 'You will lose these rights at once, and only another superadmin can give them back.'
                                    : `${user.name} will no longer be a superadmin. Their account stays.`
                            }
                            onConfirm={(onFinish) =>
                                router.delete(destroy(user.id), {
                                    preserveScroll: true,
                                    onFinish,
                                })
                            }
                        />
                    </li>
                ))}
            </ul>

            {invitations.length > 0 && (
                <InvitationList invitations={invitations} showRole={false} />
            )}

            <Form
                {...store.form()}
                options={{ preserveScroll: true }}
                resetOnSuccess
                className="flex flex-col gap-4 sm:flex-row sm:items-start"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid flex-1 gap-2">
                            <Label htmlFor="superadmin-email">
                                Email address
                            </Label>
                            <Input
                                id="superadmin-email"
                                type="email"
                                name="email"
                                required
                                autoComplete="off"
                                placeholder="email@example.com"
                            />
                            <InputError message={errors.email} />
                        </div>

                        <Button
                            variant="secondary"
                            disabled={processing}
                            className="sm:mt-5.5"
                        >
                            Invite superadmin
                        </Button>
                    </>
                )}
            </Form>
        </section>
    );
}
