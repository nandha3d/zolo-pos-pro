import { Head, Link } from '@inertiajs/react';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

export default function AuthSubscriptionLocked({
    heading = 'Subscription Renewal Required',
}: {
    heading?: string;
}) {
    return (
        <div className="flex min-h-screen items-center justify-center bg-background p-4">
            <Head title={heading} />
            <Card className="w-full max-w-md border-border/60 shadow-2xs">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-lg font-bold">
                        <ZoloIcon name="warning" />
                        {heading}
                    </CardTitle>
                    <CardDescription>
                        Your workspace subscription grace window has ended. Please renew billing to re-enable write actions.
                    </CardDescription>
                </CardHeader>
                <CardContent className="flex justify-end gap-2">
                    <Button variant="default" size="sm" asChild>
                        <Link href="/subscription">Manage Subscription</Link>
                    </Button>
                </CardContent>
            </Card>
        </div>
    );
}
