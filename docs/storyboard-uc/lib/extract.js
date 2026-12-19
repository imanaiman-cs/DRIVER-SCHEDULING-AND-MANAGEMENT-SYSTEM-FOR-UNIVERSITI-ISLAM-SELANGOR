// Turns the page that is open in Playwright into wireframe shapes (page pixel coordinates).
// Shapes: {t:'rect',x,y,w,h,r,fill,stroke,sw} {t:'line',x1,y1,x2,y2,stroke,sw} {t:'text',x,y,text,size,weight,fill}
const PREP_CSS = `
  *{font-family:Arial,Helvetica,sans-serif !important;animation:none !important;transition:none !important;caret-color:transparent !important}
  img{visibility:hidden !important}
  video,svg,i[class*="fa-"],.fa,.fas,.far,.fab{display:none !important}
  html{scroll-behavior:auto !important}
`;

async function extract(page) {
  await page.addStyleTag({ content: PREP_CSS });
  await page.evaluate(() => {   // header avatar becomes a box with initials, as in a wireframe
    for (const img of document.querySelectorAll('header img.rounded-full')) {
      const name = (img.closest('a,button,div')?.innerText || '').trim().split('\n').filter(Boolean)[0] || '';
      const s = document.createElement('span');
      s.className = '__avatar'; s.textContent = name.split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase();
      s.style.cssText = 'display:inline-grid;place-items:center;width:40px;height:40px;font-weight:700';
      img.replaceWith(s);
    }
  });
  await page.waitForTimeout(150);
  return page.evaluate(() => {
    const S = [], vw = innerWidth, vh = innerHeight;
    const parse = (c) => { const m = String(c).match(/rgba?\(([^)]+)\)/); if (!m) return { l: 255, a: 0 }; const p = m[1].split(',').map(parseFloat); return { l: 0.299 * p[0] + 0.587 * p[1] + 0.114 * p[2], a: p.length > 3 ? p[3] : 1 }; };
    const hasBorder = (cs, side) => parseFloat(cs['border' + side + 'Width']) > 0 && cs['border' + side + 'Style'] !== 'none' && parse(cs['border' + side + 'Color']).a > 0.05;
    const rect = (r, o) => S.push({ t: 'rect', x: r.left, y: r.top, w: r.width, h: r.height, r: 0, fill: '#ffffff', stroke: '#333333', sw: 1.5, ...o });
    const line = (x1, y1, x2, y2, o = {}) => S.push({ t: 'line', x1, y1, x2, y2, stroke: '#999999', sw: 1, ...o });
    const radius = (cs, r) => Math.min(parseFloat(cs.borderTopLeftRadius) || 0, r.height / 2, r.width / 2);
    const SKIP = new Set(['SCRIPT', 'STYLE', 'NOSCRIPT', 'OPTION', 'OPTGROUP', 'HEAD', 'TEMPLATE', 'META', 'LINK']);

    function drawText(node, cs, dark) {
      const raw = node.textContent; if (!raw.trim()) return;
      const re = /\S+/g; const lines = []; let m;
      const rg = document.createRange();
      while ((m = re.exec(raw))) {
        rg.setStart(node, m.index); rg.setEnd(node, m.index + m[0].length);
        const rs = rg.getClientRects(); if (!rs.length) continue;
        const r = rs[0]; if (r.width === 0 || r.bottom < 0 || r.top > vh) continue;
        const key = Math.round(r.top / 5);
        let L = lines.find((l) => l.key === key);
        if (!L) lines.push(L = { key, x: r.left, top: r.top, bottom: r.bottom, words: [] });
        L.words.push(m[0]); L.x = Math.min(L.x, r.left);
      }
      const size = parseFloat(cs.fontSize), bold = (parseInt(cs.fontWeight, 10) || 400) >= 600;
      const c = parse(cs.color); let fill = dark ? '#ffffff' : c.l < 110 ? '#222222' : c.l < 170 ? '#555555' : '#777777';
      if (node.parentElement && node.parentElement.closest('.rail-item')) fill = '#222222';
      for (const L of lines) {
        let text = L.words.join(' '); if (cs.textTransform === 'uppercase') text = text.toUpperCase();
        S.push({ t: 'text', x: L.x, y: L.bottom - size * 0.24, text, size, weight: bold ? 'bold' : 'normal', fill });
      }
    }

    function walk(e, dark) {
      if (e.nodeType === 3) return;
      if (e.nodeType !== 1 || SKIP.has(e.tagName)) return;
      const cs = getComputedStyle(e); const r = e.getBoundingClientRect();
      if (e.tagName === 'IMG') { if (cs.display !== 'none' && r.width > 60 && r.height > 60 && r.bottom > 0 && r.top < vh && r.left < vw) S.push({ t: 'xbox', x: r.left, y: r.top, w: r.width, h: Math.min(r.height, vh - r.top) }); return; }
      if (cs.display === 'none' || cs.visibility === 'hidden' || parseFloat(cs.opacity) < 0.05) return;
      const tag = e.tagName, bg = parse(cs.backgroundColor);
      const inView = r.width > 0 && r.height > 0 && r.bottom > 0 && r.top < vh && r.right > 0 && r.left < vw;
      let childDark = dark;
      if (e.classList.contains('drawer-overlay') || (bg.a > 0 && bg.a < 0.9 && bg.l < 120 && r.width >= vw * 0.9 && r.height >= vh * 0.9)) return;   // backdrops
      if (inView && tag !== 'HTML' && tag !== 'BODY') {
        const isRail = e.classList.contains('rail-item');
        const isField = tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA';
        const type = tag === 'INPUT' ? String(e.type || '').toLowerCase() : '';
        const isBtn = tag === 'BUTTON' || e.classList.contains('btn') || e.getAttribute('role') === 'button';
        if (e.classList.contains('__avatar')) { rect(r, { fill: '#222222', stroke: '#222222', r: 3 }); childDark = true; }
        else if (isField && type === 'hidden') { /* nothing */ }
        else if (isField && (type === 'checkbox' || type === 'radio')) {
          rect({ left: r.left, top: r.top, width: r.width, height: r.height }, { r: type === 'radio' ? r.width / 2 : 2, sw: 1.5 });
          if (e.checked) rect({ left: r.left + r.width * 0.25, top: r.top + r.height * 0.25, width: r.width * 0.5, height: r.height * 0.5 }, { fill: '#222222', stroke: '#222222', r: type === 'radio' ? r.width / 4 : 1 });
        } else if (isField) {
          rect(r, { r: Math.min(radius(cs, r), 6), sw: 1.5 });
          const val = tag === 'SELECT' ? (e.selectedOptions[0]?.text || '') : (e.value || e.placeholder || '');
          const isPh = tag !== 'SELECT' && !e.value;
          if (type === 'file' || !val.trim()) { /* nothing */ } else {
            const size = parseFloat(cs.fontSize);
            S.push({ t: 'text', x: r.left + 10, y: tag === 'TEXTAREA' ? r.top + size + 8 : r.top + r.height / 2 + size * 0.34, text: val.trim().slice(0, 80), size, weight: 'normal', fill: isPh ? '#999999' : '#222222' });
          }
          if (tag === 'SELECT') S.push({ t: 'text', x: r.right - 18, y: r.top + r.height / 2 + 4, text: 'v', size: 11, weight: 'bold', fill: '#555555' });
        } else if (isRail) {
          const active = e.classList.contains('is-active') || e.getAttribute('aria-current');
          rect(r, { fill: active ? '#ffffff' : '#e6e6e6', stroke: active ? '#000000' : '#777777', sw: active ? 3 : 1, r: 3 });
        } else if (isBtn) {
          const darkBtn = bg.a > 0.5 && bg.l < 110;
          const bordered = hasBorder(cs, 'Top') || (bg.a > 0.5 && bg.l < 245);
          if (darkBtn) { rect(r, { fill: '#222222', stroke: '#222222', r: Math.min(radius(cs, r), 8) }); childDark = true; }
          else if (bordered) rect(r, { fill: '#ececec', stroke: '#444444', sw: 1.5, r: Math.min(radius(cs, r), 8) });
        } else {
          const sides = ['Top', 'Right', 'Bottom', 'Left'].filter((s) => hasBorder(cs, s));
          const filled = bg.a > 0.5 && bg.l < 250;
          if (sides.length === 4 || (filled && r.width * r.height > 100 && r.width < vw * 0.99)) {
            const small = r.height < 40 && r.width < 220;
            if (bg.a > 0.5 && bg.l < 110 && !small) { rect(r, { fill: '#222222', stroke: '#222222', r: radius(cs, r) }); childDark = true; }
            else rect(r, { fill: filled && !small ? '#f3f3f3' : '#ffffff', stroke: sides.length === 4 ? '#333333' : '#cccccc', sw: sides.length === 4 ? 1.5 : 1, r: radius(cs, r) });
          } else {
            if (sides.includes('Bottom')) line(r.left, r.bottom, r.right, r.bottom);
            if (sides.includes('Top')) line(r.left, r.top, r.right, r.top);
            if (sides.includes('Left')) line(r.left, r.top, r.left, r.bottom);
            if (sides.includes('Right')) line(r.right, r.top, r.right, r.bottom);
          }
        }
      }
      if (tag === 'CANVAS' && inView) { rect(r, { fill: '#f7f7f7', sw: 1.5 }); S.push({ t: 'text', x: r.left + r.width / 2 - 20, y: r.top + r.height / 2, text: 'Chart', size: 16, weight: 'bold', fill: '#888888' }); return; }
      if (tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA') return;
      for (const n of e.childNodes) {
        if (n.nodeType === 3) { if (inView || r.height === 0) drawText(n, cs, childDark); }
        else walk(n, childDark);
      }
    }
    walk(document.documentElement, false);
    return S;
  });
}

module.exports = { extract, PREP_CSS };
