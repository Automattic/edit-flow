/**
 * WordPress dependencies
 */
const { test, expect } = require('./utils');

test.describe('Calendar item layout', () => {
	let day;

	test.beforeEach(async ({ requestUtils, createdPostIds }) => {
		// Three posts on one day make that day's row taller than the others.
		const date = new Date();
		date.setDate(date.getDate() + 1);
		date.setHours(12, 0, 0, 0);
		day = date.toISOString().slice(0, 10);

		// Short titles, so the status label is the tallest part of each item.
		for (const [index, status] of ['pending', 'draft', 'pending'].entries()) {
			const post = await requestUtils.createPost({
				title: `Brief ${index}`,
				status,
				date: date.toISOString(),
			});
			createdPostIds.push(post.id);
		}
	});

	test('a two-word status stays on one line inside its item', async ({ admin, page }) => {
		await admin.visitAdminPage('index.php', 'page=calendar');
		const item = page.locator(`#date-${day} li.day-item`).filter({ hasText: 'Pending Review' }).first();
		await expect(item).toBeVisible();

		const itemBox = await item.boundingBox();
		const status = item.locator('.item-status .status-text');
		const statusBox = await status.boundingBox();
		const lineHeight = await status.evaluate((el) => parseFloat(getComputedStyle(el).lineHeight));

		expect(statusBox.height).toBeLessThan(lineHeight * 1.5);
		expect(statusBox.y + statusBox.height).toBeLessThanOrEqual(itemBox.y + itemBox.height);
	});

	test('opening an item keeps the row the same height', async ({ admin, page }) => {
		await admin.visitAdminPage('index.php', 'page=calendar');
		const cell = page.locator(`#date-${day}`);
		const row = page.locator('#ef-calendar-view tr').filter({ has: cell });
		const item = cell.locator('li.day-item').last();
		const before = await row.boundingBox();
		const itemBefore = await item.boundingBox();

		await item.locator('.item-headline').click();
		const modal = page.locator('.ef-calendar-quick-edit-modal');
		await expect(modal).toBeVisible();

		expect((await item.boundingBox()).height).toBe(itemBefore.height);
		expect((await row.boundingBox()).height).toBe(before.height);

		// Closing it leaves the row as it was too.
		await page.keyboard.press('Escape');
		await expect(modal).toBeHidden();
		expect((await item.boundingBox()).height).toBe(itemBefore.height);
		expect((await row.boundingBox()).height).toBe(before.height);
	});
});
