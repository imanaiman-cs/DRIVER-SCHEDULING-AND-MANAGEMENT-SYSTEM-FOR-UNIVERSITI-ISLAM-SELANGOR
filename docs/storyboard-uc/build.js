#!/usr/bin/env node
// node docs/storyboard-uc/build.js [UC002 ...]  ->  docs/storyboard-uc/out/ (SVG, PNG per use case, one PDF, one .drawio)
const fs = require('node:fs');
const path = require('node:path');
const { layoutUseCase } = require('./lib/compose.js');
const { toSvg } = require('../storyboard/lib/svg.js');
const { toDrawio } = require('../storyboard/lib/drawio.js');

const out = path.join(__dirname, 'out');
const only = process.argv.slice(2);
const all = JSON.parse(fs.readFileSync(path.join(__dirname, 'usecases.json'), 'utf8'));
const list = all.filter((u) => !only.length || only.includes(u.id));

(async () => {
  const caps = {};
  for (const f of fs.readdirSync(path.join(__dirname, 'captures'))) { const c = JSON.parse(fs.readFileSync(path.join(__dirname, 'captures', f), 'utf8')); caps[c.key] = c; }
  const layouts = list.map((u) => layoutUseCase(u, caps));
  const svgs = layouts.map(toSvg);
  fs.mkdirSync(out, { recursive: true });
  if (!only.length) for (const f of fs.readdirSync(out)) fs.unlinkSync(path.join(out, f));
  const names = list.map((u) => `${u.id}-${u.title.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/-$/, '')}`);
  svgs.forEach((s, i) => fs.writeFileSync(path.join(out, names[i] + '.svg'), s));
  const { chromium } = require('playwright');
  const b = await chromium.launch();
  try {
    const ctx = await b.newContext({ deviceScaleFactor: 2, viewport: { width: 1920, height: 1000 } });
    const page = await ctx.newPage();
    for (let i = 0; i < svgs.length; i++) {
      await page.setViewportSize({ width: 1920, height: layouts[i].height });
      await page.setContent(`<body style="margin:0">${svgs[i]}</body>`);
      await page.screenshot({ path: path.join(out, names[i] + '.png'), clip: { x: 0, y: 0, width: 1920, height: layouts[i].height } });
    }
    if (!only.length) {
      await page.setContent('<style>@page{margin:0}body{margin:0}.p{page-break-after:always}svg{display:block}</style>' + svgs.map((s, i) => `<div class="p" style="width:1920px;height:${layouts[i].height}px">${s}</div>`).join(''));
      await page.pdf({ path: path.join(out, 'DSMS_Use_Case_Storyboards.pdf'), width: '1920px', height: Math.max(...layouts.map((l) => l.height)) + 'px', printBackground: true });
    }
  } finally { await b.close(); }
  if (!only.length) fs.writeFileSync(path.join(out, 'DSMS_Use_Case_Storyboards.drawio'), toDrawio(layouts, list.map((u) => `${u.id} ${u.title}`)));
  console.log(`built ${list.length} use case storyboards`);
})().catch((e) => { console.error(e.message); process.exit(1); });
