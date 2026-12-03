import { Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FormField } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { ActionButton } from '@/components/ui/button-group';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

interface PageSharedProps {
    csrfToken: string;
    [key: string]: unknown;
}

export default function AuthForgotPassword({ heading = 'Reset Password' }: { heading?: string }) {
    const { props } = usePage<PageSharedProps>();
    const [email, setEmail] = useState('');
    const [token, setToken] = useState('');
    const [newPassword, setNewPassword] = useState('');
    const [step, setStep] = useState<'request' | 'complete'>('request');
    const [message, setMessage] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const requestReset = async (e: React.FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError(null);
        setMessage(null);
        try {
            const res = await fetch('/forgot-password-step-one', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': props.csrfToken,
                },
                body: JSON.stringify({ email_address: email }),
            });
            const data = (await res.json().catch(() => ({}))) as { message?: string };
            if (!res.ok) throw new Error(data.message ?? 'Unable to request reset.');
            setMessage(data.message ?? 'Reset instructions issued.');
            setStep('complete');
        } catch (err) {
            setError(err instanceof Error ? err.message : 'Unable to request reset.');
        } finally {
            setBusy(false);
        }
    };

    const completeReset = async (e: React.FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError(null);
        setMessage(null);
        try {
            const res = await fetch('/forgot-password-step-final', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': props.csrfToken,
                },
                body: JSON.stringify({ email_address: email, token, new_password: newPassword }),
            });
            const data = (await res.json().catch(() => ({}))) as { message?: string };
            if (!res.ok) throw new Error(data.message ?? 'Unable to complete reset.');
            setMessage(data.message ?? 'Password reset complete.');
        } catch (err) {
            setError(err instanceof Error ? err.message : 'Unable to complete reset.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="flex min-h-screen items-center justify-center bg-background p-4">
            <Head title={heading} />
            <Card className="w-full max-w-md border-border/60 shadow-2xs">
                <CardHeader>
                    <CardTitle className="text-lg font-bold">{heading}</CardTitle>
                    <CardDescription>Request a verification token and set a new Argon2id password</CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {error ? (
                        <Alert variant="destructive">
                            <AlertDescription>{error}</AlertDescription>
                        </Alert>
                    ) : null}
                    {message ? (
                        <Alert>
                            <AlertDescription>{message}</AlertDescription>
                        </Alert>
                    ) : null}

                    {step === 'request' ? (
                        <form onSubmit={requestReset} className="space-y-4">
                            <FormField id="fp_email" label="Account Email" required>
                                <Input
                                    id="fp_email"
                                    type="email"
                                    required
                                    value={email}
                                    onChange={(e) => setEmail(e.target.value)}
                                />
                            </FormField>
                            <ActionButton type="submit" disabled={busy} className="w-full" icon={<ZoloIcon name="mail" />}>
                                Send Reset Token
                            </ActionButton>
                        </form>
                    ) : (
                        <form onSubmit={completeReset} className="space-y-4">
                            <FormField id="fp_token" label="Reset Token" required>
                                <Input id="fp_token" required value={token} onChange={(e) => setToken(e.target.value)} />
                            </FormField>
                            <FormField id="fp_new_pw" label="New Password (min 8 chars)" required>
                                <Input
                                    id="fp_new_pw"
                                    type="password"
                                    minLength={8}
                                    required
                                    value={newPassword}
                                    onChange={(e) => setNewPassword(e.target.value)}
                                />
                            </FormField>
                            <ActionButton type="submit" disabled={busy} className="w-full" icon={<ZoloIcon name="key" />}>
                                Update Password
                            </ActionButton>
                        </form>
                    )}

                    <div className="text-center text-xs text-muted-foreground">
                        <Link href="/login" className="hover:text-foreground hover:underline">
                            Back to Login
                        </Link>
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}
