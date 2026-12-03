import { Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FormField } from '@/components/patterns/PageTemplates';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { ActionButton } from '@/components/ui/button-group';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';

interface PlanRow {
    id: number;
    code: string;
    name: string;
    currency_code: string;
    billing_interval: string;
    price_minor: number;
    trial_days: number;
}

interface PageSharedProps {
    csrfToken: string;
    [key: string]: unknown;
}

export default function AuthSignup({
    heading = 'Create Your Zolo POS Pro Workspace',
    plans = [],
}: {
    heading?: string;
    plans?: PlanRow[];
}) {
    const { props } = usePage<PageSharedProps>();
    const [businessName, setBusinessName] = useState('');
    const [fullName, setFullName] = useState('');
    const [phone, setPhone] = useState('');
    const [emailAddress, setEmailAddress] = useState('');
    const [password, setPassword] = useState('');
    const [planId, setPlanId] = useState(plans[0] ? String(plans[0].id) : '');
    const [verifyToken, setVerifyToken] = useState('');
    const [feedback, setFeedback] = useState<{ kind: 'default' | 'destructive'; text: string } | null>(null);
    const [busy, setBusy] = useState(false);

    const handleSignup = async (e: React.FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setFeedback(null);
        try {
            const res = await fetch('/api/v1/saas/singup', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': props.csrfToken,
                },
                body: JSON.stringify({
                    business_name: businessName,
                    full_name: fullName,
                    phone,
                    email_address: emailAddress,
                    password,
                    saas_plan_id: Number(planId || 0),
                }),
            });
            const data = (await res.json().catch(() => ({}))) as {
                message?: string;
                data?: { slug?: string; status?: string };
            };
            if (!res.ok) throw new Error(data.message ?? 'Signup failed.');
            setFeedback({
                kind: 'default',
                text: `Workspace "${data.data?.slug ?? businessName}" created (${data.data?.status ?? 'pending'}). Confirm verification token below.`,
            });
        } catch (err) {
            setFeedback({
                kind: 'destructive',
                text: err instanceof Error ? err.message : 'Signup failed.',
            });
        } finally {
            setBusy(false);
        }
    };

    const handleVerify = async (e: React.FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setFeedback(null);
        try {
            const res = await fetch('/api/v1/saas/verify-email', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': props.csrfToken,
                },
                body: JSON.stringify({ token: verifyToken }),
            });
            const data = (await res.json().catch(() => ({}))) as {
                message?: string;
                data?: { slug?: string; status?: string };
            };
            if (!res.ok) throw new Error(data.message ?? 'Verification failed.');
            setFeedback({
                kind: 'default',
                text: `Workspace "${data.data?.slug ?? ''}" verified (${data.data?.status ?? 'active'}). You can now sign in.`,
            });
        } catch (err) {
            setFeedback({
                kind: 'destructive',
                text: err instanceof Error ? err.message : 'Verification failed.',
            });
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="flex min-h-screen items-center justify-center bg-background p-4">
            <Head title={heading} />
            <div className="grid w-full max-w-3xl gap-6 md:grid-cols-12">
                <Card className="border-border/60 shadow-2xs md:col-span-7">
                    <CardHeader>
                        <CardTitle className="text-lg font-bold">{heading}</CardTitle>
                        <CardDescription>Self-serve restaurant SaaS provisioning with isolated tenant storage</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {feedback ? (
                            <Alert variant={feedback.kind}>
                                <AlertDescription>{feedback.text}</AlertDescription>
                            </Alert>
                        ) : null}
                        <form id="merchant-signup-form" onSubmit={handleSignup} className="space-y-3">
                            <FormField id="su_biz" label="Business Name" required>
                                <Input id="su_biz" required value={businessName} onChange={(e) => setBusinessName(e.target.value)} />
                            </FormField>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <FormField id="su_name" label="Owner Name" required>
                                    <Input id="su_name" required value={fullName} onChange={(e) => setFullName(e.target.value)} />
                                </FormField>
                                <FormField id="su_phone" label="Phone" required>
                                    <Input id="su_phone" required value={phone} onChange={(e) => setPhone(e.target.value)} />
                                </FormField>
                            </div>
                            <FormField id="su_email" label="Work Email" required>
                                <Input
                                    id="su_email"
                                    type="email"
                                    required
                                    value={emailAddress}
                                    onChange={(e) => setEmailAddress(e.target.value)}
                                />
                            </FormField>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <FormField id="su_pass" label="Password (min 8 chars)" required>
                                    <Input
                                        id="su_pass"
                                        type="password"
                                        minLength={8}
                                        required
                                        value={password}
                                        onChange={(e) => setPassword(e.target.value)}
                                    />
                                </FormField>
                                <FormField id="saas_plan_id" label="Subscription Plan" required>
                                    <NativeSelect id="saas_plan_id" value={planId} onChange={(e) => setPlanId(e.target.value)}>
                                        {plans.map((p) => (
                                            <option key={p.id} value={String(p.id)}>
                                                {p.name} ({p.currency_code} {(Number(p.price_minor) / 100).toFixed(2)}/{p.billing_interval})
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </FormField>
                            </div>
                            <ActionButton
                                type="submit"
                                disabled={busy}
                                className="w-full"
                                data-testid="merchant-signup-submit"
                                icon={<ZoloIcon name="check" />}
                            >
                                Provision Workspace
                            </ActionButton>
                        </form>
                    </CardContent>
                </Card>

                <Card className="border-border/60 shadow-2xs md:col-span-5">
                    <CardHeader>
                        <CardTitle className="text-base font-semibold">Verify Email Token</CardTitle>
                        <CardDescription>Activate your workspace after signup</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <form id="merchant-verify-form" onSubmit={handleVerify} className="space-y-4">
                            <FormField id="su_token" label="Verification Token" required>
                                <Input
                                    id="su_token"
                                    required
                                    value={verifyToken}
                                    onChange={(e) => setVerifyToken(e.target.value)}
                                />
                            </FormField>
                            <ActionButton type="submit" disabled={busy} className="w-full" icon={<ZoloIcon name="shield" />}>
                                Verify &amp; Activate
                            </ActionButton>
                        </form>
                        <div className="pt-2 text-center text-xs text-muted-foreground">
                            <Link href="/login" className="hover:text-foreground hover:underline">
                                Already active? Sign in
                            </Link>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    );
}
