import { describe, expect, it } from 'vitest';
import { PosCart } from '../../resources/js/pos/cart';

describe('PosCart', () => {
    it('supports adding the same item multiple times as separate cart lines with unique row_uid', () => {
        const cart = new PosCart({ allowDuplicateLines: true, permissions: { canApplyDiscount: true } });
        const first = cart.addItem({ menu_id: 101, name: 'Chicken Biryani', unit_price: 12.5, note: 'Spicy' });
        const second = cart.addItem({ menu_id: 101, name: 'Chicken Biryani', unit_price: 12.5, note: 'Mild' });

        expect(cart.getItems()).toHaveLength(2);
        expect(first.row_uid).not.toBe(second.row_uid);
        expect(first.note).toBe('Spicy');
        expect(second.note).toBe('Mild');
    });

    it('enforces discount permission on item discount application', () => {
        const cart = new PosCart({ permissions: { canApplyDiscount: false } });
        const item = cart.addItem({ menu_id: 55, name: 'Mineral Water', unit_price: 2.0 });

        expect(() => cart.applyItemDiscount(item.row_uid, 'percent', 10)).toThrow(/PERMISSION_DENIED/);

        cart.setPermissions({ canApplyDiscount: true });
        cart.applyItemDiscount(item.row_uid, 'percent', 10);
        expect(cart.getItems()[0].discount_value).toBe(10);
    });
});
