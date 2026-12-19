#!/usr/bin/env node
// node docs/storyboard/build.js [data.json]  ->  docs/storyboard/out/*.svg|png, DSMS_Storyboards.pdf, DSMS_Storyboards.drawio
const fs = require('node:fs');
const path = require('node:path');
const { validate } = require('./lib/validate.js');
const { layoutStoryboard } = require('./lib/shapes.js');
const { toSvg } = require('./lib/svg.js');

const root = path.resolve(__dirname, '../..');
const out = path.join(__dirname, 'out');
const dataFile = process.argv[2] || path.join(__dirname, 'storyboards.json');
const slug = (s) => s.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');

async function main() {
  const data = JSON.parse(fs.readFileSync(dataFile, 'utf8'));
  const errors = validate(data, root);
  if (errors.length) { console.error(errors.join('\n')); process.exit(1); }
  const layouts = data.storyboards.map((sb) => layoutStoryboard(sb));   // throws with storyboard/panel number
  const svgs = layouts.map(toSvg);
  fs.mkdirSync(out, { recursive: true });
  for (const f of fs.readdirSync(out)) fs.unlinkSync(path.join(out, f));
  const names = data.storyboards.map((sb) => `storyboard-${String(sb.id).padStart(2, '0')}-${slug(sb.title)}`);
  svgs.forEach((svg, i) => fs.writeFileSync(path.join(out, names[i] + '.svg'), svg));

  const { chromium } = require('playwright');
  const browser = await chromium.launch();
  try {
    const ctx = await browser.newContext({ viewport: { width: 1920, height: 1380 }, deviceScaleFactor: 2 });
    const page = await ctx.newPage();
    for (let i = 0; i < svgs.length; i++) {
      await page.setContent(`<body style="margin:0">${svgs[i]}</body>`);
      await page.screenshot({ path: path.join(out, names[i] + '.png'), clip: { x: 0, y: 0, width: 1920, height: 1380 } });
    }
    await page.setContent(`<style>@page{size:1920px 1380px;margin:0}body{margin:0}.p{width:1920px;height:1380px;page-break-after:always;overflow:hidden}svg{display:block}</style>`
      + svgs.map((s) => `<div class="p">${s}</div>`).join(''));
    await page.pdf({ path: path.join(out, 'DSMS_Storyboards.pdf'), width: '1920px', height: '1380px', printBackground: true });
  } finally { await browser.close(); }

  if (fs.existsSync(path.join(__dirname, 'lib', 'drawio.js'))) {
    const { toDrawio } = require('./lib/drawio.js');
    fs.writeFileSync(path.join(out, 'DSMS_Storyboards.drawio'), toDrawio(layouts, data.storyboards.map((sb) => `${sb.id}. ${sb.title}`)));
  }
  console.log(`built ${svgs.length} storyboards into ${path.relative(root, out)}`);
}
main().catch((e) => { console.error(e.message || e); process.exit(1); });
