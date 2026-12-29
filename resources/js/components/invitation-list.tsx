import { router } from '@inertiajs/react';
import ConfirmButton from '@/components/confirm-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { roleLabel } from '@/lib/roles';
import { destroy, resend } from '@/routes/invitations';
import type { Invitation } from '@/types/auth';

export default function InvitationList({
    invitations,
    showRole = true,
}: {
    invitations: Invitation[];
    showRole?: boolean;
}) {
    return (
        <ul className="divide-y rounded-lg border">
            {invitations.map((invitation) => (
                <li
                    key={invitation.id}
                    className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 p-4"
                >
                    <div className="min-w-0">
                        <p className="flex flex-wrap items-center gap-2 font-medium break-all">
                            {invitation.email}
                            {invitation.hasExpired && (
                                <Badge variant="outline">Expired</Badge>
                            )}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {[
                                showRole && roleLabel(invitation.role),
                                invitation.invitedBy !== null &&
                                    `invited by ${invitation.invitedBy}`,
                            ]
                                .filter(Boolean)
                                .join(', ')}
                        </p>
                    </div>

                    {invitation.canManage && (
                        <div className="flex gap-2">
                            <Button
                                variant="ghost"
                                size="sm"
                                aria-label={`Send the invitation for ${invitation.email} again`}
                                onClick={() =>
                                    router.post(
                                        resend(invitation.id),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Send again
                            </Button>
                            <ConfirmButton
                                label="Withdraw"
                                accessibleLabel={`Withdraw the invitation for ${invitation.email}`}
                                title="Withdraw invitation"
                                description={`The link that was sent to ${invitation.email} will stop working.`}
                                onConfirm={(onFinish) =>
                                    router.delete(destroy(invitation.id), {
                                        preserveScroll: true,
                                        onFinish,
                                    })
                                }
                            />
                        </div>
                    )}
                </li>
            ))}
        </ul>
    );
}
