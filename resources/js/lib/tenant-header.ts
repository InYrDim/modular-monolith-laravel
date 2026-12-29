import { http, router } from '@inertiajs/react';
import type { Tenancy } from '@/types/auth';

let openTenantId: number | null = null;

/**
 * Send the tenant of the open page with every request.
 *
 * All tabs share the current tenant. When it was switched in another tab, the
 * server refuses a form that is still open for the previous one. Without tenants
 * there is nothing to send.
 */
export function sendTenantHeader(): void {
    if (typeof window === 'undefined') {
        return;
    }

    // Before the page is shown, so requests that it makes at once are right too.
    router.on('beforeUpdate', ({ detail }) => remember(detail.page.props));
    router.on('navigate', ({ detail }) => remember(detail.page.props));

    http.onRequest((request) => {
        const isOwnServer =
            new URL(request.url, window.location.href).origin ===
            window.location.origin;

        if (openTenantId === null || !isOwnServer) {
            return request;
        }

        return {
            ...request,
            headers: { ...request.headers, 'X-Tenant': String(openTenantId) },
        };
    });
}

function remember(props: { tenancy?: Tenancy | null }): void {
    openTenantId = props.tenancy?.current?.id ?? null;
}
