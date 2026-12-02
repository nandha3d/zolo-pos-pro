import { POS_LAYOUTS, type PosLayoutId } from '../design-system/tokens.generated';

const LAYOUT_KEY = 'zolo_pos_layout';

export type MobilePane = 'orders' | 'cart' | 'catalog';

export function isValidPosLayout(id: string): id is PosLayoutId {
    return POS_LAYOUTS.some((l) => l.id === id);
}

export function applyPosLayout(layoutId: PosLayoutId): void {
    const root = document.getElementById('pos-app-root');
    if (root) {
        root.setAttribute('data-pos-layout', layoutId);
    }
    const mobileTabs = document.getElementById('pos-mobile-tabs');
    if (mobileTabs) {
        mobileTabs.setAttribute('data-visible', layoutId === 'mobile-tabbed' ? 'true' : 'false');
    }
    if (layoutId === 'mobile-tabbed') {
        setActiveMobilePane('catalog');
    } else if (root) {
        root.querySelectorAll<HTMLElement>('.pos-pane').forEach((pane) => {
            pane.removeAttribute('data-mobile-hidden');
        });
    }
    if (typeof localStorage !== 'undefined') {
        localStorage.setItem(LAYOUT_KEY, layoutId);
    }
}

export function setActiveMobilePane(activePane: MobilePane): void {
    const root = document.getElementById('pos-app-root');
    if (!root) return;
    const map: Record<MobilePane, string> = {
        orders: 'pos-pane--orders',
        cart: 'pos-pane--cart',
        catalog: 'pos-pane--catalog',
    };
    root.querySelectorAll<HTMLElement>('.pos-pane').forEach((pane) => {
        const isActive = pane.classList.contains(map[activePane]);
        pane.setAttribute('data-mobile-hidden', isActive ? 'false' : 'true');
    });
}

export function recommendPosLayoutForWidth(width: number): PosLayoutId {
    if (width < 640) return 'mobile-tabbed';
    if (width < 992) return 'bottom-dock';
    if (width < 1200) return 'compact-touch';
    if (width >= 1680) return 'wide-4col';
    return 'stitch-3col';
}

export function initPosLayoutFromStorage(): PosLayoutId {
    const saved = typeof localStorage !== 'undefined' ? localStorage.getItem(LAYOUT_KEY) : null;
    const width = typeof window !== 'undefined' ? window.innerWidth : 1366;
    const layoutId: PosLayoutId =
        saved && isValidPosLayout(saved) ? saved : recommendPosLayoutForWidth(width);
    applyPosLayout(layoutId);
    return layoutId;
}
