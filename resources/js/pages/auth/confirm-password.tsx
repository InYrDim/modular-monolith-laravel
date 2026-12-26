import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';
import PasskeyVerify from '@/components/passkey-verify';
import SocialLogin from '@/components/social-login';
import type { PasskeyRoutes, SocialProvider } from '@/types/auth';

type Props = {
    hasPassword: boolean;
    passkeyRoutes: PasskeyRoutes | null;
    socialProviders: SocialProvider[];
    socialError: string | null;
};

export default function ConfirmPassword({
    hasPassword,
    passkeyRoutes,
    socialProviders,
    socialError,
}: Props) {
    return (
        <>
            <Head title="Confirm access" />

            {passkeyRoutes && (
                <PasskeyVerify
                    routes={passkeyRoutes}
                    label="Confirm with passkey"
                    loadingLabel="Confirming..."
                    separator={
                        hasPassword && socialProviders.length === 0
                            ? 'Or confirm with password'
                            : 'Or'
                    }
                />
            )}

            <SocialLogin
                providers={socialProviders}
                action="Confirm with"
                separator={hasPassword ? 'Or confirm with password' : null}
                error={socialError}
            />

            {!hasPassword && socialProviders.length === 0 && (
                <p className="text-center text-sm text-muted-foreground">
                    You have not set a password yet. Log out and use “Forgot
                    password” on the login page to set one.
                </p>
            )}

            {hasPassword && (
                <Form {...store.form()} resetOnSuccess={['password']}>
                    {({ processing, errors }) => (
                        <div className="space-y-6">
                            <div className="grid gap-2">
                                <Label htmlFor="password">Password</Label>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    placeholder="Password"
                                    autoComplete="current-password"
                                    autoFocus
                                />

                                <InputError message={errors.password} />
                            </div>

                            <div className="flex items-center">
                                <Button
                                    className="w-full"
                                    disabled={processing}
                                    data-test="confirm-password-button"
                                >
                                    {processing && <Spinner />}
                                    Confirm password
                                </Button>
                            </div>
                        </div>
                    )}
                </Form>
            )}
        </>
    );
}

ConfirmPassword.layout = {
    title: 'Confirm access',
    description:
        'This is a secure area of the application. Please confirm it is you before continuing.',
};
