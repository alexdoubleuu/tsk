const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

const source = readFileSync(join(__dirname, '..', 'public', 'tracker.js'), 'utf8');

function setup() {
    const submissions = [0, 0];
    const handlers = [];
    const boxes = submissions.map((_, index) => ({
        form: { requestSubmit: () => { submissions[index]++; } },
        addEventListener: (type, handler) => {
            assert.equal(type, 'keydown');
            handlers[index] = handler;
        },
    }));
    runInNewContext(source, {
        document: {
            getElementById: () => null,
            querySelectorAll: (selector) => {
                assert.equal(selector, 'textarea[data-submit-shortcut]');
                return boxes;
            },
        },
    });
    return { submissions, handlers };
}

test('Ctrl+Enter submits only the focused owning form', () => {
    const { submissions, handlers } = setup();
    let prevented = 0;
    const event = { key: 'Enter', ctrlKey: true, preventDefault: () => { prevented++; } };
    handlers[0](event);
    assert.deepEqual(submissions, [1, 0]);
    handlers[1](event);
    assert.deepEqual(submissions, [1, 1]);
    assert.equal(prevented, 2);
});

test('normal Enter, unrelated keys, held keys, and text composition do not submit', () => {
    const { submissions, handlers } = setup();
    for (const values of [
        { key: 'Enter', ctrlKey: false },
        { key: 'a', ctrlKey: true },
        { key: 'Enter', ctrlKey: true, repeat: true },
        { key: 'Enter', ctrlKey: true, isComposing: true },
    ]) {
        handlers[0]({ ...values, preventDefault: () => assert.fail('Unexpected default prevention') });
    }
    assert.deepEqual(submissions, [0, 0]);
});

test('pages without task entry boxes are safe', () => {
    runInNewContext(source, { document: { querySelectorAll: () => [], getElementById: () => null } });
});

function captureSetup(response) {
    let submit;
    let currentHtml = null;
    let open = false;
    let sent;
    let calls = 0;
    const box = { value: 'report generation' };
    const status = {
        textContent: '',
        className: '',
        classList: { add(name) { status.className += ` ${name}`; } },
    };
    const button = { disabled: false };
    const list = {
        querySelector: () => open ? {} : null,
        replaceWith: (next) => { currentHtml = next.html; },
    };
    const form = {
        action: 'https://tracker.example/interpret',
        querySelector: () => button,
        setAttribute: () => {},
        removeAttribute: () => {},
        addEventListener: (type, handler) => { assert.equal(type, 'submit'); submit = handler; },
    };
    const document = {
        querySelectorAll: () => [],
        getElementById: (id) => ({ 'capture-form': form, context: box, 'capture-status': status, 'pending-list': list }[id]),
        createElement: () => {
            let html;
            return {
                set innerHTML(value) { html = value; },
                content: { querySelector: () => ({ get html() { return html; } }) },
            };
        },
    };
    const context = {
        document, window: { location: { href: 'https://tracker.example/?pending_page=2' } }, URL,
        FormData: class { constructor(value) { assert.equal(value, form); } },
        fetch: async (url, options) => { calls++; sent = { url: url.toString(), options }; return response; },
    };
    runInNewContext(source, context);
    return {
        form, box, button, status,
        submit: () => submit({ preventDefault() {} }),
        openEdit: () => { open = true; },
        result: () => ({ sent, currentHtml, calls }),
    };
}

test('capture posts once and updates the list without navigation', async () => {
    const state = captureSetup({
        ok: true, json: async () => ({ html: '<div id="pending-list">Report</div>', message: 'Task added.' }),
    });
    await state.submit();
    assert.equal(state.result().sent.url, 'https://tracker.example/interpret?pending_page=2');
    assert.equal(state.result().sent.options.method, 'POST');
    assert.equal(state.result().sent.options.credentials, 'same-origin');
    assert.equal(state.result().currentHtml, '<div id="pending-list">Report</div>');
    assert.equal(state.box.value, '');
    assert.equal(state.status.textContent, 'Task added.');
    assert.equal(state.button.disabled, false);
});

test('capture failure preserves the input and shows the server error', async () => {
    const state = captureSetup({
        ok: false, status: 422, json: async () => ({ errors: { context: ['DeepSeek is unavailable.'] } }),
    });
    await state.submit();
    assert.equal(state.box.value, 'report generation');
    assert.equal(state.status.textContent, 'DeepSeek is unavailable.');
    assert.equal(state.result().currentHtml, null);
});

test('capture preserves open edits and any new input typed during the request', async () => {
    let finish;
    const result = new Promise((resolve) => { finish = resolve; });
    const state = captureSetup({ ok: true, json: () => result });
    state.openEdit();
    const pending = state.submit();
    state.box.value = 'next task';
    await state.submit();
    finish({ html: '<div id="pending-list"></div>', message: 'Task added.' });
    await pending;
    assert.equal(state.box.value, 'next task');
    assert.equal(state.result().currentHtml, null);
    assert.equal(state.result().calls, 1);
    assert.match(state.status.textContent, /open edit/);
});

test('unreadable responses warn that the task may already have been saved', async () => {
    const state = captureSetup({
        ok: true, json: async () => { throw new Error('Invalid JSON'); },
    });
    await state.submit();
    assert.equal(state.box.value, 'report generation');
    assert.match(state.status.textContent, /may have been saved/);
});
