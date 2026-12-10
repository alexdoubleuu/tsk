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
    runInNewContext(source, { document: { querySelectorAll: () => [] } });
});
