import Swal from 'sweetalert2';
import { DESIGN_TOKENS } from './tokens.generated';

export type ToastVariant = 'success' | 'warning' | 'error' | 'info';

export function showToast(message: string, variant: ToastVariant = 'info'): void {
    const bgMap: Record<ToastVariant, string> = {
        success: DESIGN_TOKENS.color.success,
        warning: DESIGN_TOKENS.color.warning,
        error: DESIGN_TOKENS.color.danger,
        info: DESIGN_TOKENS.color.info,
    };

    void Swal.fire({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 3000,
        icon: variant,
        title: message,
        background: DESIGN_TOKENS.color.surface,
        color: DESIGN_TOKENS.color['text-default'],
        iconColor: bgMap[variant],
    });
}
