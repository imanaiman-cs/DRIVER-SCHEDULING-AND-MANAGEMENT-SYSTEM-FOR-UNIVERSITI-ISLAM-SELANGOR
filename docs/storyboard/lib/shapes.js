// Turns storyboard data into neutral drawing primitives (see the plan): rect, line, text, xbox, arrow, label.
const { COMPONENTS } = require('./validate.js');

const W = 1920, H = 1380, PW = 270, PH = 420, GAP = 112, PY = 330;
const INK = '#333333', GREY = '#d9d9d9', BLUE = '#0A9BDC', MUTED = '#666666';
const FOOTER = 'Universiti Islam Selangor - Driver Scheduling and Management System';

/** Word-wrap; a single word longer than maxChars stays on its own line. */
function wrap(text, maxChars) {
  const lines = []; let cur = '';
  for (const word of String(text).split(/\s+/).filter(Boolean)) {
    if (cur && (cur + ' ' + word).length > maxChars) { lines.push(cur); cur = word; }
    else cur = cur ? cur + ' ' + word : word;
  }
  if (cur) lines.push(cur);
  return lines;
}

const rect = (x, y, w, h, o = {}) => ({ t: 'rect', x, y, w, h, r: 0, fill: '#ffffff', stroke: INK, sw: 2, ...o });
const line = (x1, y1, x2, y2, o = {}) => ({ t: 'line', x1, y1, x2, y2, stroke: INK, sw: 2, ...o });
const text = (x, y, s, o = {}) => ({ t: 'text', x, y, w: o.w || 0, text: s, size: 12, weight: 'normal', anchor: 'middle', fill: INK, ...o });

/** Each component draws at (x, y) within width w and returns { shapes, h }. */
const DRAW = {
  nav: (x, y, w) => ({ h: 36, shapes: [rect(x, y, w, 26, { r: 4 }), line(x + 8, y + 13, x + 56, y + 13), line(x + w - 40, y + 13, x + w - 8, y + 13)] }),
  title: (x, y, w) => ({ h: 24, shapes: [line(x, y + 8, x + w * 0.55, y + 8, { sw: 5 })] }),
  form: (x, y, w, c) => {
    const shapes = []; let h = 0;
    for (const f of c.fields) { shapes.push(text(x, y + h + 11, f, { anchor: 'start', fill: MUTED }), rect(x, y + h + 16, w, 20, { r: 3, sw: 1.5 })); h += 44; }
    return { h, shapes };
  },
  button: (x, y, w, c) => ({ h: 36, shapes: [rect(x, y, w * 0.62, 28, { r: 8, fill: '#f2f2f2' }), text(x + w * 0.31, y + 19, c.text, { weight: 'bold', size: 13 })] }),
  table: (x, y, w, c) => {
    const n = c.cols.length, cw = w / n, shapes = [rect(x, y, w, 22, { fill: '#f2f2f2', sw: 1.5 })];
    c.cols.forEach((col, i) => shapes.push(text(x + cw * i + cw / 2, y + 15, col, { size: 11, weight: 'bold' })));
    for (let r = 0; r < c.rows; r++) {
      const ry = y + 22 + r * 20;
      shapes.push(line(x, ry + 20, x + w, ry + 20, { sw: 1, stroke: GREY }));
      for (let i = 0; i < n; i++) shapes.push(line(x + cw * i + 8, ry + 10, x + cw * i + cw - 8, ry + 10, { sw: 3, stroke: GREY }));
    }
    return { h: 22 + c.rows * 20 + 10, shapes };
  },
  list: (x, y, w, c) => {
    const shapes = [];
    for (let r = 0; r < c.rows; r++) shapes.push(rect(x, y + r * 24 + 3, 16, 16, { r: 8, sw: 1.5 }), line(x + 26, y + r * 24 + 11, x + w - 6, y + r * 24 + 11, { sw: 3, stroke: '#999999' }));
    return { h: c.rows * 24 + 10, shapes };
  },
  card: (x, y, w, c) => {
    const lines = wrap(c.text, 26), h = Math.max(46, 20 + lines.length * 16);
    return { h: h + 10, shapes: [rect(x, y, w, h, { r: 6, sw: 1.5 }), ...lines.map((l, i) => text(x + w / 2, y + 22 + i * 16, l, { weight: 'bold' }))] };
  },
  image: (x, y, w) => ({ h: 70, shapes: [{ t: 'xbox', x, y, w, h: 60 }] }),
  badge: (x, y, w, c) => { const bw = c.text.length * 7.5 + 24; return { h: 32, shapes: [rect(x, y, bw, 22, { r: 11, sw: 1.5 }), text(x + bw / 2, y + 15, c.text, { weight: 'bold', size: 11 })] }; },
  tabs: (x, y, w, c) => {
    const n = c.items.length, tw = w / n, shapes = [];
    c.items.forEach((it, i) => shapes.push(rect(x + tw * i, y, tw, 24, { fill: i === 0 ? '#f2f2f2' : '#ffffff', sw: 1.5 }), text(x + tw * i + tw / 2, y + 16, it, { size: 11, weight: i === 0 ? 'bold' : 'normal' })));
    return { h: 34, shapes };
  },
  calendar: (x, y, w) => {
    const shapes = [rect(x, y, w, 110, { r: 4, sw: 1.5 })];
    for (let i = 1; i < 7; i++) shapes.push(line(x + (w / 7) * i, y, x + (w / 7) * i, y + 110, { sw: 1, stroke: GREY }));
    for (let j = 1; j < 5; j++) shapes.push(line(x, y + 22 * j, x + w, y + 22 * j, { sw: 1, stroke: GREY }));
    shapes.push(rect(x + (w / 7) * 2 + 3, y + 22 * 2 + 3, w / 7 - 6, 16, { fill: GREY, stroke: GREY }));
    return { h: 120, shapes };
  },
  chart: (x, y, w) => {
    const shapes = [line(x, y, x, y + 84, { sw: 2 }), line(x, y + 84, x + w, y + 84, { sw: 2 })];
    [40, 62, 30, 70].forEach((bh, i) => shapes.push(rect(x + 18 + i * (w / 4.4), y + 84 - bh, w / 7, bh, { fill: GREY, sw: 1.5 })));
    return { h: 96, shapes };
  },
  banner: (x, y, w, c) => ({ h: 38, shapes: [rect(x, y, w, 28, { r: 4, fill: '#eeeeee', sw: 1.5 }), text(x + w / 2, y + 19, c.text, { size: 12, weight: 'bold' })] }),
  ranked: (x, y, w, c) => {
    const shapes = [];
    c.names.forEach((n, i) => shapes.push(rect(x, y + i * 28, w, 24, { r: 4, sw: 1.5, fill: i === 0 ? '#f2f2f2' : '#ffffff' }), text(x + 12, y + i * 28 + 16, `${i + 1}.  ${n}`, { anchor: 'start', size: 12 })));
    return { h: c.names.length * 28 + 8, shapes };
  },
  textarea: (x, y, w) => ({ h: 60, shapes: [rect(x, y, w, 50, { r: 3, sw: 1.5 }), line(x + 8, y + 14, x + w - 30, y + 14, { sw: 3, stroke: GREY }), line(x + 8, y + 28, x + w - 60, y + 28, { sw: 3, stroke: GREY })] }),
  upload: (x, y, w, c) => ({ h: 46, shapes: [rect(x, y, w, 34, { r: 4, sw: 1.5, fill: '#f7f7f7' }), text(x + w / 2, y + 22, '+ ' + c.text, { size: 12 })] }),
};
if (Object.keys(DRAW).sort().join() !== [...COMPONENTS].sort().join()) throw new Error('shapes.js components differ from validate.js');

function frame(sb, x, y) {
  const phone = sb.frame === 'phone', shapes = [{ ...rect(x, y, PW, PH, { r: phone ? 30 : 12, sw: 3 }), role: 'frame' }];
  let content;
  if (phone) {
    shapes.push(rect(x + PW / 2 - 28, y + 10, 56, 8, { r: 4, fill: INK, sw: 1 }));
    content = { x: x + 18, y: y + 38, w: PW - 36, h: PH - 62 };
  } else {
    shapes.push(line(x, y + 34, x + PW, y + 34, { sw: 3 }));
    [0, 1, 2].forEach((i) => shapes.push(rect(x + 14 + i * 14, y + 13, 8, 8, { r: 4, fill: GREY, sw: 1 })));
    shapes.push(rect(x + 72, y + 9, PW - 90, 16, { r: 8, sw: 1.5 }));
    content = { x: x + 14, y: y + 46, w: PW - 28, h: PH - 60 };
  }
  return { shapes, content };
}

function layoutStoryboard(sb) {
  const shapes = [];
  shapes.push(text(100, 120, `Storyboard ${sb.id}: ${sb.title}`, { size: 64, weight: 'bold', anchor: 'start' }));
  shapes.push(text(100, 175, sb.role, { size: 30, anchor: 'start', fill: MUTED }));
  const n = sb.panels.length, total = n * PW + (n - 1) * GAP, x0 = (W - total) / 2;
  sb.panels.forEach((p, i) => {
    const at = `storyboard ${sb.id} panel ${i + 1}`, px = x0 + i * (PW + GAP), cx = px + PW / 2;
    wrap(`${i + 1}. ${p.title}`, 20).forEach((l, k, a) => shapes.push(text(cx, PY - 30 - (a.length - 1 - k) * 36, l, { size: 30, weight: 'bold' })));
    const f = frame(sb, px, PY); shapes.push(...f.shapes);
    let cy = f.content.y;
    for (const c of p.screen) {
      if (!DRAW[c.c]) throw new Error(`${at}: unknown component '${c.c}'`);
      const d = DRAW[c.c](f.content.x, cy, f.content.w, c);
      cy += d.h; if (cy > f.content.y + f.content.h) throw new Error(`${at}: content does not fit the frame`);
      shapes.push(...d.shapes);
    }
    let ty = PY + PH + 50;
    wrap(p.desc, 25).forEach((l) => { shapes.push({ ...text(cx, ty, l, { size: 24, w: PW }), role: 'desc', panel: i + 1 }); ty += 33; });
    ty += 28; shapes.push(text(cx, ty, 'Animation', { size: 26, weight: 'bold' })); ty += 32;
    wrap(p.animation, 25).forEach((l) => { shapes.push(text(cx, ty, l, { size: 24, w: PW })); ty += 30; });
    if (i < n - 1) {
      const ym = PY + PH / 2, lines = wrap(p.action, 10), lh = lines.length * 22 + 16, lx = px + PW + 6, lw = GAP - 12;
      shapes.push({ t: 'arrow', points: [[px + PW + 2, ym], [px + PW + GAP - 2, ym]], stroke: BLUE, sw: 3 });
      shapes.push({ t: 'label', x: lx, y: ym - lh / 2, w: lw, h: lh, text: p.action });
      lines.forEach((l, k) => shapes.push({ ...text(lx + lw / 2, ym - lh / 2 + 26 + k * 22, l, { size: 16, fill: '#ffffff' }), role: 'labeltext' }));
    }
  });
  shapes.push(text(100, 1330, FOOTER, { size: 26, anchor: 'start', fill: MUTED }));
  return { width: W, height: H, shapes };
}

module.exports = { layoutStoryboard, wrap, BLUE, INK };
