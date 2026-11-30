const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const listeners = {};
const button = { disabled: false };
const form = {
    querySelector: () => button,
    addEventListener: (name, handler) => { listeners[name] = handler; },
};
const timers = new Map();
let nextTimer = 0;
const context = {
    document: { getElementById: () => form },
    window: { addEventListener: (name, handler) => { listeners[name] = handler; } },
    setTimeout: (callback, delay) => {
        const id = ++nextTimer;
        timers.set(id, { callback, delay });
        return id;
    },
    clearTimeout: (id) => timers.delete(id),
};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '..', 'javascript', 'inschrijving_verzenden.js'), 'utf8'), context);

function submit() {
    let prevented = false;
    listeners.submit({ preventDefault: () => { prevented = true; } });
    return prevented;
}

assert.equal(submit(), false);
assert.equal(button.disabled, false, 'The submit button must be included in the first form submission.');
assert.equal(submit(), true, 'An immediate second submission must be ignored.');
const disable = [...timers.values()].find((timer) => timer.delay === 0);
disable.callback();
assert.equal(button.disabled, true);
listeners.pageshow();
assert.equal(button.disabled, false, 'Returning to the form must re-enable the button.');
assert.equal(submit(), false);
const expiry = [...timers.values()].find((timer) => timer.delay === 120000);
expiry.callback();
assert.equal(button.disabled, false, 'The button must be re-enabled after two minutes.');
assert.equal(submit(), false);
console.log('PASS: duplicate clicks, submitter preservation, browser back, and two-minute reset.');
