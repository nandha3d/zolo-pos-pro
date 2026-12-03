import { Link } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { ActionButton, DangerButton } from '@/components/ui/button-group';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';

export function PageHeader({
    title,
    subtitle,
    actions,
}: {
    title: string;
    subtitle?: string;
    actions?: ReactNode;
}) {
    return (
        <div className="mb-5 flex flex-wrap items-center justify-between gap-3 border-b border-border/60 pb-4">
            <div className="space-y-1">
                <h1 className="font-display text-xl font-semibold tracking-tight text-foreground">{title}</h1>
                {subtitle ? <p className="text-sm text-muted-foreground">{subtitle}</p> : null}
            </div>
            {actions ? <div className="flex flex-wrap items-center gap-2">{actions}</div> : null}
        </div>
    );
}

export function StatusBadge({
    tone = 'neutral',
    children,
}: {
    tone?: 'live' | 'warning' | 'danger' | 'info' | 'neutral';
    children: ReactNode;
}) {
    const variant =
        tone === 'danger'
            ? 'destructive'
            : tone === 'live'
              ? 'default'
              : tone === 'info'
                ? 'secondary'
                : 'outline';

    return <Badge variant={variant}>{children}</Badge>;
}

export function MetricsRow({
    metrics,
}: {
    metrics: Array<{ label: string; value: string; hint?: string }>;
}) {
    return (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            {metrics.map((metric) => (
                <Card key={metric.label} className="border-border/60 shadow-2xs">
                    <CardHeader className="pb-2">
                        <CardDescription className="text-xs font-medium uppercase tracking-wide">
                            {metric.label}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold tabular-nums tracking-tight">{metric.value}</div>
                        {metric.hint ? (
                            <p className="mt-1 text-xs text-muted-foreground">{metric.hint}</p>
                        ) : null}
                    </CardContent>
                </Card>
            ))}
        </div>
    );
}

export function FormField({
    id,
    label,
    required,
    error,
    help,
    children,
}: {
    id: string;
    label: string;
    required?: boolean;
    error?: string;
    help?: string;
    children: ReactNode;
}) {
    return (
        <div className="space-y-1.5">
            <Label htmlFor={id} className="text-sm font-medium">
                {label}
                {required ? <span className="ml-1 text-destructive">*</span> : null}
            </Label>
            {children}
            {help ? <p className="text-xs text-muted-foreground">{help}</p> : null}
            {error ? <p className="text-xs font-medium text-destructive">{error}</p> : null}
        </div>
    );
}

export function ConfirmDangerDialog({
    triggerLabel,
    title,
    description,
    confirmLabel,
    processing = false,
    onConfirm,
}: {
    triggerLabel: string;
    title: string;
    description: string;
    confirmLabel: string;
    processing?: boolean;
    onConfirm: () => void;
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <DangerButton mode="soft" type="button" icon={<ZoloIcon name="archive" />}>
                    {triggerLabel}
                </DangerButton>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={() => setOpen(false)}>
                        Cancel
                    </Button>
                    <DangerButton
                        mode="solid"
                        type="button"
                        disabled={processing}
                        onClick={() => {
                            onConfirm();
                            setOpen(false);
                        }}
                    >
                        {confirmLabel}
                    </DangerButton>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export function DataListPage({
    title,
    subtitle,
    actions,
    searchValue,
    onSearchChange,
    searchPlaceholder = 'Filter records...',
    cardTitle,
    children,
    footer,
}: {
    title: string;
    subtitle?: string;
    actions?: ReactNode;
    searchValue?: string;
    onSearchChange?: (value: string) => void;
    searchPlaceholder?: string;
    cardTitle: string;
    children: ReactNode;
    footer?: ReactNode;
}) {
    return (
        <div>
            <PageHeader title={title} subtitle={subtitle} actions={actions} />
            <Card className="border-border/60 shadow-2xs">
                <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3 space-y-0 border-b border-border/60 pb-4">
                    <CardTitle className="text-base font-semibold">{cardTitle}</CardTitle>
                    {onSearchChange ? (
                        <div className="relative w-full max-w-xs">
                            <Input
                                type="search"
                                value={searchValue ?? ''}
                                onChange={(e) => onSearchChange(e.target.value)}
                                placeholder={searchPlaceholder}
                                aria-label="Filter table records"
                            />
                        </div>
                    ) : null}
                </CardHeader>
                <CardContent className="p-0">{children}</CardContent>
                {footer ? <div className="border-t border-border/60 px-4 py-3">{footer}</div> : null}
            </Card>
        </div>
    );
}

export function FormPage({
    title,
    subtitle,
    backHref,
    backLabel = 'Back',
    cardTitle,
    cardDescription,
    submitLabel,
    processing = false,
    onSubmit,
    children,
}: {
    title: string;
    subtitle?: string;
    backHref: string;
    backLabel?: string;
    cardTitle: string;
    cardDescription?: string;
    submitLabel: string;
    processing?: boolean;
    onSubmit: (e: React.FormEvent<HTMLFormElement>) => void;
    children: ReactNode;
}) {
    return (
        <div>
            <PageHeader
                title={title}
                subtitle={subtitle}
                actions={
                    <Button variant="outline" size="sm" asChild>
                        <Link href={backHref}>
                            <ZoloIcon name="back" />
                            {backLabel}
                        </Link>
                    </Button>
                }
            />
            <Card className="max-w-2xl border-border/60 shadow-2xs">
                <CardHeader>
                    <CardTitle className="text-base font-semibold">{cardTitle}</CardTitle>
                    {cardDescription ? <CardDescription>{cardDescription}</CardDescription> : null}
                </CardHeader>
                <CardContent>
                    <form onSubmit={onSubmit} className="space-y-4">
                        {children}
                        <div className="flex items-center justify-end gap-2 border-t border-border/60 pt-4">
                            <Button variant="outline" size="sm" asChild>
                                <Link href={backHref}>Cancel</Link>
                            </Button>
                            <ActionButton type="submit" disabled={processing} icon={<ZoloIcon name="check" />}>
                                {submitLabel}
                            </ActionButton>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </div>
    );
}
