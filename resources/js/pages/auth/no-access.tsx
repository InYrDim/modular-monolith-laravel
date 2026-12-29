import { Head, Link } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';

export default function NoAccess() {
    return (
        <>
            <Head title="No access" />

            <div className="space-y-6 text-center">
                <Button asChild variant="secondary">
                    <Link href={edit()}>Account settings</Link>
                </Button>

                <TextLink href={logout()} className="mx-auto block text-sm">
                    Log out
                </TextLink>
            </div>
        </>
    );
}

NoAccess.layout = ({ suspendedTenant }: { suspendedTenant: string | null }) =>
    suspendedTenant === null
        ? {
              title: 'You have no access',
              description:
                  'Your account has no role here. Ask the person who manages the users to give you one.',
          }
        : {
              title: `${suspendedTenant} is suspended`,
              description:
                  'You cannot work here until it is activated again. Your account and your data are still there.',
          };
