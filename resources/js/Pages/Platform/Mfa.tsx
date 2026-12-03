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

export default function PlatformMfa() {
    const { props } = usePage<PageSharedProps>();
    const [code, setCode] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setError(null);
        setBusy(true);
        try {
            const res = await fetch('/platform/api/v1/auth/mfa/verify', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': props.csrfToken,
                },
                body: JSON.stringify({ code }),
            });
            const data = (await res.json().catch(() => ({}))) as { message?: string };
            if (!res.ok) throw new Error(data.message ?? 'MFA verification failed.');
            window.location.href = '/platform';
        } catch (err) {
            setError(err instanceof Error ? err.message : 'MFA verification failed.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="flex min-h-screen items-center justify-center bg-background p-4">
            <Head title="Zolo Platform Control Plane — MFA Verification" />
            <Card className="w-full max-w-md border-border/60 shadow-2xs">
                <CardHeader className="space-y-2">
                    <div className="flex items-center justify-between">
                        <CardTitle className="text-lg font-bold">Two-Factor Verification</CardTitle>
                        <Badge variant="default">MFA Required</Badge>
                    </div>
                    <CardDescription>Enter your 6-digit TOTP or recovery code.</CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {error ? (
                        <Alert variant="destructive">
                            <AlertDescription>{error}</AlertDescription>
                        </Alert>
                    ) : null}

                    <form onSubmit={handleSubmit} className="space-y-4" noValidate>
                        <FormField id="platform-mfa-code" label="Authenticator or Recovery Code" required>
                            <Input
                                id="platform-mfa-code"
                                name="code"
                                autoComplete="one-time-code"
                                placeholder="123456"
                                required
                                value={code}
                                onChange={(e) => setCode(e.target.value)}
                            />
                        </FormField>
                        <ActionButton
                            type="submit"
                            disabled={busy}
                            className="w-full"
                            data-testid="platform-mfa-submit"
                            icon={<ZoloIcon name="key" />}
                        >
                            Verify MFA
                        </ActionButton>
                    </form>
                </CardContent>
            </Card>
        </div>
    );
}
