/*
 * Password Swordfish Project
 *
 * Takes screenshots of the interface for the README and the product page.
 * Runs against a local installation with English as its language and
 * e-mail transport "log" (see docs/INSTALL.md, "Local development").
 * Use a separate installation with invented data: never real addresses
 * or passwords on screenshots.
 *
 *   PSP_URL=http://127.0.0.1:8081 PSP_EMAIL=alex@example.com \
 *   PSP_PASSWORD=… PSP_MAIL_LOG=/path/to/storage/logs/mail.log \
 *   PSP_SEED=1 node tests/screenshots.js
 *
 * PSP_SEED=1 first creates demo data (profiles, history, bookmarks,
 * invited users); run it once per fresh installation. PSP_OUT sets the
 * output folder (default docs/images/screenshots). Needs Playwright with
 * Chrome; PSP_PLAYWRIGHT can point to the Playwright module.
 *
 * Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
 * additional terms (AGPL section 7) and the terms for the logos: NOTICE
 */
'use strict';

const fs = require('fs');
const path = require('path');
const { chromium } = require(process.env.PSP_PLAYWRIGHT || 'playwright');

const BASE = (process.env.PSP_URL || 'http://127.0.0.1:8080').replace(/\/$/, '');
const EMAIL = process.env.PSP_EMAIL;
const PASSWORD = process.env.PSP_PASSWORD;
const MAIL_LOG = process.env.PSP_MAIL_LOG || path.join(__dirname, '..', 'storage', 'logs', 'mail.log');
const OUT = process.env.PSP_OUT || path.join(__dirname, '..', 'docs', 'images', 'screenshots');
const SEED = process.env.PSP_SEED === '1';

const DESKTOP = { viewport: { width: 1280, height: 800 }, deviceScaleFactor: 2 };
const MOBILE = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 3, isMobile: true, hasTouch: true };

if (!EMAIL || !PASSWORD) {
  console.error('Set PSP_EMAIL and PSP_PASSWORD (see the comment at the top).');
  process.exit(1);
}

/** Latest six-digit login code in the mail log. */
function lastCode() {
  const codes = fs.readFileSync(MAIL_LOG, 'utf8').match(/^ {4}(\d{6})$/gm) || [];
  if (!codes.length) { throw new Error('No login code in ' + MAIL_LOG); }
  return codes[codes.length - 1].trim();
}

async function submit(page, locator) {
  await Promise.all([page.waitForNavigation(), locator.click()]);
}

async function login(page) {
  await page.goto(BASE + '/login');
  await page.fill('#email', EMAIL);
  await page.fill('#password', PASSWORD);
  await submit(page, page.locator('form button[type=submit]').first());
  if (page.url().includes('/login/code')) {
    await page.fill('#code', lastCode());
    await submit(page, page.locator('form button[type=submit]').first());
  }
}

/** Hides passing notices so they do not end up on a screenshot. */
async function settle(page) {
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => {
    document.querySelectorAll('.snackbar').forEach((el) => { el.style.display = 'none'; });
    if (document.activeElement) { document.activeElement.blur(); }
  });
  await page.waitForTimeout(300);
}

async function shot(page, name, opts = {}) {
  await settle(page);
  const file = path.join(OUT, name + '.png');
  await page.screenshot({ path: file, fullPage: !!opts.fullPage });
  console.log('  ' + path.relative(process.cwd(), file));
}

/** Demo data: everything invented, addresses only at example.com. */
async function seed(page) {
  console.log('Creating demo data …');
  // Account language English, so all screenshots show English texts.
  await page.goto(BASE + '/account');
  await page.selectOption('#a-lang', 'en');
  await submit(page, page.locator('form:has(#a-lang) button[type=submit]').first());

  for (const [name, short] of [['Wi-Fi', 'wifi'], ['Online banking', 'bank']]) {
    await page.goto(BASE + '/profiles');
    await page.fill('#p-name', name);
    await page.fill('#p-short', short);
    await submit(page, page.locator('form:has(#p-name) button[type=submit]').first());
  }

  // History: single passwords and one group, created by the generator itself.
  await page.goto(BASE + '/');
  await page.waitForSelector('#pw-output:not(:empty)');
  const saveUrl = await page.getAttribute('#generator', 'data-save-url');
  for (let i = 0; i < 6; i++) {
    await page.click('#gen-refresh');
    const pw = (await page.textContent('#pw-output')).trim();
    await page.evaluate(([url, value]) => window.PspApp.postJson(url, { passwords: [value] }), [saveUrl, pw]);
  }
  const group = await page.$$eval('#pw-list li > span', (els) => els.slice(0, 5).map((el) => el.textContent.trim()));
  if (group.length) {
    await page.evaluate(([url, list]) => window.PspApp.postJson(url, { passwords: list }), [saveUrl, group]);
  }

  for (const [name, lock] of [['Office Wi-Fi', false], ['Home router', true]]) {
    await page.goto(BASE + '/bookmarks');
    await page.fill('#b-name', name);
    if (lock) { await page.check('form:has(#b-name) input[name=device_lock]'); }
    await submit(page, page.locator('form:has(#b-name) button[type=submit]').first());
  }

  for (const [email, name] of [['sam@example.com', 'Sam Taylor'], ['jordan@example.com', 'Jordan Lee']]) {
    await page.goto(BASE + '/admin/users');
    await page.fill('#i-email', email);
    await page.fill('#i-name', name);
    await submit(page, page.locator('form:has(#i-email) button[type=submit]').first());
  }
}

/**
 * Link of a bookmark without device lock (the demo bookmark "Office Wi-Fi"
 * if it exists), fetched the same way as "Show link".
 */
async function bookmarkUrl(page) {
  await page.goto(BASE + '/bookmarks');
  const demo = page.locator('.bm-card', { hasText: 'Office Wi-Fi' }).locator('button[data-bookmark-link]');
  const button = (await demo.count()) ? demo.first() : page.locator('button[data-bookmark-link]').first();
  if (!(await button.count())) { return null; }
  const action = await button.getAttribute('data-bookmark-link');
  if (!action) { return null; }
  const data = await page.evaluate((url) => window.PspApp.postJson(url, {}), action);
  return data && data.url;
}

async function pages(page, prefix, mobile) {
  await page.goto(BASE + '/');
  await page.waitForSelector('#pw-output:not(:empty)');
  await shot(page, prefix + 'generator');
  if (!mobile) {
    await page.click('button[data-mode=memorable]');
    await page.waitForSelector('#pw-output:not(:empty)');
    await shot(page, prefix + 'generator-memorable');
    await page.click('button[data-mode=random]');
  }
  await page.goto(BASE + '/history');
  await shot(page, prefix + 'history');
  await page.goto(BASE + '/bookmarks');
  await shot(page, prefix + 'bookmarks');
  const url = await bookmarkUrl(page);
  if (url) {
    await page.goto(url);
    await page.waitForTimeout(800);
    await shot(page, prefix + 'bookmark-page');
  }
  if (mobile) { return; }
  await page.goto(BASE + '/profiles');
  await shot(page, prefix + 'profiles');
  await page.goto(BASE + '/account');
  await shot(page, prefix + 'account');
  await page.goto(BASE + '/admin/users');
  await shot(page, prefix + 'admin-users');
  await page.goto(BASE + '/admin/settings');
  await shot(page, prefix + 'admin-settings');
  await page.goto(BASE + '/about');
  await shot(page, prefix + 'about');
}

(async () => {
  fs.mkdirSync(OUT, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome' });
  try {
    // Pages before signing in.
    for (const [prefix, device] of [['desktop-', DESKTOP], ['mobile-', MOBILE]]) {
      const ctx = await browser.newContext(device);
      const page = await ctx.newPage();
      console.log(prefix + 'public');
      await page.goto(BASE + '/login');
      await shot(page, prefix + 'login');
      const res = await page.goto(BASE + '/generate');
      if (res && res.status() === 200) {
        await page.waitForSelector('#pw-output:not(:empty)');
        await shot(page, prefix + 'public-generator');
      }
      await ctx.close();
    }

    const desktop = await browser.newContext(DESKTOP);
    const page = await desktop.newPage();
    await login(page);
    if (SEED) { await seed(page); }
    console.log('desktop');
    await pages(page, 'desktop-', false);

    // Phone: same session, so no second login code is needed.
    const mobile = await browser.newContext({ ...MOBILE, storageState: await desktop.storageState() });
    console.log('mobile');
    await pages(await mobile.newPage(), 'mobile-', true);
  } finally {
    await browser.close();
  }
})().catch((err) => { console.error(err); process.exit(1); });
