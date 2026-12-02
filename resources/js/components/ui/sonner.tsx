import { useEffect, useState } from 'react';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

function readZoloMode(): 'light' | 'dark' {
    if (typeof document === 'undefined') {
        return 'light';
    }

    return document.documentElement.dataset.mode === 'dark' ? 'dark' : 'light';
}

export function Toaster(props: ToasterProps) {
    const [theme, setTheme] = useState<'light' | 'dark'>(readZoloMode);

    useEffect(() => {
        const observer = new MutationObserver(() => {
            setTheme(readZoloMode());
        });
        observer.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['data-mode', 'data-theme'],
        });

        return () => observer.disconnect();
    }, []);

    return (
        <Sonner
            theme={theme}
            className="toaster group"
            toastOptions={{
                classNames: {
                    toast: 'bg-popover text-popover-foreground border border-border shadow-md rounded-md',
                    description: 'text-muted-foreground',
                    actionButton: 'bg-primary text-primary-foreground',
                    cancelButton: 'bg-muted text-muted-foreground',
                },
            }}
            {...props}
        />
    );
}
