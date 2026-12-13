const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { parse, compileScript } = require('@vue/compiler-sfc');
const ts = require('typescript');
const { chromium } = require('playwright');

async function fixture(run) {
  const root = path.resolve(__dirname, '../..');
  const sfc = parse(fs.readFileSync(path.join(root, 'resources/js/components/ProductImageFilename.vue'), 'utf8'));
  const compiled = compileScript(sfc.descriptor, { id: 'filename-test', inlineTemplate: true });
  let script = ts.transpileModule(compiled.content, { compilerOptions: { target: ts.ScriptTarget.ES2022, module: ts.ModuleKind.ESNext } }).outputText;
  script = script.replace(/import\s*\{([^}]+)\}\s*from\s*['"]vue['"];?/g, (_, imports) => `const {${imports.replace(/\s+as\s+/g, ': ')}} = Vue;`).replace('export default', 'window.Filename =');
  const browser = await chromium.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true });
  try {
    const page = await browser.newPage();
    await page.setContent('<div id="app"></div><button id="outside">Fuori</button>');
    await page.addScriptTag({ path: path.join(root, 'node_modules/vue/dist/vue.global.js') });
    await page.addScriptTag({ content: script });
    await page.evaluate(() => {
      window.state = Vue.reactive({ name: 'vecchio', disabled: false, tick: 0 }); window.saved = [];
      Vue.createApp({ render: () => Vue.h('div', [Vue.h(window.Filename, {
        modelValue: state.name, disabled: state.disabled, 'data-tick': state.tick,
        onSave: (name, done) => { saved.push(name); window.ack = done; },
      })]) }).mount('#app');
    });
    await run(page);
  } finally { await browser.close(); }
}

test('typing survives background reloads and saves only when leaving the field', () => fixture(async page => {
  const input = page.locator('input'); await input.fill('nuovo-cruscotto');
  await page.evaluate(() => { state.name = ''; state.tick++; });
  assert.equal(await input.inputValue(), 'nuovo-cruscotto');
  assert.deepEqual(await page.evaluate(() => saved), []);
  await page.locator('#outside').click();
  assert.deepEqual(await page.evaluate(() => saved), ['nuovo-cruscotto']);
  await page.evaluate(() => { state.name = 'nuovo-cruscotto'; ack(true); });
  assert.equal(await input.inputValue(), 'nuovo-cruscotto');
}));

test('failed saves keep the typed name and later server updates do not erase it', () => fixture(async page => {
  const input = page.locator('input'); await input.fill('nome-da-riprovare'); await input.press('Tab');
  await page.evaluate(() => { ack(false); state.name = 'valore-server'; state.tick++; });
  assert.equal(await input.inputValue(), 'nome-da-riprovare');
  await input.focus(); await input.press('Tab');
  assert.deepEqual(await page.evaluate(() => saved), ['nome-da-riprovare', 'nome-da-riprovare']);
}));

test('a successful older request does not replace newer typing', () => fixture(async page => {
  const input = page.locator('input'); await input.fill('primo'); await input.press('Tab');
  await input.fill('secondo');
  await page.evaluate(() => { state.name = 'primo'; ack(true); });
  assert.equal(await input.inputValue(), 'secondo');
  await input.press('Tab');
  assert.deepEqual(await page.evaluate(() => saved), ['primo', 'secondo']);
}));

test('blur while an image operation is busy defers saving without losing the text', () => fixture(async page => {
  const input = page.locator('input'); await input.fill('in-attesa');
  await page.evaluate(() => { state.disabled = true; });
  await page.locator('#outside').click();
  assert.deepEqual(await page.evaluate(() => saved), []);
  await page.evaluate(() => { state.disabled = false; });
  await page.waitForFunction(() => saved.length === 1);
  assert.deepEqual(await page.evaluate(() => saved), ['in-attesa']);
  assert.equal(await input.inputValue(), 'in-attesa');
}));
