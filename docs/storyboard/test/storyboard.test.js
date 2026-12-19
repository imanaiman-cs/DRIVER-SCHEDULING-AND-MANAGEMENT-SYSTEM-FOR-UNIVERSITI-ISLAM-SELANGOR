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
