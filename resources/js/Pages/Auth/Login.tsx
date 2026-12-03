import { Head, Link, usePage } from '@inertiajs/react';
import { FormField } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { ActionButton } from '@/components/ui/button-group';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

interface SharedAuthProps {
    csrfToken: string;
    errors: Record<string, string>;
    flash?: { status?: string | null; error?: string | null };
    [key: string]: unknown;
}

export default function AuthLogin({
    siteName = 'Zolo POS Pro',
    submitLabel = 'Login to Continue',
}: {
    siteName?: string;
    submitLabel?: string;
}) {
    const { props } = usePage<SharedAuthProps>();
    const firstError = Object.values(props.errors ?? {})[0] ?? props.flash?.error ?? null;
    const statusMsg = props.flash?.status ?? null;

    return (
        <div className="flex min-h-screen items-center justify-center bg-background p-4">
            <Head title={`${siteName} — Login`} />
            <Card className="w-full max-w-md border-border/60 shadow-2xs">
                <CardHeader className="space-y-2 text-center">
                    <div className="flex justify-center">
                        <Badge variant="default" data-testid="brand-badge">
                            ZP
                        </Badge>
                    </div>
                    <CardTitle className="text-xl font-bold">{siteName}</CardTitle>
                    <CardDescription>Sign in to open your POS terminal and outlet operations</CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {firstError ? (
                        <Alert variant="destructive" data-testid="login-error">
                            <AlertDescription>{firstError}</AlertDescription>
                        </Alert>
                    ) : null}

                    {statusMsg ? (
                        <Alert>
                            <AlertDescription>{statusMsg}</AlertDescription>
                        </Alert>
                    ) : null}

                    <Tabs defaultValue="credentials" className="w-full">
                        <TabsList className="grid w-full grid-cols-2">
                            <TabsTrigger value="credentials">Username / Email</TabsTrigger>
                            <TabsTrigger value="pin">PIN Login</TabsTrigger>
                        </TabsList>

                        <TabsContent value="credentials" className="pt-3">
                            <form method="POST" action="/login" className="space-y-4">
                                <Input type="hidden" name="_token" value={props.csrfToken} />
                                <FormField id="email_address" label="Email or Username" required>
                                    <Input
                                        id="email_address"
                                        name="email_address"
                                        type="text"
                                        autoComplete="username"
                                        required
                                    />
                                </FormField>
                                <FormField id="password" label="Password" required>
                                    <Input
                                        id="password"
                                        name="password"
                                        type="password"
                                        autoComplete="current-password"
                                        required
                                    />
                                </FormField>
                                <ActionButton
                                    type="submit"
                                    className="w-full"
                                    data-testid="login-submit"
                                    icon={<ZoloIcon name="lock" />}
                                >
                                    {submitLabel}
                                </ActionButton>
                            </form>
                        </TabsContent>

                        <TabsContent value="pin" className="pt-3">
                            <form method="POST" action="/login/pin" className="space-y-4">
                                <Input type="hidden" name="_token" value={props.csrfToken} />
                                <FormField id="login_pin" label="Cashier / Waiter PIN" required>
                                    <Input
                                        id="login_pin"
                                        name="login_pin"
                                        type="password"
                                        maxLength={12}
                                        inputMode="numeric"
                                        required
                                    />
                                </FormField>
                                <ActionButton
                                    type="submit"
                                    className="w-full"
                                    data-testid="pin-login-submit"
                                    icon={<ZoloIcon name="key" />}
                                >
                                    Sign In with PIN
                                </ActionButton>
                            </form>
                        </TabsContent>
                    </Tabs>

                    <div className="flex items-center justify-between pt-2 text-xs text-muted-foreground">
                        <Link href="/forgot-password" className="hover:text-foreground hover:underline">
                            Forgot Password?
                        </Link>
                        <Link href="/signup" className="hover:text-foreground hover:underline">
                            Create SaaS Workspace
                        </Link>
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}
