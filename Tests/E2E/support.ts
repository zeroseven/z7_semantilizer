import {execFileSync} from 'node:child_process';
import {expect, type Frame, type Page, type TestInfo} from '@playwright/test';

export interface Seed {
  victimPage: number;
  victimUser: number;
  template: number;
  hiddenPage: number;
  adminPage: number;
  linkPage: number;
  legitHeadline: number;
  multisitePage: number;
  multisiteHeadline: number;
  otherPortPage: number;
  otherPortUrl: string;
}

const major = (testInfo: TestInfo): string => String(testInfo.project.metadata.major);

/** Recreates the test pages in the TYPO3 instance of the current project (Build/Ddev/seed-e2e.php). */
export function seed(testInfo: TestInfo): Seed {
  const output = execFileSync('ddev', [
    'exec',
    `source /var/www/html/Build/Ddev/instance-environment.sh ${major(testInfo)} && cd "$TYPO3_PATH_APP" && php /var/www/html/Build/Ddev/seed-e2e.php`,
  ], {encoding: 'utf8'});

  return JSON.parse(output.trim().split('\n').pop());
}

/** Runs a shell command in the web container of DDEV. */
export function ddevExec(command: string): string {
  return execFileSync('ddev', ['exec', command], {encoding: 'utf8'});
}

/** Reads a single value from the database of the current project. */
export function queryValue(testInfo: TestInfo, sql: string): string {
  return execFileSync('ddev', ['mysql', '-N', '-B', `db_v${major(testInfo)}`, '-e', sql], {encoding: 'utf8'}).trim();
}

export async function login(page: Page): Promise<void> {
  await page.goto('typo3/');
  await page.fill('input[name=username]', 'admin');
  await page.fill('input[name=p_field]', 'Password1!');
  await Promise.all([page.waitForURL(/typo3\/(main|module)/), page.click('button[type=submit]')]);
}

/** Opens the page module and waits for the Semantilizer overview. Returns the module frame. */
export async function openPageModule(page: Page, pageId: number): Promise<Frame> {
  await page.goto(`typo3/module/web/layout?id=${pageId}`);
  const frame = await (await page.waitForSelector('iframe[name=list_frame]')).contentFrame();

  // The overview is collapsed if the structure is valid
  await expect(frame.locator('.semantilizer-panel')).toHaveAttribute('data-state', /success|warning/);
  await frame.locator('.semantilizer-panel').evaluate((panel: HTMLDetailsElement) => panel.open = true);
  await expect(frame.locator('.semantilizer__list li').first()).toBeVisible();

  return frame;
}

export const headingItem = (frame: Frame, text: string) => frame.locator('.semantilizer__list li', {hasText: text});
