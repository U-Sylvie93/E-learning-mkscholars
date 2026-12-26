import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';
const source = fs.readFileSync('public/js/final-test-monitoring.js', 'utf8');
function setup(preflight, mediaWorks = true, createDetector = async () => ({detect: async () => [{}], close() {}}), autoStop = false, extra = {}) {
    const storage = extra.storage || new Map();
    const windowEvents = {}, timeouts = new Map();
    let focused = true, timeoutId = 0;
    const warning = {};
    const dialogListeners = {};
    const dialog = {open: false, showModal() { this.open = true; }, close() {this.open=false;}, addEventListener(type, fn) {dialogListeners[type]=fn;}};
    const heading = {}, message = {}, dismiss = {addEventListener() {}};
    const form = {hidden: false, setAttribute() {}};
    const startButton = {disabled: true};
    const listeners = {}, video = {readyState: 2, play: async () => {}}, status = {}, face = {}, button = {};
    const input = {value: '0', form: {querySelector: selector => selector === '[data-camera-gated-submit]' ? startButton : null}};
    const requests = [], constraints = [];
    const track = {readyState: 'live', muted: false, stop() {}, addEventListener() {}};
    let tick, now = 100000;
    class FakeDate extends Date { static now() { return now; } }
    const panel = {dataset: {focusGuard: extra.focusGuard ? '1' : '0', newObjectChecks: extra.newObjectChecks ? '1' : '0', sceneBaseline: JSON.stringify(extra.sceneBaseline ?? null), visibilityStop: extra.visibilityStop ? '1' : '0', attemptId: '123', warningUsed: extra.warningUsed ? '1' : '0', objectChecks: extra.objectChecks ? '1' : '0', autoStop: autoStop ? '1' : '0', preflight: preflight ? '1' : '0', endpoint: '/monitoring'}, querySelector: s => ({video, button, '[data-monitoring-status]': status, '[data-face-status]': face, '[data-integrity-warning]': warning, '[data-supervision-dialog]': dialog, '[data-dialog-title]': heading, '[data-dialog-message]': message, '[data-dialog-dismiss]': dismiss}[s])};
    button.addEventListener = (_, fn) => { button.click = fn; };
    const document = {hidden: false, hasFocus:()=>focused, querySelector: s => s === '[data-monitoring]' ? panel : s === '[data-camera-checked]' ? input : s === '[data-quiz-guard]' ? form : {content: 'csrf'}, querySelectorAll: () => [input], addEventListener: (key, fn) => { listeners[key] = fn; }};
    const context = {document, window: {sessionStorage: {getItem: key => storage.get(key), setItem: (key, value) => storage.set(key, value)}, addEventListener:(key,fn)=>{windowEvents[key]=fn;}, mkCreateFaceDetector: createDetector}, navigator: {onLine: true, mediaDevices: {getUserMedia: async options => { constraints.push(options); if (!mediaWorks) throw Error(); return {getTracks: () => [track], getVideoTracks: () => [track]}; }}}, crypto: {randomUUID: () => 'uuid'}, fetch: async (_, options) => { requests.push(JSON.parse(options.body)); return {ok: true}; }, setTimeout:fn=>{const id=++timeoutId;timeouts.set(id,fn);return id;}, clearTimeout:id=>timeouts.delete(id), setInterval: fn => { tick = fn; return 1; }, clearInterval() {}, Date: FakeDate, location: {reload() {}}};
    vm.runInNewContext(source, context);
    return {windowEvents, setFocus:value=>{focused=value;}, runTimers:()=>{const tasks=[...timeouts.values()];timeouts.clear();tasks.forEach(fn=>fn());}, button, input, startButton, listeners, requests, constraints, status, document, warning, face, form, panel, dialog, heading, message, dialogListeners, tick: () => tick(), advance: ms => { now += ms; }};
}
test('preflight blocks start until camera succeeds and requests no audio', async () => {
    const app = setup(true); let blocked = false;
    app.listeners.submit({preventDefault() { blocked = true; }});
    assert.equal(blocked, true);
    assert.equal(app.startButton.disabled, true);
    await app.button.click();
    assert.equal(app.input.value, '1');
    assert.equal(app.startButton.disabled, false);
    assert.equal(app.constraints[0].audio, false);
    assert.equal(app.constraints[0].video.facingMode.ideal, 'user');
    assert.equal(app.requests.length, 0);
});
test('permission denial does not mark camera checked', async () => {
    const app = setup(true, false); await app.button.click();
    assert.equal(app.input.value, '0');
    assert.equal(app.startButton.disabled, true);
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
    assert.match(app.warning.textContent, /One warning available/);
    for (const event of app.requests) assert.deepEqual(Object.keys(event).sort(), ['duration_seconds', 'event_key', 'type']);
});

const settle = () => new Promise(resolve => setImmediate(resolve));
test('sustained absence creates one metadata incident and recovery clears face status', async () => {
    let faces = [];
    const app = setup(false, true, async () => ({detect: async () => faces, close() {}}));
    await settle(); await app.tick(); app.advance(2000); await app.tick(); app.advance(7000); await app.tick();
    assert.equal(app.requests.filter(e => e.type === 'no_face').length, 0);
    app.advance(1000); await app.tick(); await settle();
    assert.equal(app.requests.filter(e => e.type === 'no_face').length, 1);
    assert.match(app.face.textContent, /No face visible/);
    faces = [{}]; await app.tick();
    assert.match(app.face.textContent, /1 face detected/);
});
test('multiple faces must persist for three seconds and do not flood logs', async () => {
    const app = setup(false, true, async () => ({detect: async () => [{}, {}], close() {}}));
    await settle(); await app.tick(); app.advance(1000); await app.tick(); app.advance(1000); await app.tick();
    assert.equal(app.requests.filter(e => e.type === 'multiple_faces').length, 0);
    app.advance(1000); await app.tick(); await settle();
    assert.equal(app.requests.filter(e => e.type === 'multiple_faces').length, 1);
    app.advance(1000); await app.tick(); await settle();
    assert.equal(app.requests.filter(e => e.type === 'multiple_faces').length, 1);
});
test('detector loading errors are technical events and reconnect retries', async () => {
    let calls = 0;
    const app = setup(false, true, async () => { calls++; if (calls === 1) throw Error('load'); return {detect: async () => [{}], close() {}}; });
    await settle();
    assert.match(app.face.textContent, /could not load/);
    assert.ok(app.requests.some(e => e.type === 'face_detection_unavailable'));
    assert.equal(app.requests.some(e => e.type === 'no_face'), false);
    await app.button.click(); await app.tick();
    assert.match(app.face.textContent, /1 face detected/);
});

test('warning popup precedes sustained multiple-face stop and blocks answering', async () => {
    const app = setup(false, true, async () => ({detect: async () => [{}, {}], close() {}}), true);
    await settle(); await app.tick(); app.advance(1000); await app.tick();
    assert.equal(app.dialog.open, true);
    assert.match(app.heading.textContent, /Only one person/);
    assert.equal(app.form.hidden, false);
    app.advance(2000); await app.tick(); await settle();
    assert.equal(app.panel.dataset.stopped, '1');
    assert.equal(app.form.hidden, true);
    assert.match(app.message.textContent, /saving the stop/);
    assert.ok(app.requests.some(e => e.type === 'multiple_faces'));
    let blocked = false; app.listeners.submit({preventDefault() {blocked=true;}});
    assert.equal(blocked, true);
    let canceled = false; app.dialogListeners.cancel({preventDefault() {canceled=true;}});
    assert.equal(canceled, true);
});
test('a brief face absence recovers without stopping the attempt', async () => {
    let faces = [];
    const app = setup(false, true, async () => ({detect: async () => faces, close() {}}), true);
    await settle(); await app.tick(); app.advance(2000); await app.tick();
    assert.match(app.heading.textContent, /Return to the camera/);
    faces = [{}]; app.advance(1000); await app.tick(); app.advance(10000); await app.tick();
    assert.equal(app.form.hidden, false);
    assert.equal(app.requests.some(e => e.type === 'no_face'), false);
});

test('a sustained phone triggers one warning then a review stop', async () => {
    const app = setup(false, true, async () => ({detect: async () => [{}], enableObjects: async () => {}, detectObjects: async () => ['cell phone'], close() {}}), true, {objectChecks: true});
    await settle(); await app.tick(); app.advance(3000); await app.tick(); await settle();
    assert.match(app.heading.textContent, /Remove the item/);
    assert.equal(app.requests.filter(e => e.type === 'warning_phone').length, 1);
    assert.equal(app.form.hidden, false);
    app.advance(5000); await app.tick(); await settle();
    assert.equal(app.form.hidden, true);
    assert.equal(app.requests.filter(e => e.type === 'phone_detected').length, 1);
});
test('warning allowance survives question reloads', async () => {
    const storage = new Map();
    const factory = async () => ({detect: async () => [], close() {}});
    const first = setup(false, true, factory, false, {storage});
    await settle(); await first.tick(); first.advance(2000); await first.tick(); await settle();
    assert.equal(first.dialog.open, true);
    const second = setup(false, true, factory, false, {storage});
    await settle(); await second.tick(); second.advance(2000); await second.tick(); await settle();
    assert.equal(second.dialog.open, false);
    assert.equal(second.requests.some(e => e.type.startsWith('warning_')), false);
    assert.match(second.warning.textContent, /Warning used/);
});
test('object-engine failure does not become an item incident or stop faces', async () => {
    const app = setup(false, true, async () => ({detect: async () => [{}], enableObjects: async () => {throw Error('model');}, close() {}}), true, {objectChecks:true});
    await settle(); await app.tick(); await settle();
    assert.match(app.face.textContent, /1 face detected/);
    assert.equal(app.form.hidden, false);
    assert.ok(app.requests.some(e => e.type === 'object_detection_unavailable'));
    assert.equal(app.requests.some(e => e.type === 'phone_detected'), false);
});

test('strict hidden-tab policy blocks the exam immediately and sends the event', async () => {
    const app = setup(false, true, undefined, true, {visibilityStop:true});
    await settle(); app.document.hidden=true; app.listeners.visibilitychange(); await settle();
    assert.equal(app.form.hidden, true);
    assert.ok(app.requests.some(e=>e.type==='tab_hidden'));
});
test('normal exam form navigation does not trigger hidden-tab stop', async () => {
    const app = setup(false, true, undefined, true, {visibilityStop:true});
    await settle(); app.listeners.submit({defaultPrevented:false, target:{matches:()=>true}});
    app.document.hidden=true; app.listeners.visibilitychange(); await settle();
    assert.equal(app.form.hidden, false);
    assert.equal(app.requests.some(e=>e.type==='tab_hidden'), false);
});
test('opening a previous-question link in another tab does not disable supervision', async () => {
    const app = setup(false, true, undefined, true, {visibilityStop:true});
    await settle(); app.listeners.click({defaultPrevented:false,button:0,ctrlKey:true,target:{closest:()=>true}});
    app.document.hidden=true; app.listeners.visibilitychange(); await settle();
    assert.equal(app.form.hidden, true);
});

test('a new non-person category after setup receives one warning and stops for review', async () => {
    const app = setup(false,true,async()=>({detect:async()=>[{}],enableObjects:async()=>{},detectObjects:async()=>['chair','remote'],close(){}}),true,{objectChecks:true,newObjectChecks:true,sceneBaseline:['chair']});
    await settle(); await app.tick(); app.advance(3000); await app.tick(); await settle();
    assert.ok(app.requests.some(e=>e.type==='warning_object'));
    app.advance(5000); await app.tick(); await settle();
    assert.ok(app.requests.some(e=>e.type==='new_object_detected'));
    assert.equal(app.form.hidden,true);
});
test('established background categories do not become new-object violations', async () => {
    const app = setup(false,true,async()=>({detect:async()=>[{}],enableObjects:async()=>{},detectObjects:async()=>['chair'],close(){}}),true,{objectChecks:true,newObjectChecks:true,sceneBaseline:['chair']});
    await settle(); await app.tick(); app.advance(12000); await app.tick(); await settle();
    assert.equal(app.form.hidden,false);
    assert.equal(app.requests.some(e=>e.type==='new_object_detected'),false);
});

test('persistent window focus loss stops a new guarded attempt', async () => {
    const app=setup(false,true,undefined,true,{focusGuard:true}); await settle();
    app.setFocus(false); app.windowEvents.blur();
    assert.equal(app.form.hidden,false);
    app.runTimers(); await settle();
    assert.equal(app.form.hidden,true);
    assert.ok(app.requests.some(e=>e.type==='window_focus_lost'));
});
test('a brief focus transition and preflight do not stop an exam', async () => {
    const app=setup(false,true,undefined,true,{focusGuard:true}); await settle();
    app.setFocus(false); app.windowEvents.blur(); app.setFocus(true); app.windowEvents.focus(); app.runTimers(); await settle();
    assert.equal(app.form.hidden,false);
    const pre=setup(true,true,undefined,true,{focusGuard:true}); await pre.button.click();
    pre.setFocus(false); pre.windowEvents.blur(); pre.runTimers();
    assert.equal(pre.form.hidden,false);
});
test('reported PrintScreen shortcut stops once but does not claim an actual screenshot', async () => {
    const app=setup(false,true,undefined,true,{focusGuard:true}); await settle();
    app.listeners.keydown({key:'PrintScreen'}); app.listeners.keyup({key:'PrintScreen'}); await settle();
    assert.equal(app.form.hidden,true);
    assert.equal(app.requests.filter(e=>e.type==='capture_shortcut').length,1);
});
test('ordinary keys and older attempts do not trigger capture stops', async () => {
    const app=setup(false,true,undefined,true,{focusGuard:true}); await settle();
    app.listeners.keydown({key:'s',ctrlKey:true});
    assert.equal(app.form.hidden,false);
    const old=setup(false,true,undefined,true); await settle(); old.listeners.keydown({key:'PrintScreen'});
    assert.equal(old.form.hidden,false);
});
