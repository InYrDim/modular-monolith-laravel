import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types/ui';

/**
 * Links to the previous and next page of a list, when it has more than one.
 */
export default function PageLinks({
    label,
    list,
}: {
    label: string;
    list: Paginated<unknown>;
}) {
    if (list.prev_page_url === null && list.next_page_url === null) {
        return null;
    }

    return (
        <nav aria-label={label} className="flex justify-between">
            <PageLink href={list.prev_page_url} label="Previous" />
            <PageLink href={list.next_page_url} label="Next" />
        </nav>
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
