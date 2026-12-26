import { Head, Link } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';

type ErrorPageProps = {
    status: number;
    retryAfter: number | null;
    retryUrl: string | null;
};

const RETRYABLE = [419, 429, 500, 503];

function describe({
    status,
    retryAfter,
}: Pick<ErrorPageProps, 'status' | 'retryAfter'>): {
    title: string;
    description: string;
} {
    switch (status) {
        case 403:
            return {
                title: 'No access',
                description: 'You do not have permission to open this page.',
            };
        case 404:
            return {
                title: 'Page not found',
                description:
                    'This page does not exist, or it moved to another address.',
            };
        case 419:
            return {
                title: 'This page has expired',
                description: 'It was open for too long. Please try again.',
            };
        case 429:
            return {
                title: 'Too many attempts',
                description: `Wait ${waitingTime(retryAfter)} before you try again.`,
            };
        case 503:
            return {
                title: 'Temporarily unavailable',
                description: 'We will be back soon. Please check again later.',
            };
        default:
            return {
                title: 'Something went wrong',
                description:
                    'The problem is on our side. Please try again later.',
            };
    }
}

function waitingTime(seconds: number | null): string {
    if (seconds === null) {
        return 'a moment';
    }

    if (seconds <= 60) {
        return seconds === 1 ? '1 second' : `${seconds} seconds`;
    }

    return `${Math.ceil(seconds / 60)} minutes`;
}

export default function ErrorPage({
    status,
    retryAfter,
    retryUrl,
}: ErrorPageProps) {
    const { title, description } = describe({ status, retryAfter });
    const canRetry = retryUrl !== null && RETRYABLE.includes(status);

    return (
        <>
            <Head title={title} />

            <main className="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 text-center md:p-10">
                <AppLogoIcon
                    aria-hidden="true"
                    className="size-9 fill-current text-foreground"
                />

                <div className="flex max-w-sm flex-col gap-2">
                    <p className="text-sm text-muted-foreground">
                        Error {status}
                    </p>
                    <h1 className="text-xl font-medium">{title}</h1>
                    <p className="text-sm text-balance text-muted-foreground">
                        {description}
                    </p>
                </div>

                <div className="flex flex-wrap justify-center gap-3">
                    {canRetry && (
                        <Button asChild>
                            <Link href={retryUrl}>Try again</Link>
                        </Button>
                    )}
                    <Button asChild variant={canRetry ? 'outline' : 'default'}>
                        <Link href={home()}>Go to the home page</Link>
                    </Button>
                </div>
            </main>
        </>
    );
}
