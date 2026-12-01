// Runs extension/dialog.js against a small DOM stub: what a click beside a form
// does to it, and which fields are required.
// No dependencies: node tests/js/dialog.test.mjs
import assert from 'node:assert';

const stub = (tag) => {
  const listeners = {};
  const node = {
    tagName: String(tag).toUpperCase(),
    className: '',
    children: [],
    attrs: {},
    hidden: false,
    textContent: '',
    value: '',
    get lastChild() { return this.children[this.children.length - 1] ?? null; },
    append(...items) { this.children.push(...items); },
    remove() { node.removed = true; const i = doc.body.children.indexOf(node); if (i >= 0) doc.body.children.splice(i, 1); },
    setAttribute(name, value) { this.attrs[name] = String(value); },
    removeAttribute(name) { delete this.attrs[name]; },
    addEventListener(type, fn) { (listeners[type] ??= []).push(fn); },
    removeEventListener() {},
    listeners,
    querySelectorAll() { return []; },
    contains() { return true; },
    focus() {},
  };
  return node;
};

const docListeners = {};
const doc = {
  body: stub('body'),
  head: stub('head'),
  documentElement: { lang: 'en' },
  activeElement: null,
  createElement: stub,
  getElementById: () => stub('div'),
  addEventListener(type, fn) { (docListeners[type] ??= []).push(fn); },
  removeEventListener(type, fn) { docListeners[type] = (docListeners[type] ?? []).filter((item) => item !== fn); },
  defaultView: { HTMLInputElement: class { static [Symbol.hasInstance](node) { return node?.tagName === 'INPUT'; } } },
};
globalThis.document = doc;
globalThis.window = { parent: { document: doc }, location: { pathname: '/modules/custom/canvas_view_template/extension/index.html', origin: 'https://example.test' } };

const { showDialog, openDialogs } = await import('../../extension/dialog.js');

const open = (options) => {
  showDialog({ title: 'Title', confirmLabel: 'OK', confirmClass: 'solid', cancelClass: 'outline', onConfirm: async () => {}, ...options });
  return doc.body.children.find((node) => node.className === 'cvt-overlay');
};
const clickBeside = (overlay) => overlay.listeners.click.forEach((fn) => fn({ target: overlay }));
const reset = () => {
  for (const close of [...openDialogs]) close();
  doc.body.children.length = 0;
  for (const type of Object.keys(docListeners)) docListeners[type] = [];
};
const press = (key, target) => (docListeners.keydown ?? []).forEach((fn) => fn({ key, target, stopPropagation() {}, preventDefault() {} }));
const pause = () => new Promise((resolve) => setTimeout(resolve, 5));
const parts = (overlay) => {
  const box = overlay.children[0];
  const labels = box.children.filter((node) => node.tagName === 'LABEL');
  return {
    box,
    inputs: labels.map((label) => label.children.find((child) => child.tagName === 'INPUT')),
    error: box.children.find((node) => node.attrs?.role === 'alert'),
    confirm: box.lastChild.children.find((node) => node.textContent === 'OK'),
  };
};

const results = [];
const pending = [];
const check = (name, fn) => {
  pending.push((async () => {
    try { await fn(); results.push('PASS ' + name); } catch (error) { results.push('FAIL ' + name + ': ' + error.message); process.exitCode = 1; }
  })());
};

check('a click beside a dialog without fields closes it', () => {
  reset();
  const overlay = open({ message: 'Sure?' });
  assert.ok(overlay);
  clickBeside(overlay);
  assert.ok(overlay.removed);
});

check('a click beside a dialog with fields keeps it and what was typed', () => {
  reset();
  const overlay = open({ fields: [{ key: 'label', label: 'Label' }] });
  assert.ok(overlay);
  clickBeside(overlay);
  assert.ok(!overlay.removed);
});

check('fields are required unless marked optional', () => {
  reset();
  const overlay = open({ fields: [{ key: 'label', label: 'Label' }, { key: 'description', label: 'Description', optional: true }] });
  const [box] = overlay.children;
  const inputs = box.children.filter((node) => node.tagName === 'LABEL').map((label) => label.children.find((child) => child.tagName === 'INPUT'));
  assert.strictEqual(inputs.length, 2);
  assert.strictEqual(inputs[0].required, true);
  assert.strictEqual(inputs[0].attrs['aria-required'], 'true');
  assert.ok(!inputs[1].required);
  assert.ok(!('aria-required' in inputs[1].attrs));
});

check('Escape closes the dialog and puts focus back where the caller says', () => {
  reset();
  let returned = 0;
  const overlay = open({ message: 'Sure?', returnFocus: () => { returned++; } });
  press('Escape');
  assert.ok(overlay.removed);
  assert.strictEqual(returned, 1);
});

check('closing makes the page usable again, and only what the dialog made inert', async () => {
  reset();
  const app = { inert: false };
  const already = { inert: true };
  doc.body.children.push(app, already);
  const overlay = open({ message: 'Sure?' });
  assert.strictEqual(app.inert, true, 'the page behind is inert while it is open');
  press('Escape');
  assert.ok(overlay.removed);
  assert.strictEqual(app.inert, false);
  assert.strictEqual(already.inert, true, 'what was inert before stays inert');
});

check('Enter in a field confirms once, however often it is pressed', async () => {
  reset();
  let calls = 0;
  let finish;
  const overlay = open({
    fields: [{ key: 'label', label: 'Label' }],
    onConfirm: () => { calls++; return new Promise((resolve) => { finish = resolve; }); },
  });
  const { inputs, confirm } = parts(overlay);
  inputs[0].value = 'Hello';
  press('Enter', inputs[0]);
  assert.strictEqual(calls, 1);
  assert.strictEqual(confirm.disabled, true, 'the button is off while it works');
  press('Enter', inputs[0]);
  confirm.listeners.click.forEach((fn) => fn());
  assert.strictEqual(calls, 1, 'a second press or click does nothing meanwhile');
  finish();
  await pause();
  assert.ok(overlay.removed, 'it closes when the work is done');
});

check('a confirm that fails keeps the dialog, with the message and the field marked', async () => {
  reset();
  const overlay = open({
    fields: [{ key: 'id', label: 'Machine name' }],
    onConfirm: async () => { throw Object.assign(new Error('That name is taken.'), { field: 'id' }); },
  });
  const { inputs, error, confirm } = parts(overlay);
  confirm.listeners.click.forEach((fn) => fn());
  await pause();
  assert.ok(!overlay.removed, 'the dialog stays open');
  assert.strictEqual(error.textContent, 'That name is taken.');
  assert.strictEqual(error.hidden, false);
  assert.strictEqual(inputs[0].attrs['aria-invalid'], 'true');
  assert.strictEqual(confirm.disabled, false, 'it can be tried again');
});

await Promise.all(pending);
reset();
console.log(results.join('\n'));
console.log(`${results.filter((r) => r.startsWith('PASS')).length} passed, ${results.filter((r) => r.startsWith('FAIL')).length} failed`);
