export function renderAlertNode(
    container: HTMLElement,
    variant: 'info' | 'secondary' | 'danger' | 'warning' | 'success',
    text: string,
    colWrapper = false,
): void {
    const alert = document.createElement('div');
    alert.className = `alert alert-${variant} mb-0`;
    alert.setAttribute('role', 'alert');
    alert.textContent = text;

    if (colWrapper) {
        const col = document.createElement('div');
        col.className = 'col-12';
        col.appendChild(alert);
        container.replaceChildren(col);
        return;
    }
    container.replaceChildren(alert);
}

export function renderMutedText(container: HTMLElement, text: string): void {
    const div = document.createElement('div');
    div.className = 'text-muted';
    div.textContent = text;
    container.replaceChildren(div);
}

export function renderSafeTable(
    container: HTMLElement,
    headers: string[],
    rows: Array<Array<string | number>>,
    emptyText = 'No records found.',
): void {
    if (rows.length === 0) {
        renderMutedText(container, emptyText);
        return;
    }
    const wrapper = document.createElement('div');
    wrapper.className = 'table-responsive';
    const table = document.createElement('table');
    table.className = 'table table-sm table-striped align-middle mb-0';

    const thead = document.createElement('thead');
    const headTr = document.createElement('tr');
    for (const h of headers) {
        const th = document.createElement('th');
        th.textContent = h;
        headTr.appendChild(th);
    }
    thead.appendChild(headTr);

    const tbody = document.createElement('tbody');
    for (const row of rows) {
        const tr = document.createElement('tr');
        for (const cell of row) {
            const td = document.createElement('td');
            td.textContent = String(cell);
            tr.appendChild(td);
        }
        tbody.appendChild(tr);
    }

    table.append(thead, tbody);
    wrapper.appendChild(table);
    container.replaceChildren(wrapper);
}
