export const ICON_REGISTRY = {
    add: 'bi-plus-lg',
    menu: 'bi-list',
    sync: 'bi-arrow-clockwise',
    lock: 'bi-shield-lock',
    print: 'bi-printer',
    warning: 'bi-exclamation-triangle',
    check: 'bi-check-circle',
    cart: 'bi-cart',
    trash: 'bi-trash',
    settings: 'bi-gear',
    dashboard: 'bi-speedometer2',
    sales: 'bi-receipt',
    kitchen: 'bi-fire',
    user: 'bi-person',
} as const;

export type IconName = keyof typeof ICON_REGISTRY;

export function resolveIconClass(name: IconName): string {
    return `bi ${ICON_REGISTRY[name]}`;
}
