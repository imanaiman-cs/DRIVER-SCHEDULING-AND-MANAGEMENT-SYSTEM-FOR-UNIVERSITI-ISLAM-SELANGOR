#!/usr/bin/env node
// node docs/storyboard-uc/capture.js [UC002 UC003 ...]  (needs the app on http://127.0.0.1:8080 with the demo data)
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');
const { extract } = require('./lib/extract.js');
const scenarios = require('./scenarios.js');
const { BASE } = scenarios;

const ACCOUNTS = { hod4: ['hos004', 'hos004@uis'], staff3: ['stf003', 'staff003@uis'], drv: ['drv009', 'driver009@uis'], drv15: ['drv005', 'driver005@uis'], none: ['', ''], aa: ['3304', 'admin123'], hoa: ['1109', 'head001@uis'], hod: ['hos002', 'hos002@uis'], staff: ['stf001', 'staff001@uis'], staff2: ['stf002', 'staff002@uis'], driver: null };
const only = process.argv.slice(2);

async function login(browser, id, pw) {
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await ctx.route(/cdnjs|googleapis|gstatic/, (r) => r.abort());
  const page = await ctx.newPage();
  await page.goto(BASE + 'login.php');
  await page.fill('#username', id); await page.fill('#password', pw);
  await page.click('button:has-text("Sign In")'); await page.waitForLoadState('load');
  await ctx.storageState({ path: path.join(__dirname, `.state-${id}.json`) });
  await ctx.close();
  return path.join(__dirname, `.state-${id}.json`);
}

(async () => {
  const browser = await chromium.launch();
  const states = {};
  const keys = Object.keys(scenarios).filter((k) => k !== 'BASE' && scenarios[k].run && (!only.length || only.some((u) => k.startsWith(u))));
  for (const key of keys) {
    const sc = scenarios[key];
    const acct = sc.account || ACCOUNTS[sc.role];
    if (!acct) throw new Error(`${key}: unknown role ${sc.role}`);
    if (acct[0] && !states[acct[0]]) states[acct[0]] = await login(browser, acct[0], acct[1]);
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, ...(acct[0] ? { storageState: states[acct[0]] } : {}), reducedMotion: 'reduce' });
    await ctx.route(/cdnjs|googleapis|gstatic/, (r) => r.abort());
    const page = await ctx.newPage();
    const go = async (u) => { await page.goto(BASE + u); await page.waitForLoadState('load'); };
    const H = { click: async (t, sel = 'a,button') => { await page.locator(sel).filter({ hasText: t }).first().click(); await page.waitForTimeout(700); } };
    try {
      const label = await sc.run(page, go, H);
      await page.waitForTimeout(300);
      const url = typeof label === 'string' ? label : page.url().replace(BASE, '');
      const shapes = await extract(page);
      const rnd = (v) => (typeof v === 'number' ? Math.round(v * 10) / 10 : v);
      fs.writeFileSync(path.join(__dirname, 'captures', key + '.json'), JSON.stringify({ key, url, shapes: shapes.map((s) => Object.fromEntries(Object.entries(s).map(([k, v]) => [k, rnd(v)]))) }));
      console.log(`captured ${key} (${shapes.length} shapes) ${url}`);
    } catch (e) { console.error(`FAILED ${key}: ${e.message.split('\n')[0]}`); process.exitCode = 1; }
    await ctx.close();
  }
  await browser.close();
})();
