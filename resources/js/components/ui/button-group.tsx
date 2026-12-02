import * as React from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type ButtonVariant = NonNullable<React.ComponentProps<typeof Button>['variant']>;
type ButtonSize = NonNullable<React.ComponentProps<typeof Button>['size']>;

export function ButtonGroup({
    orientation = 'horizontal',
    ariaLabel,
    className,
    children,
}: {
    orientation?: 'horizontal' | 'vertical';
    ariaLabel?: string;
    className?: string;
    children: React.ReactNode;
}) {
    return (
        <div
            role="group"
            aria-label={ariaLabel}
            className={cn(
                'inline-flex overflow-hidden rounded-md border border-border/80 bg-background shadow-2xs',
                orientation === 'vertical'
                    ? 'flex-col divide-y divide-border/80 [&>*]:rounded-none [&>*]:border-0'
                    : 'flex-row flex-wrap divide-x divide-border/80 [&>*]:rounded-none [&>*]:border-0',
                className,
            )}
        >
            {children}
        </div>
    );
}

export function ActionButton({
    icon,
    shortcut,
    variant = 'default',
    size = 'sm',
    asChild,
    children,
    ...props
}: React.ComponentProps<typeof Button> & {
    icon?: React.ReactNode;
    shortcut?: string;
    variant?: ButtonVariant;
    size?: ButtonSize;
}) {
    if (asChild) {
        return (
            <Button variant={variant} size={size} asChild {...props}>
                {children}
            </Button>
        );
    }

    return (
        <Button variant={variant} size={size} {...props}>
            {icon}
            <span>{children}</span>
            {shortcut ? (
                <kbd className="ml-1 hidden rounded border border-current/25 px-1 text-[10px] font-mono opacity-80 sm:inline">
                    {shortcut}
                </kbd>
            ) : null}
        </Button>
    );
}

export function IconButton({
    ariaLabel,
    variant = 'outline',
    size = 'icon-sm',
    children,
    ...props
}: Omit<React.ComponentProps<typeof Button>, 'aria-label'> & {
    ariaLabel: string;
}) {
    return (
        <Button variant={variant} size={size} aria-label={ariaLabel} title={props.title ?? ariaLabel} {...props}>
            {children}
        </Button>
    );
}

export function DangerButton({
    mode = 'soft',
    icon,
    size = 'sm',
    children,
    ...props
}: Omit<React.ComponentProps<typeof Button>, 'variant'> & {
    mode?: 'solid' | 'soft' | 'outline' | 'ghost';
    icon?: React.ReactNode;
    size?: ButtonSize;
}) {
    const mappedVariant: ButtonVariant =
        mode === 'solid'
            ? 'destructive'
            : mode === 'soft'
              ? 'soft-destructive'
              : mode === 'ghost'
                ? 'ghost'
                : 'outline';

    return (
        <Button
            variant={mappedVariant}
            size={size}
            className={mode === 'outline' || mode === 'ghost' ? 'text-destructive hover:text-destructive' : undefined}
            {...props}
        >
            {icon}
            <span>{children}</span>
        </Button>
    );
}

export function ToggleButton({
    pressed,
    size = 'sm',
    icon,
    className,
    children,
    ...props
}: Omit<React.ComponentProps<typeof Button>, 'aria-pressed' | 'variant'> & {
    pressed: boolean;
    icon?: React.ReactNode;
    size?: ButtonSize;
}) {
    return (
        <Button
            type="button"
            variant={pressed ? 'secondary' : 'outline'}
            size={size}
            aria-pressed={pressed}
            className={cn(
                pressed ? 'bg-accent text-accent-foreground font-medium border-border shadow-2xs' : 'bg-background',
                className,
            )}
            {...props}
        >
            {icon}
            <span>{children}</span>
        </Button>
    );
}
