import { expect, test } from '@playwright/test';
import { expectIds, orders, panelIds, question, recordRequests, sortedByLevels, sortedIds } from './records.helpers.js';

const range = (from, to) => Array.from({ length: to - from + 1 }, (_, i) => from + i);

test('one GET loads every order: paging, sorting and searching stay in the browser', async ({ page }) => {
    const requests = recordRequests(page);
    await page.goto('/examples/records-load');
    await expectIds(page, range(1, 10), panelIds);
    await expect(question(page).getByRole('button', { name: 'Page 1 of 24' })).toBeVisible();

    await question(page).getByRole('button', { name: 'Next', exact: true }).click();
    await expectIds(page, range(11, 20), panelIds);

    await question(page).getByRole('button', { name: 'Sort field Order', exact: true }).click();
    await page.getByRole('menuitemradio', { name: 'Amount', exact: true }).click();   // a number: largest first
    await expect(question(page).getByRole('button', { name: 'Sort order High - Low', exact: true })).toBeVisible();
    await expectIds(page, sortedIds('amount', 'desc').slice(10, 20), panelIds);   // the list stays on page 2

    await page.getByPlaceholder('Search customers and products').fill("O'Brien");
    const obrien = orders.filter(order => order.customer === "Liam O'Brien");
    await expectIds(page, sortedIds('amount', 'desc', obrien).slice(0, 10), panelIds);

    expect(requests.map(request => request.call)).toEqual(['GET /api/orders']);
    await page.locator('#panel-tab-stored').click();
    await expect(page.locator('#stored')).toContainText('240 rows');
});

test('the list sorts by up to three fields', async ({ page }) => {
    await page.goto('/examples/records-load');
    await expectIds(page, range(1, 10), panelIds);
    const bar = question(page).locator('.sd-sort-bar').first();
    const addLevel = bar.getByRole('button', { name: 'Add sort level', exact: true });
    const pick = async (field, name) => {
        await bar.getByRole('button', { name: field }).click();
        await page.getByRole('menuitemradio', { name, exact: true }).click();
        // The next level's field list has the same items: wait until this one has closed
        await expect(page.getByRole('menuitemradio')).toHaveCount(0);
    };
    await expect(addLevel).toBeDisabled();   // until the first level sorts by a field

    await pick(/^Sort field Order$/, 'Country');
    await addLevel.click();
    await pick(/^Sort field 2 /, 'Customer');
    await addLevel.click();
    await pick(/^Sort field 3 /, 'Amount');
    await expect(addLevel).toBeDisabled();   // maxSortLevel: 3

    for (const order of ['Sort order Alphabet, A - Z', 'Sort order 2 Alphabet, A - Z', 'Sort order 3 High - Low']) {
        await expect(bar.getByRole('button', { name: order, exact: true })).toBeVisible();   // a number: largest first
    }
    await expectIds(page, sortedByLevels([['country', 'asc'], ['customer', 'asc'], ['amount', 'desc']]).slice(0, 10), panelIds);
});

test('the panels start collapsed, and an expanded order is read-only', async ({ page }) => {
    await page.goto('/examples/records-load');
    await expectIds(page, range(1, 10), panelIds);
    await expect(question(page).locator('[data-name="customer"] input')).toHaveCount(0);   // collapsed

    await question(page).getByRole('button', { name: /^Order 1:/ }).click();
    const customer = question(page).locator('[data-name="customer"] input');
    await expect(customer).toHaveValue(orders[0].customer);
    await expect(customer).toHaveAttribute('readonly');
    await expect(page.locator('#form').getByRole('button', { name: /^(Add|Remove)(?! sort level)/ })).toHaveCount(0);   // the sort bar's buttons aside
});

test('a failed read says what failed, and Retry reads again', async ({ page }) => {
    let fail = true;
    await page.route('**/api/orders', route => fail ? route.fulfill({ status: 503, json: { error: 'Unavailable' } }) : route.fallback());
    await page.goto('/examples/records-load');
    const status = page.locator('[data-show="records-status"]');
    await expect(status).toHaveText("Couldn't load the orders: GET /api/orders answered 503");
    await expect(question(page).locator('.sd-panel__title')).toHaveCount(0);

    fail = false;
    await page.getByRole('button', { name: 'Retry loading', exact: true }).click();
    await expectIds(page, range(1, 10), panelIds);
    await expect(status).toBeHidden();
    await expect(page.getByRole('button', { name: 'Retry loading', exact: true })).toBeHidden();
});
