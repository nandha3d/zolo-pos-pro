export function trapFocus(container: HTMLElement): () => void {
    const previouslyFocused = document.activeElement as HTMLElement | null;
    const focusable = Array.from(
        container.querySelectorAll<HTMLElement>(
            'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
        ),
    );
    focusable[0]?.focus();

    const onKeyDown = (event: KeyboardEvent): void => {
        if (event.key !== 'Tab' || focusable.length === 0) {
            return;
        }
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    };

    container.addEventListener('keydown', onKeyDown);
    return () => {
        container.removeEventListener('keydown', onKeyDown);
        previouslyFocused?.focus();
    };
}
