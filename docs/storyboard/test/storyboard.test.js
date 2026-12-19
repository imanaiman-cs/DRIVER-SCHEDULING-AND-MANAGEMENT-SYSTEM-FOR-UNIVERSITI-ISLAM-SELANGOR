const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const { validate } = require('../lib/validate.js');
const root = path.resolve(__dirname, '../../..');
const real = require('../storyboards.json');
const clone = (o) => JSON.parse(JSON.stringify(o));

test('the real storyboards.json is valid', () => {
  assert.deepStrictEqual(validate(real, root), []);
});
test('10 storyboards with the planned panel counts', () => {
  assert.deepStrictEqual(real.storyboards.map((s) => s.panels.length), [4, 5, 4, 5, 4, 5, 5, 4, 4, 4]);
});
test('unknown component is reported with storyboard and panel number', () => {
  const d = clone(real); d.storyboards[2].panels[1].screen.push({ c: 'foo' });
  assert.ok(validate(d, root).includes("storyboard 3 panel 2: unknown component 'foo'"));
});
test('missing page file is reported', () => {
  const d = clone(real); d.storyboards[0].panels[0].page = 'nope/missing.php';
  assert.ok(validate(d, root).some((e) => e.startsWith('storyboard 1 panel 1: page not found')));
});
test('panel count must be 4 or 5', () => {
  const d = clone(real); d.storyboards[0].panels.pop(); d.storyboards[0].panels.pop();
  assert.ok(validate(d, root).some((e) => e.startsWith('storyboard 1: needs 4 or 5 panels')));
});
test('phone frame only for storyboard 6', () => {
  const d = clone(real); d.storyboards[0].frame = 'phone';
  assert.ok(validate(d, root).some((e) => e.startsWith('storyboard 1: phone frame')));
});

// ---- Task 2: layout ----
const { layoutStoryboard, wrap } = require('../lib/shapes.js');
const bounds = (s) => {
  if (s.t === 'arrow') return s.points.map(([x, y]) => [x, y, x, y]).reduce((a, b) => [Math.min(a[0], b[0]), Math.min(a[1], b[1]), Math.max(a[2], b[2]), Math.max(a[3], b[3])]);
  if (s.t === 'line') return [Math.min(s.x1, s.x2), Math.min(s.y1, s.y2), Math.max(s.x1, s.x2), Math.max(s.y1, s.y2)];
  if (s.t === 'text' && s.anchor === 'middle') return [s.x - (s.w || 0) / 2, s.y, s.x + (s.w || 0) / 2, s.y];
  return [s.x, s.y, s.x + (s.w || 0), s.y + (s.h || 0)];
};

test('wrap never exceeds maxChars except for one unbreakable word', () => {
  const lines = wrap('The Head of Department sees requests waiting for approval and decides', 24);
  assert.ok(lines.length > 1 && lines.every((l) => l.length <= 24));
  assert.deepStrictEqual(wrap('Supercalifragilisticexpialidocious', 10), ['Supercalifragilisticexpialidocious']);
});
test('every storyboard lays out inside the 1920x1380 canvas', () => {
  for (const sb of real.storyboards) {
    const L = layoutStoryboard(sb);
    assert.deepStrictEqual([L.width, L.height], [1920, 1380]);
    for (const s of L.shapes) {
      const [x1, y1, x2, y2] = bounds(s);
      assert.ok(x1 >= 0 && y1 >= 0 && x2 <= 1920 && y2 <= 1380, `storyboard ${sb.id}: ${JSON.stringify(s).slice(0, 80)} outside canvas`);
    }
  }
});
test('4-panel storyboards are centred', () => {
  const L = layoutStoryboard(real.storyboards[0]);
  const frames = L.shapes.filter((s) => s.t === 'rect' && s.role === 'frame');
  assert.strictEqual(frames.length, 4);
  assert.strictEqual(frames[0].x, 1920 - (frames[3].x + frames[3].w));
});
test('one blue label per gap between panels', () => {
  assert.strictEqual(layoutStoryboard(real.storyboards[1]).shapes.filter((s) => s.t === 'label').length, 4);
  assert.strictEqual(layoutStoryboard(real.storyboards[0]).shapes.filter((s) => s.t === 'label').length, 3);
});
test('unknown component fails with storyboard and panel number', () => {
  const d = clone(real.storyboards[2]); d.panels[1].screen.push({ c: 'foo' });
  assert.throws(() => layoutStoryboard(d), /storyboard 3 panel 2: unknown component 'foo'/);
});
test('content that does not fit the frame fails loudly', () => {
  const d = clone(real.storyboards[0]); d.panels[0].screen = Array(12).fill({ c: 'image' });
  assert.throws(() => layoutStoryboard(d), /storyboard 1 panel 1: content does not fit/);
});
test('long description wraps into several text lines inside the panel width', () => {
  const d = clone(real.storyboards[0]);
  d.panels[0].desc = 'x '.repeat(45).trim();
  const L = layoutStoryboard(d);
  const frame = L.shapes.find((s) => s.role === 'frame');
  const desc = L.shapes.filter((s) => s.t === 'text' && s.role === 'desc' && s.panel === 1);
  assert.ok(desc.length > 1);
  assert.ok(desc.every((s) => s.x >= frame.x && s.x <= frame.x + frame.w));
});

// ---- Task 3: SVG, PNG, PDF ----
const fs = require('node:fs');
const { chromium } = require('playwright');
const { toSvg } = require('../lib/svg.js');
const { execFileSync } = require('node:child_process');
const OUT = path.join(__dirname, '..', 'out');

test('toSvg has the canvas viewBox and escapes special characters', async () => {
  const L = layoutStoryboard(real.storyboards[0]);
  L.shapes.push({ t: 'text', x: 10, y: 10, w: 0, text: 'A & B <x> "q"', size: 12, weight: 'normal', anchor: 'start', fill: '#000' });
  const svg = toSvg(L);
  assert.ok(svg.includes('viewBox="0 0 1920 1380"'));
  assert.ok(svg.includes('A &amp; B &lt;x&gt; &quot;q&quot;'));
  assert.ok(!svg.includes('<x>'));
  const b = await chromium.launch(); const pg = await b.newPage();
  const bad = await pg.evaluate((s) => new DOMParser().parseFromString(s, 'image/svg+xml').querySelector('parsererror') !== null, svg);
  await b.close();
  assert.strictEqual(bad, false, 'svg must be well-formed XML');
});
test('build writes 10 PNGs and a 10-page PDF', () => {
  execFileSync('node', [path.join(__dirname, '..', 'build.js')], { stdio: 'pipe' });
  const pngs = fs.readdirSync(OUT).filter((f) => /^storyboard-\d\d-.*\.png$/.test(f));
  assert.strictEqual(pngs.length, 10);
  assert.ok(pngs.every((f) => fs.statSync(path.join(OUT, f)).size > 5000));
  const pdf = fs.readFileSync(path.join(OUT, 'DSMS_Storyboards.pdf'), 'latin1');
  assert.strictEqual((pdf.match(/\/Type\s*\/Page(?![a-z])/g) || []).length, 10);
});
test('build fails with every validation error and draws nothing', () => {
  const tmp = path.join(__dirname, 'bad.json');
  const d = clone(real); d.storyboards[0].panels[0].screen.push({ c: 'foo' });
  fs.writeFileSync(tmp, JSON.stringify(d));
  try {
    assert.throws(() => execFileSync('node', [path.join(__dirname, '..', 'build.js'), tmp], { stdio: 'pipe' }), (e) => /storyboard 1 panel 1: unknown component 'foo'/.test(String(e.stderr)));
  } finally { fs.unlinkSync(tmp); }
});

// ---- Task 4: draw.io ----
const { toDrawio } = require('../lib/drawio.js');
const inspect = async (xml) => {
  const b = await chromium.launch(); const pg = await b.newPage();
  const r = await pg.evaluate((s) => {
    const d = new DOMParser().parseFromString(s, 'application/xml');
    if (d.querySelector('parsererror')) return { bad: true };
    return {
      bad: false,
      diagrams: [...d.querySelectorAll('diagram')].map((g) => ({
        name: g.getAttribute('name'),
        ids: [...g.querySelectorAll('mxCell')].map((c) => c.getAttribute('id')),
        values: [...g.querySelectorAll('mxCell')].map((c) => c.getAttribute('value') || '').filter(Boolean),
      })),
    };
  }, xml);
  await b.close(); return r;
};
test('drawio: 10 well-formed pages named after the storyboards, unique ids', async () => {
  const layouts = real.storyboards.map(layoutStoryboard);
  const r = await inspect(toDrawio(layouts, real.storyboards.map((s) => `${s.id}. ${s.title}`)));
  assert.strictEqual(r.bad, false);
  assert.strictEqual(r.diagrams.length, 10);
  assert.strictEqual(r.diagrams[0].name, '1. Register and sign in');
  for (const g of r.diagrams) assert.strictEqual(new Set(g.ids).size, g.ids.length, 'ids unique in ' + g.name);
});
test('drawio: special characters are escaped and every text shape becomes a text cell', async () => {
  const L = layoutStoryboard(real.storyboards[0]);
  L.shapes.push({ t: 'text', x: 10, y: 10, w: 0, text: 'A & B <x> "q"', size: 12, weight: 'normal', anchor: 'start', fill: '#000' });
  const r = await inspect(toDrawio([L], ['x & <y>']));
  assert.strictEqual(r.bad, false);
  assert.strictEqual(r.diagrams[0].name, 'x & <y>');
  assert.ok(r.diagrams[0].values.includes('A & B <x> "q"'));
  assert.strictEqual(r.diagrams[0].values.length, L.shapes.filter((s) => s.t === 'text').length);
});
test('build writes the .drawio file with 10 pages', () => {
  execFileSync('node', [path.join(__dirname, '..', 'build.js')], { stdio: 'pipe' });
  const x = fs.readFileSync(path.join(OUT, 'DSMS_Storyboards.drawio'), 'utf8');
  assert.strictEqual((x.match(/<diagram /g) || []).length, 10);
  assert.ok(x.includes('Storyboard 1: Register and sign in'));
});

// ---- Task 5: QA regressions ----
test('blue label words fit inside their label box', () => {
  for (const sb of real.storyboards) {
    const L = layoutStoryboard(sb);
    const labels = L.shapes.filter((s) => s.t === 'label');
    const words = L.shapes.filter((s) => s.role === 'labeltext');
    for (const w of words) {
      const box = labels.find((l) => w.x > l.x && w.x < l.x + l.w);
      assert.ok(box, 'label text has a box');
      assert.ok(w.text.length * w.size * 0.55 <= box.w - 8, `storyboard ${sb.id}: "${w.text}" does not fit its label`);
    }
  }
});
test('tab captions fit their tab', () => {
  for (const sb of real.storyboards) for (const [i, p] of sb.panels.entries()) for (const c of p.screen) {
    if (c.c === 'tabs') c.items.forEach((t) => assert.ok(t.length * 11 * 0.55 <= (270 - 28) / c.items.length - 4, `storyboard ${sb.id} panel ${i + 1}: tab "${t}" is too long`));
  }
});
