const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'includes', 'ToggleText.php'), 'utf8');
const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];

function setup(checked = {}) {
    const listeners = {};
    const elements = {};
    const timers = new Map();
    let timerId = 0;
    function element() {
        return {
            listeners: {},
            style: { display: '' },
            hovered: false,
            addEventListener(name, callback) { this.listeners[name] = callback; },
            emit(name) { this.listeners[name]?.(); },
            matches(selector) { return selector === ':hover' && this.hovered; },
        };
    }
    for (const id of ['instr', 'solozang', 'zang']) {
        const box = element();
        box.checked = Boolean(checked[id]);
        const questions = element();
        const select = element();
        select.selectedOptions = [];
        questions.querySelector = () => select;
        questions.contains = (target) => target === select;
        elements[id + '_checkbox'] = box;
        elements[id + '_vragen'] = questions;
        elements[id + '_select'] = select;
    }
    const document = {
        activeElement: null,
        getElementById: (id) => elements[id],
        addEventListener: (name, callback) => { listeners[name] = callback; },
    };
    const context = {
        document,
        setTimeout: (callback) => { const id = ++timerId; timers.set(id, callback); return id; },
        clearTimeout: (id) => timers.delete(id),
    };
    vm.runInNewContext(script, context);
    listeners.DOMContentLoaded();
    return {
        elements, document, context,
        flush: () => { const callbacks = [...timers.values()]; timers.clear(); callbacks.forEach((callback) => callback()); },
    };
}

for (const language of ['NL', 'EN']) {
    for (const course of ['baroque', 'romantic']) {
        const form = fs.readFileSync(path.join(root, language, course, 'aanmelding.php'), 'utf8');
        assert.match(form, /includes\/ToggleText\.php/);
        for (const id of course === 'romantic' ? ['instr', 'zang', 'solozang'] : ['instr', 'zang']) {
            assert.ok(form.includes(`id="${id}_checkbox"`) && form.includes(`id="${id}_vragen"`), `${language} ${course}: missing ${id} controls`);
        }
    }
}

for (const id of ['instr', 'solozang', 'zang']) {
    const state = setup();
    const box = state.elements[id + '_checkbox'];
    const questions = state.elements[id + '_vragen'];
    const select = state.elements[id + '_select'];

    box.hovered = true;
    box.emit('mouseenter');
    assert.equal(questions.style.display, 'table', `${id}: hover opens questions`);
    assert.equal(box.checked, false, `${id}: hover does not select a role`);
    box.hovered = false;
    box.emit('mouseleave');
    questions.hovered = true;
    questions.emit('mouseenter');
    state.flush();
    assert.equal(questions.style.display, 'table', `${id}: moving to questions keeps them open`);
    questions.hovered = false;
    questions.emit('mouseleave');
    state.flush();
    assert.equal(questions.style.display, 'none', `${id}: unused preview closes`);

    box.emit('mouseenter');
    box.checked = true;
    state.context.ToggleText(id);
    assert.equal(questions.style.display, 'table', `${id}: clicking after hover checks and keeps open`);
    box.checked = false;
    state.context.ToggleText(id);
    assert.equal(questions.style.display, 'none', `${id}: unchecking closes questions`);

    box.emit('mouseenter');
    select.selectedOptions = [{}];
    select.emit('change');
    assert.equal(box.checked, true, `${id}: selecting an option checks the role`);
    questions.emit('mouseleave');
    state.flush();
    assert.equal(questions.style.display, 'table', `${id}: selected role stays open`);
    box.checked = false;
    select.emit('click');
    assert.equal(box.checked, true, `${id}: clicking an already-selected option checks the role`);

    const restored = setup({ [id]: true });
    assert.equal(restored.elements[id + '_vragen'].style.display, 'table', `${id}: restored checked role is open`);
}

console.log('PASS: role previews, checkbox clicks, selections, and restored form state.');
