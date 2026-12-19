const { BLUE, INK } = require('./shapes.js');
const FONT = "'Source Sans 3','Segoe UI',Helvetica,Arial,sans-serif";

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

function shapeToSvg(s) {
  switch (s.t) {
    case 'rect': return `<rect x="${s.x}" y="${s.y}" width="${s.w}" height="${s.h}" rx="${s.r}" fill="${s.fill}" stroke="${s.stroke}" stroke-width="${s.sw}"/>`;
    case 'line': return `<line x1="${s.x1}" y1="${s.y1}" x2="${s.x2}" y2="${s.y2}" stroke="${s.stroke}" stroke-width="${s.sw}" stroke-linecap="round"/>`;
    case 'text': return `<text x="${s.x}" y="${s.y}" font-size="${s.size}" font-weight="${s.weight}" text-anchor="${s.anchor}" fill="${s.fill}">${esc(s.text)}</text>`;
    case 'xbox': return `<rect x="${s.x}" y="${s.y}" width="${s.w}" height="${s.h}" fill="#f4f4f4" stroke="${INK}" stroke-width="2"/>`
      + `<line x1="${s.x}" y1="${s.y}" x2="${s.x + s.w}" y2="${s.y + s.h}" stroke="${INK}" stroke-width="2"/>`
      + `<line x1="${s.x + s.w}" y1="${s.y}" x2="${s.x}" y2="${s.y + s.h}" stroke="${INK}" stroke-width="2"/>`;
    case 'arrow': {
      const pts = s.points, [x, y] = pts[pts.length - 1];
      return `<polyline points="${pts.map((p) => p.join(',')).join(' ')}" fill="none" stroke="${s.stroke}" stroke-width="${s.sw}" stroke-linecap="round"/>`
        + `<polygon points="${x},${y} ${x - 14},${y - 8} ${x - 14},${y + 8}" fill="${s.stroke}"/>`;
    }
    case 'label': return `<rect x="${s.x}" y="${s.y}" width="${s.w}" height="${s.h}" rx="10" fill="${BLUE}"/>`;
    default: throw new Error(`unknown shape ${s.t}`);
  }
}

/** One storyboard layout to a standalone SVG string. */
function toSvg(layout) {
  return `<svg xmlns="http://www.w3.org/2000/svg" width="${layout.width}" height="${layout.height}" viewBox="0 0 ${layout.width} ${layout.height}" font-family="${FONT}">`
    + `<rect width="${layout.width}" height="${layout.height}" fill="#ffffff"/>${layout.shapes.map(shapeToSvg).join('')}</svg>`;
}

module.exports = { toSvg, esc };
