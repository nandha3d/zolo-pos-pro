import { Head, Link } from '@inertiajs/react';
import { ZoloIcon } from '@/components/patterns/ZoloIcon';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

export default function AuthAccessDenied({
    heading = 'Access Denied',
    message = 'You do not have permission to access this screen or outlet.',
}: {
    heading?: string;
    message?: string;
}) {
    return (
        <div className="flex min-h-screen items-center justify-center bg-background p-4">
            <Head title={heading} />
            <Card className="w-full max-w-md border-border/60 shadow-2xs">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-lg font-bold text-destructive">
                        <ZoloIcon name="lock" />
                        {heading}
                    </CardTitle>
                    <CardDescription>{message}</CardDescription>
                </CardHeader>
                <CardContent className="flex justify-end gap-2">
                    <Button variant="outline" size="sm" asChild>
                        <Link href="/dashboard">Return to Dashboard</Link>
                    </Button>
                </CardContent>
            </Card>
        </div>
    );
}
