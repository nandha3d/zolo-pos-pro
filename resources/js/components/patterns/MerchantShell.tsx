import { Link, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { DangerButton, IconButton, ToggleButton } from '@/components/ui/button-group';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { Toaster } from '@/components/ui/sonner';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { applyTheme, initThemeFromStorage } from '@/design-system/theme-switcher';
import { THEME_CATALOG, type ThemeId, type ThemeMode } from '@/design-system/tokens.generated';
import { cn } from '@/lib/utils';

export interface NavChildItem {
    id: string;
    label: string;
    url: string;
    icon?: string | null;
    active?: boolean;
}

export interface NavEntry {
    id: string;
    type: 'link' | 'group';
    label: string;
    icon?: string | null;
    url?: string;
    active?: boolean;
    children?: NavChildItem[];
}

export interface NavSection {
    id: string;
    heading: string;
    entries: NavEntry[];
}

export interface SharedPageProps {
    appName: string;
    appVersion: string;
    csrfToken: string;
    auth: {
        user: {
            id: number;
            fullName: string;
            email: string;
            designation: string;
        } | null;
    };
    tenant: {
        companyId: number | null;
        outletId: number | null;
        businessName: string;
        shortName: string;
        currency: string;
        rtl: boolean;
        subscriptionStatus: string;
        graceDaysLeft: number | null;
    };
    navigationSections: NavSection[];
    flash: {
        status?: string | null;
        error?: string | null;
        issuedQrUrl?: string | null;
    };
    [key: string]: unknown;
}

function SidebarTree({
    sections,
    search,
    collapsed,
    onNavigate,
}: {
    sections: NavSection[];
    search: string;
    collapsed: boolean;
    onNavigate?: () => void;
}) {
    const query = search.trim().toLowerCase();
    const [openGroups, setOpenGroups] = useState<Record<string, boolean>>(() => {
        const initial: Record<string, boolean> = {};
        for (const section of sections) {
            for (const entry of section.entries) {
                if (entry.type === 'group' && entry.active) {
                    initial[entry.id] = true;
                }
            }
        }
        return initial;
    });

    const filteredSections = useMemo(() => {
        if (!query) {
            return sections;
        }
        return sections
            .map((section) => {
                const entries = section.entries
                    .map((entry) => {
                        if (entry.type === 'group' && entry.children) {
                            const matchingChildren = entry.children.filter(
                                (c) =>
                                    c.label.toLowerCase().includes(query) ||
                                    entry.label.toLowerCase().includes(query),
                            );
                            if (matchingChildren.length === 0) {
                                return null;
                            }
                            return { ...entry, children: matchingChildren };
                        }
                        return entry.label.toLowerCase().includes(query) ? entry : null;
                    })
                    .filter((entry): entry is NavEntry => entry !== null);

                return { ...section, entries };
            })
            .filter((section) => section.entries.length > 0);
    }, [sections, query]);

    const toggleGroup = (id: string) => {
        setOpenGroups((prev) => ({ ...prev, [id]: !prev[id] }));
    };

    return (
        <div className="space-y-4">
            {filteredSections.map((section) => (
                <div key={section.id} className="space-y-1">
                    {!collapsed ? (
                        <div className="px-2.5 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                            {section.heading}
                        </div>
                    ) : null}
                    <div className="space-y-0.5">
                        {section.entries.map((entry) => {
                            if (entry.type === 'group' && entry.children) {
                                const isOpen = Boolean(query) || Boolean(openGroups[entry.id] ?? entry.active);
                                return (
                                    <div key={entry.id} className="space-y-0.5">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            aria-expanded={isOpen}
                                            onClick={() => toggleGroup(entry.id)}
                                            className={cn(
                                                'h-auto w-full justify-between gap-2 px-2.5 py-2 text-left text-sm font-normal',
                                                entry.active
                                                    ? 'bg-accent text-accent-foreground font-medium'
                                                    : 'text-foreground hover:bg-accent/70 hover:text-accent-foreground',
                                            )}
                                        >
                                            <span className="flex min-w-0 items-center gap-2">
                                                <ZoloIcon name={entry.icon} />
                                                {!collapsed ? <span className="truncate">{entry.label}</span> : null}
                                            </span>
                                            {!collapsed ? (
                                                <ZoloIcon
                                                    name={isOpen ? 'chevron_down' : 'chevron_right'}
                                                    className="size-3.5 text-muted-foreground"
                                                />
                                            ) : null}
                                        </Button>
                                        {isOpen && !collapsed ? (
                                            <div className="ml-4 space-y-0.5 pl-2">
                                                {entry.children.map((child) => (
                                                    <a
                                                        key={child.id}
                                                        href={child.url}
                                                        onClick={onNavigate}
                                                        className={cn(
                                                            'flex items-center gap-2 rounded-md px-2.5 py-1.5 text-sm transition-colors',
                                                            child.active
                                                                ? 'bg-accent text-accent-foreground font-medium shadow-2xs'
                                                                : 'text-muted-foreground hover:bg-accent/60 hover:text-foreground',
                                                        )}
                                                    >
                                                        <span className="truncate">{child.label}</span>
                                                    </a>
                                                ))}
                                            </div>
                                        ) : null}
                                    </div>
                                );
                            }

                            return (
                                <a
                                    key={entry.id}
                                    href={entry.url}
                                    onClick={onNavigate}
                                    className={cn(
                                        'flex items-center gap-2 rounded-md px-2.5 py-2 text-sm transition-colors',
                                        entry.active
                                            ? 'bg-accent text-accent-foreground font-medium shadow-2xs'
                                            : 'text-foreground hover:bg-accent/70 hover:text-accent-foreground',
                                    )}
                                >
                                    <ZoloIcon name={entry.icon} />
                                    {!collapsed ? <span className="truncate">{entry.label}</span> : null}
                                </a>
                            );
                        })}
                    </div>
                </div>
            ))}
        </div>
    );
}

export function MerchantShell({
    header,
    children,
}: {
    header: string;
    children: ReactNode;
}) {
    const { props } = usePage<SharedPageProps>();
    const [collapsed, setCollapsed] = useState(false);
    const [mobileOpen, setMobileOpen] = useState(false);
    const [search, setSearch] = useState('');
    const [themeId, setThemeId] = useState<ThemeId>('stitch-ember');
    const [mode, setMode] = useState<ThemeMode>('light');

    useEffect(() => {
        const init = initThemeFromStorage();
        setThemeId(init.themeId);
        setMode(init.mode);
    }, []);

    const handleThemeChange = (nextTheme: string) => {
        const casted = nextTheme as ThemeId;
        setThemeId(casted);
        applyTheme(casted, mode);
    };

    const handleModeToggle = () => {
        const nextMode: ThemeMode = mode === 'dark' ? 'light' : 'dark';
        setMode(nextMode);
        applyTheme(themeId, nextMode);
    };

    const user = props.auth?.user;
    const initials = useMemo(() => {
        const name = user?.fullName || user?.email || 'Zolo User';
        const parts = name.trim().split(/\s+/);
        return ((parts[0]?.[0] ?? 'Z') + (parts[1]?.[0] ?? parts[0]?.[1] ?? 'P')).toUpperCase();
    }, [user]);

    return (
        <div className="min-h-screen bg-background text-foreground">
            {props.tenant.subscriptionStatus === 'grace' ? (
                <Alert className="rounded-none border-x-0 border-t-0" data-testid="subscription-grace-banner">
                    <ZoloIcon name="alert" />
                    <AlertDescription>
                        <strong>Subscription Expiring:</strong> Your offline subscription grace period has{' '}
                        {props.tenant.graceDaysLeft ?? 0} day(s) remaining. Please renew or upload a .zolosub key.
                    </AlertDescription>
                </Alert>
            ) : null}

            <div className="flex min-h-screen">
                <aside
                    id="zolo-sidebar"
                    data-collapsed={collapsed ? 'true' : 'false'}
                    className={cn(
                        'hidden shrink-0 border-r border-border/60 bg-sidebar text-sidebar-foreground transition-all lg:flex lg:flex-col',
                        collapsed ? 'w-16 p-2' : 'w-60 p-3',
                    )}
                >
                    <div className="mb-3 flex items-center justify-between gap-2">
                        <div className="flex min-w-0 items-center gap-2">
                            <span
                                className="inline-flex size-8 shrink-0 items-center justify-center rounded-md bg-primary text-xs font-bold text-primary-foreground"
                                data-testid="sidebar-short-name"
                            >
                                {props.tenant.shortName || 'Z'}
                            </span>
                            {!collapsed ? (
                                <span className="truncate text-sm font-semibold">{props.appName}</span>
                            ) : null}
                        </div>
                        <IconButton
                            ariaLabel="Collapse Sidebar"
                            variant="ghost"
                            onClick={() => setCollapsed((c) => !c)}
                        >
                            <ZoloIcon name={collapsed ? 'panel_open' : 'panel_close'} />
                        </IconButton>
                    </div>

                    {!collapsed ? (
                        <div className="mb-3">
                            <Input
                                type="search"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search menu..."
                                aria-label="Filter navigation"
                            />
                        </div>
                    ) : null}

                    <nav className="flex-1 overflow-y-auto pr-1" aria-label="Main Navigation">
                        <SidebarTree
                            sections={props.navigationSections}
                            search={search}
                            collapsed={collapsed}
                        />
                    </nav>

                    {user ? (
                        <form method="POST" action="/logout" className="mt-3 border-t border-border/60 pt-3">
                            <Input type="hidden" name="_token" value={props.csrfToken} />
                            <DangerButton
                                mode="soft"
                                type="submit"
                                className="w-full"
                                data-testid="logout-btn"
                                icon={<ZoloIcon name="logout" />}
                            >
                                {!collapsed ? 'Sign Out' : ''}
                            </DangerButton>
                        </form>
                    ) : null}
                </aside>

                <div className="flex min-w-0 flex-1 flex-col">
                    <header className="flex flex-wrap items-center justify-between gap-2 border-b border-border/60 bg-card px-4 py-2.5">
                        <div className="flex min-w-0 items-center gap-2">
                            <div className="lg:hidden">
                                <Sheet open={mobileOpen} onOpenChange={setMobileOpen}>
                                    <SheetTrigger asChild>
                                        <Button variant="outline" size="icon-sm" aria-label="Toggle Menu">
                                            <ZoloIcon name="menu" />
                                        </Button>
                                    </SheetTrigger>
                                    <SheetContent side="left" className="w-72 p-4">
                                        <SheetHeader className="mb-3 text-left">
                                            <SheetTitle>{props.appName}</SheetTitle>
                                        </SheetHeader>
                                        <div className="mb-3">
                                            <Input
                                                type="search"
                                                value={search}
                                                onChange={(e) => setSearch(e.target.value)}
                                                placeholder="Search menu..."
                                                aria-label="Filter mobile navigation"
                                            />
                                        </div>
                                        <nav aria-label="Mobile Navigation" className="flex-1 overflow-y-auto">
                                            <SidebarTree
                                                sections={props.navigationSections}
                                                search={search}
                                                collapsed={false}
                                                onNavigate={() => setMobileOpen(false)}
                                            />
                                        </nav>
                                    </SheetContent>
                                </Sheet>
                            </div>

                            <div className="hidden items-center gap-1 md:flex" aria-label="Quick Screen Shortcuts">
                                <IconButton asChild ariaLabel="POS Terminal">
                                    <a href="/pos">
                                        <ZoloIcon name="cart" />
                                    </a>
                                </IconButton>
                                <IconButton asChild ariaLabel="Cash Register">
                                    <a href="/register">
                                        <ZoloIcon name="wallet" />
                                    </a>
                                </IconButton>
                                <IconButton asChild ariaLabel="Kitchen Display">
                                    <a href="/kitchen">
                                        <ZoloIcon name="kitchen" />
                                    </a>
                                </IconButton>
                                <IconButton asChild ariaLabel="Waiter Panel">
                                    <a href="/waiter">
                                        <ZoloIcon name="waiter" />
                                    </a>
                                </IconButton>
                                <IconButton asChild ariaLabel="Tables & Areas">
                                    <a href="/tables">
                                        <ZoloIcon name="table" />
                                    </a>
                                </IconButton>
                            </div>
                            <span className="truncate text-sm font-semibold">{header}</span>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <Select value={themeId} onValueChange={handleThemeChange}>
                                <SelectTrigger className="h-8 w-40 text-xs" aria-label="Select Theme">
                                    <SelectValue placeholder="Theme" />
                                </SelectTrigger>
                                <SelectContent>
                                    {THEME_CATALOG.map((theme) => (
                                        <SelectItem key={theme.id} value={theme.id}>
                                            {theme.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <ToggleButton
                                pressed={mode === 'dark'}
                                onClick={handleModeToggle}
                                aria-label="Toggle Dark Mode"
                                icon={<ZoloIcon name={mode === 'dark' ? 'sun' : 'moon'} />}
                            >
                                {mode === 'dark' ? 'Light' : 'Dark'}
                            </ToggleButton>

                            {user ? (
                                <div className="flex items-center gap-2 border-l border-border/60 pl-2">
                                    <div className="hidden flex-col text-right leading-tight sm:flex">
                                        <span className="text-xs font-semibold">{user.fullName}</span>
                                        <span className="text-[11px] text-muted-foreground">{user.designation}</span>
                                    </div>
                                    <span
                                        className="inline-flex size-8 items-center justify-center rounded-full bg-secondary text-xs font-semibold text-secondary-foreground"
                                        aria-hidden="true"
                                    >
                                        {initials}
                                    </span>
                                </div>
                            ) : null}
                        </div>
                    </header>

                    <main className="min-w-0 flex-1 p-4 md:p-6">
                        {props.flash?.status ? (
                            <Alert className="mb-4 border-border/80 bg-card" role="status">
                                <ZoloIcon name="check" />
                                <AlertDescription>{props.flash.status}</AlertDescription>
                            </Alert>
                        ) : null}
                        {props.flash?.error ? (
                            <Alert variant="destructive" className="mb-4">
                                <ZoloIcon name="alert" />
                                <AlertDescription>{props.flash.error}</AlertDescription>
                            </Alert>
                        ) : null}

                        {children}
                    </main>

                    <Separator />
                    <footer className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-xs text-muted-foreground">
                        <span>{props.appName}</span>
                        <span>Version {props.appVersion}</span>
                    </footer>
                </div>
            </div>
            <Toaster position="bottom-right" />
        </div>
    );
}
