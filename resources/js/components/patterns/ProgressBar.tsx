import { cn } from '@/lib/utils';

const WIDTH_BUCKETS = [
    'w-0',
    'w-[10%]',
    'w-[20%]',
    'w-[30%]',
    'w-[40%]',
    'w-[50%]',
    'w-[60%]',
    'w-[70%]',
    'w-[80%]',
    'w-[90%]',
    'w-full',
] as const;

export function ProgressBar({
    percent,
    label,
    className,
}: {
    percent: number;
    label?: string;
    className?: string;
}) {
    const clamped = Math.max(0, Math.min(100, Math.round(percent)));
    const bucket = WIDTH_BUCKETS[Math.min(10, Math.round(clamped / 10))];

    return (
        <div
            className={cn('h-2 w-full overflow-hidden rounded-full bg-muted', className)}
            role="progressbar"
            aria-label={label ?? 'Progress indicator'}
            aria-valuenow={clamped}
            aria-valuemin={0}
            aria-valuemax={100}
        >
            <div className={cn('h-full rounded-full bg-primary transition-all', bucket)} />
        </div>
    );
}
