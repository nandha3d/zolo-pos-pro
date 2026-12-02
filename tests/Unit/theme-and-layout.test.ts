import { describe, expect, it } from 'vitest';
import { isValidMenuSize, isValidPosLayout, recommendPosLayoutForWidth } from '../../resources/js/pos/layout-switcher';
import { isValidThemeId } from '../../resources/js/design-system/theme-switcher';
import { POS_LAYOUTS, THEME_CATALOG } from '../../resources/js/design-system/tokens.generated';

describe('20 Themes & 10 Responsive POS Layouts', () => {
    it('validates all 20 theme IDs and rejects unknown themes', () => {
        expect(THEME_CATALOG).toHaveLength(20);
        for (const t of THEME_CATALOG) {
            expect(isValidThemeId(t.id)).toBe(true);
        }
        expect(isValidThemeId('non-existent-theme')).toBe(false);
    });

    it('validates all 10 POS layout IDs and recommends responsive layouts by display width', () => {
        expect(POS_LAYOUTS).toHaveLength(10);
        for (const l of POS_LAYOUTS) {
            expect(isValidPosLayout(l.id)).toBe(true);
        }
        expect(isValidPosLayout('invalid-layout')).toBe(false);

        expect(recommendPosLayoutForWidth(390)).toBe('mobile-tabbed');
        expect(recommendPosLayoutForWidth(768)).toBe('bottom-dock');
        expect(recommendPosLayoutForWidth(1024)).toBe('compact-touch');
        expect(recommendPosLayoutForWidth(1366)).toBe('stitch-3col');
        expect(recommendPosLayoutForWidth(1920)).toBe('wide-4col');
    });

    it('validates menu card size presets (small, medium, large)', () => {
        expect(isValidMenuSize('sm')).toBe(true);
        expect(isValidMenuSize('md')).toBe(true);
        expect(isValidMenuSize('lg')).toBe(true);
        expect(isValidMenuSize('xl')).toBe(false);
    });
});
