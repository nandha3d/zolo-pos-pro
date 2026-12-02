import Swal from 'sweetalert2';
import { DESIGN_TOKENS } from './tokens.generated';

export interface ConfirmDialogOptions {
    title: string;
    text: string;
    confirmLabel?: string;
    cancelLabel?: string;
    destructive?: boolean;
}

export async function confirmAction(options: ConfirmDialogOptions): Promise<boolean> {
    const result = await Swal.fire({
        title: options.title,
        text: options.text,
        icon: options.destructive ? 'warning' : 'question',
        showCancelButton: true,
        confirmButtonText: options.confirmLabel ?? 'Confirm',
        cancelButtonText: options.cancelLabel ?? 'Cancel',
        confirmButtonColor: options.destructive
            ? DESIGN_TOKENS.color.danger
            : DESIGN_TOKENS.color.primary,
        cancelButtonColor: DESIGN_TOKENS.color.secondary,
    });
    return Boolean(result.isConfirmed);
}
