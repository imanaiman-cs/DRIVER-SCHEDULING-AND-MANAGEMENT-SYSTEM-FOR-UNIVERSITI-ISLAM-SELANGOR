const { esc } = require('./svg.js');
const { BLUE } = require('./shapes.js');

const n = (v) => Math.round(v * 100) / 100;

/** One layout to the cells of a draw.io page. */
function cellsFor(layout) {
  let id = 2; const out = [];
  const vertex = (style, x, y, w, h, value = '') =>
    out.push(`<mxCell id="${id++}" value="${esc(value)}" style="${style}" vertex="1" parent="1"><mxGeometry x="${n(x)}" y="${n(y)}" width="${n(w)}" height="${n(h)}" as="geometry"/></mxCell>`);
  const edge = (style, x1, y1, x2, y2, via = []) =>
    out.push(`<mxCell id="${id++}" style="${style}" edge="1" parent="1"><mxGeometry relative="1" as="geometry"><mxPoint x="${n(x1)}" y="${n(y1)}" as="sourcePoint"/><mxPoint x="${n(x2)}" y="${n(y2)}" as="targetPoint"/>${via.length ? `<Array as="points">${via.map(([x, y]) => `<mxPoint x="${n(x)}" y="${n(y)}"/>`).join('')}</Array>` : ''}</mxGeometry></mxCell>`);
  for (const s of layout.shapes) {
    if (s.t === 'rect') {
      const arc = s.r ? `rounded=1;arcSize=${Math.min(50, (s.r / Math.min(s.w, s.h)) * 100).toFixed(1)};` : '';
      vertex(`${arc}html=1;fillColor=${s.fill};strokeColor=${s.stroke};strokeWidth=${s.sw};`, s.x, s.y, s.w, s.h);
    } else if (s.t === 'line') {
      edge(`endArrow=none;html=1;${s.dash ? 'dashed=1;' : ''}strokeColor=${s.stroke};strokeWidth=${s.sw};`, s.x1, s.y1, s.x2, s.y2);
    } else if (s.t === 'xbox') {
      vertex('html=1;fillColor=#f4f4f4;strokeColor=#333333;strokeWidth=2;', s.x, s.y, s.w, s.h);
      edge('endArrow=none;html=1;strokeColor=#333333;strokeWidth=2;', s.x, s.y, s.x + s.w, s.y + s.h);
      edge('endArrow=none;html=1;strokeColor=#333333;strokeWidth=2;', s.x + s.w, s.y, s.x, s.y + s.h);
    } else if (s.t === 'label') {
      vertex(`rounded=1;arcSize=15;html=1;fillColor=${BLUE};strokeColor=none;`, s.x, s.y, s.w, s.h);
    } else if (s.t === 'arrow') {
      const [a, b] = [s.points[0], s.points[s.points.length - 1]];
      edge(`endArrow=block;endFill=1;html=1;${s.dash ? 'dashed=1;' : ''}strokeColor=${s.stroke};strokeWidth=${s.sw};`, a[0], a[1], b[0], b[1], s.points.slice(1, -1));
    } else if (s.t === 'text') {
      const w = s.w || Math.max(20, s.text.length * s.size * 0.62), h = s.size * 1.5, mid = s.anchor === 'middle';
      const style = `text;html=0;whiteSpace=nowrap;strokeColor=none;fillColor=none;verticalAlign=middle;align=${mid ? 'center' : 'left'};spacing=0;fontSize=${s.size};fontStyle=${s.weight === 'bold' ? 1 : 0};fontColor=${s.fill};`;
      vertex(style, mid ? s.x - w / 2 : s.x, s.y - s.size * 1.05, w, h, s.text);
    } else throw new Error(`unknown shape ${s.t}`);
  }
  return out.join('');
}

/** layouts[i] becomes page names[i] of one editable draw.io file. */
function toDrawio(layouts, names) {
  const pages = layouts.map((l, i) =>
    `<diagram id="page-${i + 1}" name="${esc(names[i])}"><mxGraphModel dx="${l.width}" dy="${l.height}" grid="0" gridSize="10" guides="1" tooltips="1" connect="1" arrows="1" fold="1" page="1" pageScale="1" pageWidth="${l.width}" pageHeight="${l.height}" math="0" shadow="0"><root><mxCell id="0"/><mxCell id="1" parent="0"/>${cellsFor(l)}</root></mxGraphModel></diagram>`);
  return `<mxfile host="app.diagrams.net">${pages.join('')}</mxfile>\n`;
}

module.exports = { toDrawio };
