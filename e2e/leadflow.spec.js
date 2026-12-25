import { expect, test } from '@playwright/test';

const shots = '../docs/screenshots';
const errors = [];
let page;

test.describe.configure({ mode: 'serial' });
test.beforeAll(async ({ browser }) => {
  page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
  // Failed requests with a 4xx status are expected in places (validation); anything else is a bug.
  page.on('console', (m) => m.type() === 'error' && !m.text().includes('status of 4') && errors.push(m.text()));
  page.on('pageerror', (e) => errors.push(e.message));
});
test.afterEach(async ({}, info) => {
  if (info.status === info.expectedStatus || !page) return;
  console.log('FAILED AT', page.url());
  console.log((await page.locator('body').innerText()).slice(0, 2000));
  console.log('PAGE ERRORS', JSON.stringify(errors));
});

const nav = (name) => page.locator('.nav').getByRole('link', { name, exact: true }).click();
const password = 'a-long-demo-password1';

test('register an organization and see an empty dashboard', async () => {
  await page.goto('/');
  await page.getByRole('button', { name: 'New here? Create an account' }).click();
  await page.getByLabel('Your name').fill('Demo Admin');
  await page.getByLabel('Organization name').fill('Demo Traders');
  await page.getByLabel('Email').fill('demo@example.com');
  await page.getByLabel(/^Password/).fill(password);
  await page.getByLabel('Repeat password').fill(password);
  await page.getByRole('button', { name: 'Create account' }).click();
  await expect(page.locator('.stat', { hasText: 'Total leads' })).toContainText('0');
});

test('create a lead, tag it, add a follow-up and convert it', async () => {
  await nav('Leads');
  await page.getByRole('button', { name: 'New lead' }).click();
  const form = page.locator('form.form');
  await form.getByLabel('Name', { exact: true }).fill('Priya Sharma');
  await form.getByLabel('Company').fill('Hillview Resorts');
  await form.getByLabel('Email').fill('priya@example.com');
  await form.getByLabel('Phone').fill('+91 98765 43210');
  await form.getByLabel('Source').selectOption('referral');
  await form.getByLabel('Estimated value').fill('120000');
  await form.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Priya Sharma' })).toBeVisible();
  await expect(page.getByText('Lead score: 65')).toBeVisible();

  page.once('dialog', (d) => d.accept('hot, hotel'));
  await page.getByRole('button', { name: 'Tags' }).click();
  await expect(page.locator('.tag', { hasText: 'hotel' })).toBeVisible();

  await page.getByRole('button', { name: 'Add task' }).click();
  await page.getByLabel('Title').fill('Call about the proposal');
  await page.getByLabel('Type').selectOption('follow_up');
  await page.getByLabel('Due').fill('2026-01-05T11:00');
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.locator('.tasks')).toContainText('overdue');
  await expect(page.getByText('Lead score: 75')).toBeVisible();

  await page.getByLabel('New note').fill('Wants a website and ads.');
  await page.getByRole('button', { name: 'Add note' }).click();
  await expect(page.getByText('Wants a website and ads.', { exact: true })).toBeVisible();
  await page.screenshot({ path: `${shots}/lead.png`, fullPage: true });

  await page.getByRole('button', { name: 'Convert', exact: true }).click();
  await page.locator('form', { hasText: 'Convert lead' }).getByRole('button', { name: 'Convert' }).click();
  await expect(page.getByText('Lead converted to a contact and a deal')).toBeVisible();
});

test('drag a deal across the pipeline and record why it was lost', async () => {
  await nav('Pipeline');
  const deal = page.locator('.deal', { hasText: 'Hillview Resorts' });
  await expect(page.locator('section[aria-label="New"]')).toContainText('Hillview Resorts');
  await deal.dragTo(page.locator('section[aria-label="Proposal"]'));
  await expect(page.locator('section[aria-label="Proposal"]')).toContainText('Hillview Resorts');
  await expect(page.getByText(/Weighted value/)).toContainText('₹72,000');
  await page.screenshot({ path: `${shots}/pipeline.png` });

  page.once('dialog', (d) => d.accept('Chose another agency'));
  await page.getByLabel('Move Hillview Resorts').selectOption({ label: 'Lost' });
  await expect(page.locator('section[aria-label="Lost"]')).toContainText('Hillview Resorts');
  await page.getByLabel('Move Hillview Resorts').selectOption({ label: 'Negotiation' });
  await expect(page.locator('section[aria-label="Negotiation"]')).toContainText('Hillview Resorts');
});

test('import a CSV, seeing what was rejected', async () => {
  await nav('Import');
  const csv = 'Name,Email,Company,Source,Estimated value\nAmit Roy,amit@example.com,Teesta Foods,website,40000\nSunita Das,not-an-email,,phone,\nPriya again,priya@example.com,,,\nRahul Sen,rahul@example.com,Sen Jewellers,advertisement,75000\n';
  await page.getByLabel('CSV file').setInputFiles({ name: 'leads.csv', mimeType: 'text/csv', buffer: Buffer.from(csv) });
  await page.getByRole('button', { name: 'Upload and preview' }).click();
  await page.getByRole('button', { name: 'Import', exact: true }).click();
  await expect(page.getByText('4 rows: 2 created, 0 updated, 1 skipped, 1 failed.')).toBeVisible();
  const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Download report of skipped and failed rows' }).click()]);
  expect(download.suggestedFilename()).toContain('report.csv');
});

test('search, filter, save a view, export and use the calendar', async () => {
  await nav('Search');
  await page.getByLabel('Search everything').fill('Teesta');
  await expect(page.getByRole('link', { name: 'Amit Roy' })).toBeVisible();

  await nav('Leads');
  await page.getByLabel('Source').selectOption('advertisement');
  await expect(page.locator('tbody tr')).toHaveCount(1);
  page.once('dialog', (d) => d.accept('From ads'));
  await page.getByRole('button', { name: 'Save view' }).click();
  await expect(page.getByText('View saved.')).toBeVisible();
  const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Export CSV' }).click()]);
  expect(download.suggestedFilename()).toContain('leads-');

  await nav('Tasks');
  await page.getByRole('button', { name: 'Calendar' }).click();
  await expect(page.locator('.calendar td.today')).toBeVisible();

  await nav('Dashboard');
  await expect(page.locator('.stat', { hasText: 'Total leads' })).toContainText('3');
  await expect(page.locator('.stat', { hasText: 'Converted leads' })).toContainText('1');
  await page.screenshot({ path: `${shots}/dashboard.png`, fullPage: true });
});

test('invite a read-only colleague who cannot change anything', async ({ browser }) => {
  await nav('Settings');
  await page.getByRole('button', { name: 'Members' }).click();
  await page.getByLabel('Email to invite').fill('viewer@example.com');
  await page.getByLabel('Role for invitation').selectOption('viewer');
  await page.getByRole('button', { name: 'Invite', exact: true }).click();
  const link = await page.locator('.note code').innerText();

  const other = await browser.newPage();
  await other.goto(link);
  await expect(other.getByText('You are invited to join Demo Traders.')).toBeVisible();
  await other.getByLabel('Your name').fill('Viewer');
  await other.getByLabel(/^Password/).fill(password);
  await other.getByLabel('Repeat password').fill(password);
  await other.getByRole('button', { name: 'Create account' }).click();
  await expect(other.getByText('Read only access')).toBeVisible();
  await other.locator('.nav').getByRole('link', { name: 'Leads' }).click();
  await expect(other.getByRole('link', { name: 'Amit Roy' })).toBeVisible();
  await expect(other.getByRole('button', { name: 'New lead' })).toHaveCount(0);
  await other.close();
});

test('every screen fits a phone and nothing errored', async () => {
  await page.setViewportSize({ width: 390, height: 844 });
  for (const route of ['', 'leads', 'leads/1', 'contacts', 'companies', 'deals', 'pipeline', 'tasks', 'import', 'search', 'notifications', 'settings']) {
    await page.goto('/#/' + route);
    await expect(page.locator('main h1')).toBeVisible();
    await page.waitForLoadState('networkidle');
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow, route).toBeLessThanOrEqual(1);
  }
  await page.goto('/#/');
  await expect(page.locator('.stat').first()).toBeVisible();
  await page.screenshot({ path: `${shots}/mobile.png` });
  expect(errors).toEqual([]);
});
