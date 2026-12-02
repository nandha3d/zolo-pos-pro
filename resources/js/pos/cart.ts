export interface CartModifier {
    id: number;
    name: string;
    price: number;
}

export interface CartItem {
    row_uid: string;
    menu_id: number;
    name: string;
    unit_price: number;
    qty: number;
    discount_type: 'fixed' | 'percent';
    discount_value: number;
    note: string;
    modifiers: CartModifier[];
}

export interface AddCartItemInput {
    menu_id: number;
    name: string;
    unit_price: number;
    qty?: number;
    note?: string;
    modifiers?: CartModifier[];
}

export interface CartPermissions {
    canApplyDiscount: boolean;
}

export class PosCart {
    private items: CartItem[] = [];
    private allowDuplicateLines: boolean;
    private permissions: CartPermissions;

    constructor(options: { allowDuplicateLines?: boolean; permissions?: CartPermissions } = {}) {
        this.allowDuplicateLines = options.allowDuplicateLines ?? true;
        this.permissions = options.permissions ?? { canApplyDiscount: false };
    }

    setPermissions(permissions: CartPermissions): void {
        this.permissions = permissions;
    }

    setAllowDuplicateLines(allow: boolean): void {
        this.allowDuplicateLines = allow;
    }

    addItem(input: AddCartItemInput): CartItem {
        const qty = input.qty ?? 1;
        if (!this.allowDuplicateLines && !input.note && (!input.modifiers || input.modifiers.length === 0)) {
            const existing = this.items.find(
                (item) => item.menu_id === input.menu_id && !item.note && item.modifiers.length === 0,
            );
            if (existing) {
                existing.qty += qty;
                return existing;
            }
        }

        const item: CartItem = {
            row_uid: crypto.randomUUID(),
            menu_id: input.menu_id,
            name: input.name,
            unit_price: input.unit_price,
            qty,
            discount_type: 'fixed',
            discount_value: 0,
            note: input.note ?? '',
            modifiers: input.modifiers ?? [],
        };
        this.items.push(item);
        return item;
    }

    applyItemDiscount(rowUid: string, type: 'fixed' | 'percent', value: number): void {
        if (!this.permissions.canApplyDiscount) {
            throw new Error('PERMISSION_DENIED: Discount permission is required.');
        }
        if (value < 0) {
            throw new Error('INVALID_DISCOUNT: Discount cannot be negative.');
        }
        const target = this.items.find((i) => i.row_uid === rowUid);
        if (!target) {
            throw new Error(`CART_ITEM_NOT_FOUND: ${rowUid}`);
        }
        if (type === 'percent' && value > 100) {
            throw new Error('INVALID_DISCOUNT: Percentage discount cannot exceed 100%.');
        }
        target.discount_type = type;
        target.discount_value = value;
    }

    removeItem(rowUid: string): void {
        this.items = this.items.filter((i) => i.row_uid !== rowUid);
    }

    getItems(): readonly CartItem[] {
        return this.items;
    }

    clear(): void {
        this.items = [];
    }
}
