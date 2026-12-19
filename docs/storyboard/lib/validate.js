const fs = require('node:fs');
const path = require('node:path');

const COMPONENTS = ['nav', 'title', 'form', 'button', 'table', 'list', 'card', 'image', 'badge', 'tabs',
  'calendar', 'chart', 'banner', 'ranked', 'textarea', 'upload'];
const FIELDS = ['title', 'page', 'uc', 'screen', 'action', 'desc', 'animation'];

/** Returns a list of error messages; empty when the data is valid. */
function validate(data, repoRoot) {
  const errors = [];
  (data.storyboards || []).forEach((sb) => {
    const n = sb.id;
    if (!sb.panels || sb.panels.length < 4 || sb.panels.length > 5) errors.push(`storyboard ${n}: needs 4 or 5 panels`);
    if (sb.frame === 'phone' && n !== 6) errors.push(`storyboard ${n}: phone frame is only for storyboard 6`);
    if (!['browser', 'phone'].includes(sb.frame)) errors.push(`storyboard ${n}: frame must be browser or phone`);
    (sb.panels || []).forEach((p, i) => {
      const at = `storyboard ${n} panel ${i + 1}`;
      FIELDS.forEach((f) => { if (p[f] === undefined) errors.push(`${at}: missing ${f}`); });
      if (p.page && !fs.existsSync(path.join(repoRoot, p.page))) errors.push(`${at}: page not found (${p.page})`);
      if (i === sb.panels.length - 1 ? p.action !== '' : !p.action) errors.push(`${at}: action label ${i === sb.panels.length - 1 ? 'must be empty on the last panel' : 'is required'}`);
      (p.screen || []).forEach((c) => { if (!COMPONENTS.includes(c.c)) errors.push(`${at}: unknown component '${c.c}'`); });
    });
  });
  return errors;
}

module.exports = { validate, COMPONENTS };
