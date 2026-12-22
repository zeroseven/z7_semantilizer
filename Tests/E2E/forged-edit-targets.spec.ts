import {expect, test} from '@playwright/test';
import {headingItem, login, openPageModule, queryValue, seed, type Seed} from './support';

/**
 * Editors can place headings with a forged data-semantilizer attribute in the page content (e.g. with an HTML content
 * element). The backend module must ignore them, otherwise it writes to records chosen by the editor with the
 * permissions of the user who works in the page module.
 */
test.describe('Forged edit targets in the page content', () => {
  let ids: Seed;

  test.beforeEach(async ({page}, testInfo) => {
    ids = seed(testInfo);
    await login(page);
  });

  test('cannot change records of other tables', async ({page}, testInfo) => {
    const frame = await openPageModule(page, ids.hiddenPage);

    await expect(headingItem(frame, 'Forged headline').locator('select')).toHaveCount(0);
    await expect(headingItem(frame, 'Forged headline').locator('a')).toHaveCount(0);

    // Headings rendered by the extension can still be changed
    await headingItem(frame, 'Legit headline').locator('select').selectOption('3');
    await expect.poll(() => queryValue(testInfo, `SELECT header_type FROM tt_content WHERE uid = ${ids.legitHeadline}`)).toBe('3');
    expect(queryValue(testInfo, `SELECT hidden FROM pages WHERE uid = ${ids.victimPage}`)).toBe('0');
  });

  test('cannot change backend users', async ({page}, testInfo) => {
    const frame = await openPageModule(page, ids.adminPage);

    await expect(headingItem(frame, 'Forged headline').locator('select')).toHaveCount(0);
    expect(queryValue(testInfo, `SELECT admin FROM be_users WHERE uid = ${ids.victimUser}`)).toBe('0');
  });

  test('cannot add records or values to the edit link', async ({page}, testInfo) => {
    const frame = await openPageModule(page, ids.linkPage);

    await expect(headingItem(frame, 'Forged headline').locator('a')).toHaveCount(0);
    await expect(headingItem(frame, 'Main headline').locator('a')).toHaveAttribute('href', /&edit\[tt_content\]\[\d+\]=edit&returnUrl=/);
    expect(queryValue(testInfo, `SELECT constants FROM sys_template WHERE uid = ${ids.template}`)).toBe('');
  });
});
