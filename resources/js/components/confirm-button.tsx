import type { ReactNode } from 'react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

type Props = {
    label: string;
    accessibleLabel: string;
    title: string;
    description: ReactNode;
    onConfirm: (onFinish: () => void) => void;
};

/**
 * A button that asks before it does something that cannot be undone.
 */
export default function ConfirmButton({
    label,
    accessibleLabel,
    title,
    description,
    onConfirm,
}: Props) {
    const [isOpen, setIsOpen] = useState(false);
    const [isProcessing, setIsProcessing] = useState(false);

    const confirm = () => {
        setIsProcessing(true);
        onConfirm(() => {
            setIsProcessing(false);
            setIsOpen(false);
        });
    };

    return (
        <Dialog open={isOpen} onOpenChange={setIsOpen}>
            <DialogTrigger asChild>
                <Button
                    variant="ghost"
                    size="sm"
                    aria-label={accessibleLabel}
                    className="text-red-600 hover:bg-destructive/10 hover:text-red-600 dark:text-red-400 dark:hover:text-red-400"
                >
                    {label}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{description}</DialogDescription>
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        onClick={confirm}
                        disabled={isProcessing}
                    >
                        {label}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
