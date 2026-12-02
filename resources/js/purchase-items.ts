export function initPurchaseItems(): void {
    const items = document.getElementById('purchase-items');
    const template = document.querySelector<HTMLTemplateElement>('#purchase-item-template');
    const add = document.querySelector<HTMLButtonElement>('#purchase-add-item');
    if (!items || !template || !add) return;

    const rows = () => Array.from(items.querySelectorAll<HTMLElement>('[data-purchase-item]'));
    let nextIndex = rows().length;
    const updateControls = () => {
        const current = rows();
        add.disabled = current.length >= 250;
        for (const row of current) {
            const remove = row.querySelector<HTMLButtonElement>('[data-purchase-remove] button');
            if (remove) remove.disabled = current.length <= 1;
        }
    };

    add.addEventListener('click', () => {
        const row = template.content.cloneNode(true) as DocumentFragment;
        const index = String(nextIndex++);
        for (const input of row.querySelectorAll<HTMLInputElement | HTMLSelectElement>('input, select')) {
            input.id = input.id.replace('__index__', index);
            input.name = input.name.replace('__index__', index);
        }
        for (const label of row.querySelectorAll('label')) {
            label.htmlFor = label.htmlFor.replace('__index__', index);
        }
        const firstField = row.querySelector('select');
        items.append(row);
        updateControls();
        firstField?.focus();
    });
    items.addEventListener('click', (event) => {
        if (!(event.target instanceof Element) || !event.target.closest('[data-purchase-remove] button')) return;
        if (rows().length <= 1) return;
        event.target.closest('[data-purchase-item]')?.remove();
        updateControls();
        add.focus();
    });
    updateControls();
}
