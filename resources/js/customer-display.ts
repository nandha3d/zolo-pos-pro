import './app';

export function renderCustomerDisplayTotal(el: HTMLElement, formattedTotal: string): void {
    el.textContent = formattedTotal;
}
