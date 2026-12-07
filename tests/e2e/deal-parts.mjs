// A deal's stage path, line items and documents (CRM example): a stage moves
// in place, a line added in the modal changes the total and the deal's value,
// a deleted one changes them back, an uploaded document is listed and opens.
import { browser, check, done, login, mark, noReload, settled } from './lib.mjs';

const { b, ctx } = await browser();
const page = await ctx.newPage();
const errors = [];
page.on('pageerror', (e) => errors.push(e.message));
await login(page);

const detail = '#drubricks-detail';
// The label of the current step (its state is also there, for screen readers).
const current = () => page.locator(`${detail} .step.current > :first-child`).innerText();
const isCurrent = (label) => page.waitForFunction(([d, l]) => document.querySelector(`${d} .step.current > :first-child`)?.textContent.trim() === l, [detail, label]);
const total = () => page.locator(`${detail} .totals .total dd`).innerText();
await page.goto('/apps/crm/deals/list?q=Patient%20portal%20integration');
await page.locator('#drubricks-list .row').first().click();
await page.waitForSelector(`${detail} .steps`);
await mark(page);

console.log('stage path');
check(await current() === 'Proposal', 'the deal is in Proposal');
await page.click(`${detail} .steps [aria-label="Move to Negotiation"]`);
await isCurrent('Negotiation');
check(await page.locator(`${detail} .step.done`).count() === 3, 'three stages passed');
await page.click(`${detail} .steps [aria-label="Move to Proposal"]`);
await isCurrent('Proposal');
check(await noReload(page), 'stage moves without a full page load');

console.log('line items');
check(await page.locator(`${detail} .data-table tbody tr`).count() === 3, 'three demo lines');
check(await total() === '120 000', 'total 120 000');
await page.click(`${detail} a:has-text("Add line item")`);
await page.waitForSelector('.modal form#drubricks-entity-form');
await page.fill('.modal input[name="name[0][value]"]', 'E2E workshop');
await page.fill('.modal input[name="quantity[0][value]"]', '2');
await page.fill('.modal input[name="unit_price[0][value]"]', '500');
await page.click('.modal [data-drupal-selector="edit-submit"]');
await page.waitForFunction((d) => document.querySelectorAll(`${d} .data-table tbody tr`).length === 4, detail);
await settled(page);
check(await total() === '121 000', 'the new line is in the total');
check((await page.locator(`${detail} .detail`).innerText()).includes('121 000'), 'and in the deal value');
await page.click(`${detail} [aria-label="Delete E2E workshop"]`);
await page.waitForSelector('.modal form#drubricks-delete-form');
await page.click('.modal form#drubricks-delete-form [data-drupal-selector="edit-submit"]');
await page.waitForFunction((d) => document.querySelectorAll(`${d} .data-table tbody tr`).length === 3, detail);
await settled(page);
check(await total() === '120 000', 'deleting the line restores the total');

console.log('documents');
await page.click(`${detail} [data-drubricks-modal][title="Edit"], ${detail} .pane-header [data-drubricks-modal]`);
await page.waitForSelector('.modal input[type="file"]');
await page.setInputFiles('.modal input[type="file"]', { name: 'e2e-offer.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%%EOF\n') });
await page.waitForSelector('.modal .attachment');
await page.click('.modal [data-drupal-selector="edit-submit"]');
await page.waitForSelector(`${detail} .attachments .attachment-name`);
const link = page.locator(`${detail} .attachments a.attachment-name`).filter({ hasText: 'e2e-offer' }).first();
check(await link.count() === 1, 'the document is listed');
const download = await page.request.get(await link.getAttribute('href'));
check(download.status() === 200, 'the owner of the session downloads it');
check(await noReload(page), 'no full page load');

check(errors.length === 0, `no page errors ${errors.join(' | ')}`);
await b.close();
done();
