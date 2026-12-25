import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';
const source = fs.readFileSync('public/js/final-test-monitoring.js', 'utf8');
function setup(preflight, mediaWorks = true) {
    const warning = {};
    const listeners = {}, video = {readyState: 2, play: async () => {}}, status = {}, face = {}, button = {}, input = {value: '0'};
    const requests = [], constraints = [];
    const track = {stop() {}, addEventListener() {}};
    const panel = {dataset: {preflight: preflight ? '1' : '0', endpoint: '/monitoring'}, querySelector: s => ({video, button, '[data-monitoring-status]': status, '[data-face-status]': face, '[data-integrity-warning]': warning}[s])};
    button.addEventListener = (_, fn) => { button.click = fn; };
    const document = {hidden: false, querySelector: s => s === '[data-monitoring]' ? panel : s === '[data-camera-checked]' ? input : {content: 'csrf'}, querySelectorAll: () => [input], addEventListener: (key, fn) => { listeners[key] = fn; }};
    const context = {document, window: {addEventListener() {}}, navigator: {onLine: true, mediaDevices: {getUserMedia: async options => { constraints.push(options); if (!mediaWorks) throw Error(); return {getTracks: () => [track], getVideoTracks: () => [track]}; }}}, crypto: {randomUUID: () => 'uuid'}, fetch: async (_, options) => { requests.push(JSON.parse(options.body)); return {ok: true}; }, setInterval: () => 1, clearInterval() {}, Date, location: {reload() {}}};
    vm.runInNewContext(source, context);
    return {button, input, listeners, requests, constraints, status, document, warning};
}
test('preflight blocks start until camera succeeds and requests no audio', async () => {
    const app = setup(true); let blocked = false;
    app.listeners.submit({preventDefault() { blocked = true; }});
    assert.equal(blocked, true);
    await app.button.click();
    assert.equal(app.input.value, '1');
    assert.equal(app.constraints[0].audio, false);
    assert.equal(app.requests.length, 0);
});
test('permission denial does not mark camera checked', async () => {
    const app = setup(true, false); await app.button.click();
    assert.equal(app.input.value, '0');
    assert.match(app.status.textContent, /Camera unavailable/);
});
test('active session sends metadata only and records hidden tabs', async () => {
    const app = setup(false);
    await new Promise(resolve => setImmediate(resolve));
    app.document.hidden = true;
    app.listeners.visibilitychange();
    await new Promise(resolve => setImmediate(resolve));
    assert.ok(app.requests.some(event => event.type === 'camera_ready'));
    assert.ok(app.requests.some(event => event.type === 'tab_hidden'));
    app.document.hidden = false;
    app.listeners.visibilitychange();
    assert.match(app.warning.textContent, /Warning 1/);
    for (const event of app.requests) assert.deepEqual(Object.keys(event).sort(), ['duration_seconds', 'event_key', 'type']);
});
