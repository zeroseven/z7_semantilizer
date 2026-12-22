import {expect, test} from '@playwright/test';
import {headingItem, login, openPageModule, seed} from './support';

test('The overview stays collapsed and shows the result in its status', async ({page}, testInfo) => {
  const ids = seed(testInfo);
  await login(page);

  const panelOf = async () => {
    await page.goto(`typo3/module/web/layout?id=${ids.hiddenPage}`);
    return page.frameLocator('iframe[name=list_frame]').locator('.semantilizer-panel');
  };

  // Valid structure
  let panel = await panelOf();
  await expect(panel).toHaveAttribute('data-state', 'success');
  await expect(panel).not.toHaveAttribute('open');
  await panel.screenshot({path: testInfo.outputPath('success.png')});

  // Skip a level
  const frame = await openPageModule(page, ids.hiddenPage);
  await headingItem(frame, 'Legit headline').locator('select').selectOption('3');
  await expect(frame.locator('.semantilizer-panel')).toHaveAttribute('data-state', 'warning');

  // The issue is shown in the status right after the page module is opened, without opening the overview
  panel = await panelOf();
  await expect(panel).toHaveAttribute('data-state', 'warning');
  await expect(panel).not.toHaveAttribute('open');
  await expect(panel.locator('.semantilizer-panel__status')).toHaveText(/: 1$/);
  await panel.screenshot({path: testInfo.outputPath('warning.png')});
});
