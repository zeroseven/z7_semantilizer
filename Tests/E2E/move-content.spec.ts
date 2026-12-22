import {expect, test} from '@playwright/test';
import {openPageModule, login, seed} from './support';

// The whole page module must be visible to drag the content elements
test.use({viewport: {width: 1400, height: 1400}});

test('The overview is updated after a content element has been moved and saved', async ({page}, testInfo) => {
  const ids = seed(testInfo);
  await login(page);
  const frame = await openPageModule(page, ids.hiddenPage);
  const headlines = frame.locator('.semantilizer__list li').filter({hasText: /Legit|Forged/});
  await expect(headlines).toContainText(['Legit headline', 'Forged headline']);

  // Slow down the request, the overview must not be loaded before the new position is saved
  await page.route(/\/record\/process/, async route => {
    await new Promise(resolve => setTimeout(resolve, 1000));
    await route.continue();
  });

  // Move the headline below the last content element
  const source = await frame.locator(`#element-tt_content-${ids.legitHeadline} .t3-page-ce-header`).first().boundingBox();
  await page.mouse.move(source.x + 60, source.y + source.height / 2);
  await page.mouse.down();
  await page.mouse.move(source.x + 80, source.y + source.height / 2 + 20, {steps: 5});
  const dropZone = frame.locator('.t3js-page-ce[data-uid] .t3js-page-ce-dropzone-available').last();
  await expect(dropZone).toBeVisible();
  const target = await dropZone.boundingBox();
  await page.mouse.move(target.x + target.width / 2, target.y + target.height / 2, {steps: 12});
  await page.mouse.up();

  await expect(headlines).toContainText(['Forged headline', 'Legit headline']);
});
