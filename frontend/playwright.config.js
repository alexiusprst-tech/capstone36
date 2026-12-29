import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  // Suite resmi berbasis test case; spec legacy di luar folder ini tidak ikut dijalankan.
  testDir: './tests/ui/testcase-suite',
  globalTeardown: './tests/ui/global-teardown.js',
  fullyParallel: true,
  // Satu server SQLite bersama: default 1 worker untuk mencegah flake; override via PLAYWRIGHT_WORKERS.
  workers: process.env.PLAYWRIGHT_WORKERS ? Number(process.env.PLAYWRIGHT_WORKERS) : 1,
  retries: 0,
  timeout: 30000,
  reporter: [['list'], ['html', { open: 'never' }]],
  use: {
    baseURL: 'http://localhost:5174',
    channel: process.env.PLAYWRIGHT_CHANNEL || (process.platform === 'win32' ? 'msedge' : undefined),
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
  },
  projects: [
    { name: 'desktop', use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 1000 } } },
    { name: 'mobile', use: { ...devices['Desktop Chrome'], viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } },
  ],
  webServer: {
    command: 'node scripts/ui-test-server.mjs',
    url: 'http://localhost:5174/login',
    reuseExistingServer: false,
    timeout: 120000,
    env: {
      ...process.env,
      UI_TEST_MANUAL_DEMO: process.env.UI_TEST_MANUAL_DEMO ?? '1',
    },
  },
});
