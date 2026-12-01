const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'onderhoud', 'LP_zoeknaam.php'), 'utf8');
const inputId = source.match(/<input name="zoeknaam"[^]*?id="([^"]+)"/)[1];
const clearFunction = source.match(/function wis\(\) \{[^]*?\n        \}/)[0];
const input = { value: 'Voorbeeld', focused: false, focus() { this.focused = true; } };
const outer = {};
const elements = { zoeknaam: outer, [inputId]: input };
const context = { document: { getElementById: (id) => elements[id] } };

vm.runInNewContext(clearFunction + '; wis();', context);
assert.notEqual(inputId, 'zoeknaam', 'The input ID must not collide with the enclosing search panel.');
assert.equal(input.value, '', 'The clear action must empty the name input.');
assert.equal(input.focused, true, 'The name input must be ready for a new search.');
assert.equal(outer.value, undefined, 'The clear action must not target the enclosing panel.');
console.log('PASS: clearing the name targets and focuses the search input.');
