import type { Tenant } from '@/types/auth';

/**
 * Say how many people a tenant has, and whether someone manages it.
 */
export function describeTenant(tenant: Tenant): string {
    const members =
        tenant.members === 1 ? '1 member' : `${tenant.members} members`;

    if (tenant.hasAdmin) {
        return members;
    }

    return tenant.invitedAdmin === null
        ? `${members}, no admin. Enter it to invite one.`
        : `${members}, waiting for ${tenant.invitedAdmin}`;
}
