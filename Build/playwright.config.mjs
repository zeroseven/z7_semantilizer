import {defineConfig, devices} from '@playwright/test';

// End-to-end tests against the DDEV instances (ddev start && ddev setup all). The tests share the databases,
// so they run one after another.
export default defineConfig({
  testDir: '../Tests/E2E',
  outputDir: '../test-results',
  fullyParallel: false,
  workers: 1,
  reporter: [['list']],
  timeout: 60_000,
  use: {
    ...devices['Desktop Chrome'],
    ignoreHTTPSErrors: true,
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
  },
  projects: ['12', '13', '14'].map(major => ({
    name: `TYPO3 ${major}`,
    use: {baseURL: `https://v${major}.z7-semantilizer.ddev.site/`},
    metadata: {major},
  })),
});
