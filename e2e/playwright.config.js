import { defineConfig } from '@playwright/test';

const env = {
  APP_ENV: 'local', APP_DEBUG: 'false', APP_URL: 'http://127.0.0.1:8089',
  DB_CONNECTION: 'sqlite', DB_DATABASE: '/tmp/leadflow-e2e.sqlite', QUEUE_CONNECTION: 'database', MAIL_MAILER: 'log',
  PHP_CLI_SERVER_WORKERS: '4',
};

export default defineConfig({
  testDir: '.',
  timeout: 60_000,
  workers: 1,
  use: { baseURL: env.APP_URL, launchOptions: process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {} },
  webServer: {
    command: 'cd .. && rm -f /tmp/leadflow-e2e.sqlite && touch /tmp/leadflow-e2e.sqlite && php artisan migrate --force && exec php artisan serve --port=8089 --no-reload',
    url: env.APP_URL + '/up', env: { ...process.env, ...env },
  },
});
