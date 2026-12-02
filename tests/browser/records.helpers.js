// Shared by the Work with Records specs: the seeded orders, the records a page shows and the requests it sends.
import { expect } from '@playwright/test';
import { sharedJson } from '../../shared/browser-tests/helpers.js';

export const orders = sharedJson('seed/orders.json');

/** The matrix, or the Dynamic Panel in Load Records: both questions are named "orders". */
export const question = page => page.locator('[data-name="orders"]');

/** The ids in the Order column of the page the matrix shows, top to bottom. */
export function shownIds(page) {
    return page.locator('input[aria-label$=", column Order"]').evaluateAll(inputs => inputs.map(input => Number(input.value)));
}

/** The ids of the collapsed panels the Dynamic Panel shows, top to bottom, from their titles ("Order 12: …"). */
export function panelIds(page) {
    return question(page).locator('.sd-panel__title').evaluateAll(titles => titles.map(title => Number(title.innerText.match(/^Order (\d+):/)?.[1])));
}

/** Wait until the matrix, or with panelIds the Dynamic Panel, shows these ids. */
export async function expectIds(page, ids, read = shownIds) {
    await expect.poll(() => read(page), { timeout: 10_000 }).toEqual(ids);
}

/** A cell's editor: row counts from 1 on the page the matrix shows. */
export function cell(page, row, column) {
    return page.getByLabel(`row ${row}, column ${column}`, { exact: true });
}

/** Every request the page sends to /api/orders…, as "METHOD /path" and its JSON body. */
export function recordRequests(page) {
    const requests = [];
    page.on('request', request => {
        const { pathname } = new URL(request.url());
        if (pathname.startsWith('/api/orders')) {
            requests.push({ call: `${request.method()} ${pathname}`, body: request.postData() ? JSON.parse(request.postData()) : undefined });
        }
    });
    return requests;
}

/** The seeded orders as the list sorts them: empty values last in both directions, then by id. */
export function sortedIds(field, direction, rows = orders) {
    return sortedByLevels([[field, direction]], rows);
}

/** The same, by several sort levels: [field, direction] pairs, the first one first. */
export function sortedByLevels(levels, rows = orders) {
    const empty = value => value === null || value === undefined || value === '';
    const compare = (a, b) => typeof a === 'string' ? a.localeCompare(b) : (a > b) - (a < b);
    const byLevel = (a, b, [field, direction]) => {
        if (empty(a[field]) !== empty(b[field])) return empty(a[field]) ? 1 : -1;
        return empty(a[field]) ? 0 : compare(a[field], b[field]) * (direction === 'desc' ? -1 : 1);
    };
    return [...rows].sort((a, b) => levels.reduce((order, level) => order || byLevel(a, b, level), 0) || a.id - b.id)
        .map(order => order.id);
}
