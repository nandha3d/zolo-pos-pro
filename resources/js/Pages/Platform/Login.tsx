import { Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FormField } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { ActionButton } from '@/components/ui/button-group';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

interface PageSharedProps {
    csrfToken: string;
    [key: string]: unknown;
}

export default function PlatformLogin({ appEnv = 'production' }: { appEnv?: string }) {
    const { props } = usePage<PageSharedProps>();
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setError(null);
        setBusy(true);
        try {
            const res = await fetch('/platform/api/v1/auth/login', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': props.csrfToken,
                },
                body: JSON.stringify({ email, password }),
            });
            const data = (await res.json().catch(() => ({}))) as { message?: string };
            if (!res.ok) throw new Error(data.message ?? `Sign-in failed (${res.status})`);
            window.location.href = '/platform/mfa';
        } catch (err) {
            setError(err instanceof Error ? err.message : 'Sign-in failed.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="flex min-h-screen items-center justify-center bg-background p-4">
            <Head title="Zolo Platform Control Plane — Sign In" />
            <Card className="w-full max-w-md border-border/60 shadow-2xs">
                <CardHeader className="space-y-2">
                    <div className="flex items-center justify-between">
                        <CardTitle className="text-lg font-bold">Platform Control Plane</CardTitle>
                        <Badge variant="secondary">{appEnv}</Badge>
                    </div>
                    <CardDescription>Isolated internal operator access.</CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {error ? (
                        <Alert variant="destructive">
                            <AlertDescription>{error}</AlertDescription>
                        </Alert>
                    ) : null}

                    <form onSubmit={handleSubmit} className="space-y-4" noValidate>
                        <FormField id="platform-email" label="Operator Email" required>
                            <Input
                                id="platform-email"
                                name="email"
                                type="email"
                                autoComplete="email"
                                required
                                value={email}
                                onChange={(e) => setEmail(e.target.value)}
                            />
                        </FormField>
                        <FormField id="platform-password" label="Password" required>
                            <Input
                                id="platform-password"
                                name="password"
                                type="password"
                                autoComplete="current-password"
                                required
                                value={password}
                                onChange={(e) => setPassword(e.target.value)}
                            />
                        </FormField>
                        <ActionButton
                            type="submit"
                            disabled={busy}
                            className="w-full"
                            data-testid="platform-login-submit"
                            icon={<ZoloIcon name="shield" />}
                        >
                            Continue to MFA
                        </ActionButton>
                    </form>
                </CardContent>
            </Card>
        </div>
    );
}
