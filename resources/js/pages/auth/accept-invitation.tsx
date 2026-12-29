import { Form, Head, Link, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import SocialLogin from '@/components/social-login';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { roleLabel } from '@/lib/roles';
import { home, login, logout } from '@/routes';
import type { SocialProvider } from '@/types/auth';

type State = 'invalid' | 'accept' | 'wrong-account' | 'login' | 'register';

type Props = {
    state: State;
    email: string | null;
    role: string | null;
    tenant: string | null;
    invitedBy: string | null;
    acceptUrl: string;
    passwordRules: string;
    socialProviders: SocialProvider[];
};

export default function AcceptInvitation({
    state,
    email,
    acceptUrl,
    passwordRules,
    socialProviders,
}: Props) {
    const { errors } = usePage().props;

    return (
        <>
            <Head title="Invitation" />

            <InputError
                message={errors.invitation ?? errors.email}
                className="mb-4 text-center"
                role="alert"
            />

            {state === 'invalid' && (
                <Button asChild variant="secondary" className="w-full">
                    <Link href={home()}>Go to the home page</Link>
                </Button>
            )}

            {state === 'accept' && (
                <Form action={acceptUrl} method="post">
                    {({ processing }) => (
                        <Button className="w-full" disabled={processing}>
                            {processing && <Spinner />}
                            Accept invitation
                        </Button>
                    )}
                </Form>
            )}

            {state === 'login' && (
                <Button asChild className="w-full">
                    <Link href={login()}>Log in to accept</Link>
                </Button>
            )}

            {state === 'wrong-account' && (
                <div className="space-y-6 text-center text-sm">
                    <p>
                        You are logged in with another email address. Log out,
                        then open the link in the email again.
                    </p>
                    <Button asChild variant="secondary">
                        <Link href={logout()}>Log out</Link>
                    </Button>
                </div>
            )}

            {state === 'register' && (
                <>
                    <SocialLogin
                        providers={socialProviders}
                        separator="Or choose a password"
                    />

                    <Form
                        action={acceptUrl}
                        method="post"
                        resetOnError={['password', 'password_confirmation']}
                        disableWhileProcessing
                        className="flex flex-col gap-6"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="email">Email address</Label>
                                    {/* Not sent: the server takes it from the invitation. */}
                                    <Input
                                        id="email"
                                        type="email"
                                        value={email ?? ''}
                                        autoComplete="username"
                                        readOnly
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="name">Name</Label>
                                    <Input
                                        id="name"
                                        type="text"
                                        name="name"
                                        required
                                        autoFocus
                                        autoComplete="name"
                                        placeholder="Full name"
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="password">Password</Label>
                                    <PasswordInput
                                        id="password"
                                        name="password"
                                        required
                                        autoComplete="new-password"
                                        placeholder="Password"
                                        passwordrules={passwordRules}
                                    />
                                    <InputError message={errors.password} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="password_confirmation">
                                        Confirm password
                                    </Label>
                                    <PasswordInput
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        required
                                        autoComplete="new-password"
                                        placeholder="Confirm password"
                                        passwordrules={passwordRules}
                                    />
                                    <InputError
                                        message={errors.password_confirmation}
                                    />
                                </div>

                                <Button type="submit" className="w-full">
                                    {processing && <Spinner />}
                                    Create account and accept
                                </Button>
                            </>
                        )}
                    </Form>
                </>
            )}
        </>
    );
}

AcceptInvitation.layout = ({
    name,
    state,
    email,
    role,
    tenant,
    invitedBy,
}: Props & { name: string }) => {
    if (state === 'invalid') {
        return {
            title: 'This invitation no longer works',
            description:
                'It has expired, was withdrawn, or was used before. Ask for a new one.',
        };
    }

    const invited = invitedBy
        ? `${invitedBy} invited ${email}`
        : `${email} is invited`;

    return {
        title: `You are invited to ${tenant ?? name}`,
        description: `${invited} as ${roleLabel(role ?? '').toLowerCase()}.`,
    };
};
