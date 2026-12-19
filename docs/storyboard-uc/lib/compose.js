// Puts the captured screens of one use case on a canvas: browser frames, caption bars, dashed arrows with labels.
const CW = 1920, SW = 840, K = SW / 1440, VH = Math.round(900 * K), TOP = 62, CAP = 40, FH = TOP + VH + CAP;
const GX = 150, GY = 110, MX = (CW - (2 * SW + GX)) / 2, HEAD = 120, BLUE = '#0A9BDC', INK = '#222222';

const rect = (x, y, w, h, o = {}) => ({ t: 'rect', x, y, w, h, r: 0, fill: '#ffffff', stroke: INK, sw: 1.5, ...o });
const text = (x, y, s, o = {}) => ({ t: 'text', x, y, text: s, size: 14, weight: 'normal', anchor: 'start', fill: INK, w: 0, ...o });
const r1 = (v) => Math.round(v * 10) / 10;

function frame(x, y, scr, caption, code, url) {
  const S = [];
  S.push(rect(x, y, SW, FH, { sw: 2.5 }));
  S.push(rect(x, y, SW, 28, { fill: '#e4e4e4', sw: 2 }), text(x + SW / 2, y + 19, 'Browser', { anchor: 'middle', weight: 'bold', size: 14 }));
  ['-', '□', 'X'].forEach((g, i) => { S.push(rect(x + SW - 102 + i * 34, y, 34, 28, { fill: '#e4e4e4', sw: 2 }), text(x + SW - 85 + i * 34, y + 19, g, { anchor: 'middle', size: 14, weight: 'bold' })); });
  S.push(rect(x + 8, y + 33, 50, 24, { r: 3, fill: '#f4f4f4' }), text(x + 33, y + 50, '←  →', { anchor: 'middle', size: 12 }));
  S.push(rect(x + 64, y + 33, 24, 24, { r: 3, fill: '#f4f4f4' }), text(x + 76, y + 50, '↻', { anchor: 'middle', size: 13 }));
  S.push(rect(x + 94, y + 33, SW - 102, 24, { r: 3 }), text(x + 102, y + 50, 'https://dsms.uis.edu.my/' + (url.length > 70 ? url.slice(0, 67) + '...' : url), { size: 12.5 }));
  // captured page, scaled and clipped to the viewport
  const ox = x, oy = y + TOP;
  for (const s of scr) {
    if (s.t === 'rect') {
      const rx = s.x * K, ry = s.y * K, rw = s.w * K, rh = s.h * K;
      if (rx >= SW || ry >= VH || rx + rw <= 0 || ry + rh <= 0) continue;
      const cx = Math.max(rx, 0), cy = Math.max(ry, 0);
      S.push(rect(r1(ox + cx), r1(oy + cy), r1(Math.min(rx + rw, SW) - cx), r1(Math.min(ry + rh, VH) - cy), { r: r1(Math.min(s.r * K, 12)), fill: s.fill, stroke: s.stroke, sw: Math.max(0.6, r1(s.sw * K * 1.5)) }));
    } else if (s.t === 'xbox') {
      const rx = s.x * K, ry = s.y * K, rw = s.w * K, rh = s.h * K;
      if (rx >= SW || ry >= VH) continue;
      S.push({ t: 'xbox', x: r1(ox + rx), y: r1(oy + ry), w: r1(Math.min(rw, SW - rx)), h: r1(Math.min(rh, VH - ry)) });
    } else if (s.t === 'line') {
      const x1 = s.x1 * K, y1 = s.y1 * K, x2 = s.x2 * K, y2 = s.y2 * K;
      if (y1 > VH && y2 > VH) continue;
      S.push({ t: 'line', x1: r1(ox + Math.min(Math.max(x1, 0), SW)), y1: r1(oy + Math.min(Math.max(y1, 0), VH)), x2: r1(ox + Math.min(Math.max(x2, 0), SW)), y2: r1(oy + Math.min(Math.max(y2, 0), VH)), stroke: s.stroke, sw: Math.max(0.6, r1(s.sw * K * 1.5)) });
    } else if (s.t === 'text') {
      const tx = s.x * K, ty = s.y * K;
      if (ty > VH || tx > SW || ty < 0) continue;
      S.push(text(r1(ox + tx), r1(oy + ty), s.text, { size: r1(s.size * K), weight: s.weight, fill: s.fill }));
    }
  }
  S.push(rect(x, y + TOP + VH, SW, CAP, { fill: '#3a3a3a', stroke: '#3a3a3a', sw: 2 }), text(x + 14, y + TOP + VH + 26, caption, { size: 17, weight: 'bold', fill: '#ffffff' }));
  S.push(rect(x + SW - 140, y + TOP + VH + 8, 128, 24, { r: 4, fill: '#ffffff', stroke: '#ffffff' }), text(x + SW - 76, y + TOP + VH + 25, code, { size: 14, weight: 'bold', anchor: 'middle' }));
  return S;
}

function layoutUseCase(uc, captures) {
  const n = uc.screens.length, rows = Math.ceil(n / 2), H = HEAD + rows * FH + (rows - 1) * GY + 70;
  const S = [text(40, 72, `${uc.id} ${uc.title} - ${uc.actor}`, { size: 30, weight: 'bold' })];
  const pos = uc.screens.map((_, i) => {
    const row = Math.floor(i / 2), inRow = Math.min(2, n - row * 2), col = i % 2;
    const x = inRow === 1 ? (CW - SW) / 2 : MX + col * (SW + GX);
    return { x, y: HEAD + row * (FH + GY), row, col };
  });
  uc.screens.forEach((sc, i) => {
    const cap = captures[sc.key]; if (!cap) throw new Error(`${uc.id}: no capture for ${sc.key}`);
    S.push(...frame(pos[i].x, pos[i].y, cap.shapes, `${i + 1}. ${sc.caption}`, sc.code, cap.url));
  });
  uc.screens.forEach((_, i) => {
    if (i === n - 1) return;
    const a = pos[i], b = pos[i + 1], label = uc.links[i];
    let pts, lx, ly;
    if (a.row === b.row) {
      const y = a.y + TOP + VH * 0.42; pts = [[a.x + SW + 4, y], [b.x - 4, y]]; lx = (a.x + SW + b.x) / 2; ly = y;
    } else {
      const ya = a.y + FH + 4, yb = b.y - 4, ym = (ya + yb) / 2, xa = a.x + SW / 2, xb = b.x + SW / 2;
      pts = xa === xb ? [[xa, ya], [xb, yb]] : [[xa, ya], [xa, ym], [xb, ym], [xb, yb]]; lx = (xa + xb) / 2; ly = ym;
    }
    S.push({ t: 'arrow', points: pts, stroke: BLUE, sw: 2.5, dash: true, head: 16 });
    const lw = label.length * 7.6 + 22;
    S.push(rect(lx - lw / 2, ly - 13, lw, 26, { sw: 2 }), text(lx, ly + 5, label, { anchor: 'middle', size: 13.5, weight: 'bold' }));
  });
  return { width: CW, height: H, shapes: S, font: 'Arial,Helvetica,sans-serif' };
}

module.exports = { layoutUseCase };
