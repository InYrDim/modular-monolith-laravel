import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
import RoleSelect from '@/components/role-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/invitations';

export default function InviteUser({ roles }: { roles: string[] }) {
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
                        <Label htmlFor="invite-email">Email address</Label>
                        <Input
                            id="invite-email"
                            type="email"
                            name="email"
                            required
                            autoComplete="off"
                            placeholder="email@example.com"
                        />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="invite-role">Role</Label>
                        <RoleSelect
                            id="invite-role"
                            name="role"
                            roles={roles}
                            defaultValue={roles[0]}
                        />
                        <InputError message={errors.role} />
                    </div>

                    <Button disabled={processing} className="sm:mt-5.5">
                        Send invitation
                    </Button>
                </>
            )}
        </Form>
    );
}
