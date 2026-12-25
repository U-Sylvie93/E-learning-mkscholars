import {createServer} from 'node:http';
import {readFile, mkdtemp, rm} from 'node:fs/promises';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {spawn} from 'node:child_process';
import {resolve, extname} from 'node:path';
import assert from 'node:assert/strict';

// Real Chromium/WASM smoke check. Optional fixture is a user-supplied screenshot,
// read locally for this run only; it is never copied into the public directory.
const fixture = process.argv[2];
const fixtureData = fixture ? 'data:image/png;base64,' + (await readFile(fixture)).toString('base64') : '';
const liveOrigin = process.env.LIVE_EXAM_ORIGIN;
const objectFixture = process.env.SMOKE_OBJECT_FIXTURE === '1';
const server = createServer(async (req, res) => {
    try {
        if (liveOrigin) res.setHeader('Access-Control-Allow-Origin', liveOrigin);
        if (req.url === '/') { res.end('<!doctype html><title>Face detector smoke test</title>'); return; }
        const path = resolve('public', '.' + req.url.split('?')[0]);
        if (!path.startsWith(resolve('public') + '/'.replace('/', process.platform === 'win32' ? '\\' : '/'))) { res.writeHead(403).end(); return; }
        const body = await readFile(path);
        res.setHeader('Content-Type', ({'.mjs':'text/javascript', '.js':'text/javascript', '.wasm':'application/wasm', '.png':'image/png'})[extname(path)] || 'application/octet-stream');
        res.end(body);
    } catch { res.writeHead(404).end(); }
});
await new Promise(r => server.listen(0, '127.0.0.1', r));
const browser = process.env.CHROME_BIN || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const profile = await mkdtemp(join(tmpdir(), 'mk-face-smoke-'));
const chrome = spawn(browser, ['--user-data-dir=' + profile, '--headless', '--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--no-sandbox', '--disable-dev-shm-usage', '--remote-debugging-port=0', '--no-first-run', 'about:blank'], {stdio: ['ignore', 'ignore', 'pipe'], windowsHide: true});
let socket;
const timeout = setTimeout(() => { console.error('Browser smoke test timed out'); chrome.kill(); server.close(); process.exit(1); }, 90000);
try {
    const endpoint = await new Promise((resolve, reject) => {
        let logs = '';
        chrome.stderr.on('data', chunk => { logs += chunk; const m = logs.match(/DevTools listening on (ws:\/\/[^\s]+)/); if (m) resolve(m[1]); });
        chrome.on('error', reject); chrome.on('exit', code => reject(Error('Chrome exited: ' + code)));
    });
    socket = new WebSocket(endpoint);
    await new Promise((r,j) => { socket.onopen = r; socket.onerror = j; });
    let next = 0; const pending = new Map();
    socket.onmessage = e => { const message = JSON.parse(e.data); const p = pending.get(message.id); if (p) { pending.delete(message.id); message.error ? p.reject(Error(JSON.stringify(message.error))) : p.resolve(message.result); } };
    const send = (method, params = {}, sessionId) => new Promise((resolve, reject) => { const id = ++next; pending.set(id, {resolve, reject}); socket.send(JSON.stringify({id, method, params, sessionId})); });
    const {targetId} = await send('Target.createTarget', {url:'about:blank'});
    const {sessionId} = await send('Target.attachToTarget', {targetId, flatten:true});
    await send('Page.enable', {}, sessionId);
    await send('Page.navigate', {url:liveOrigin || 'http://127.0.0.1:' + server.address().port + '/'}, sessionId);
    // Evaluate only after navigation has replaced about:blank.
    for (let i=0; i<100; i++) {
        const r = await send('Runtime.evaluate', {expression:'location.origin', returnByValue:true}, sessionId);
        if (r.result.value?.startsWith(liveOrigin || 'http://127.0.0.1:')) break;
        await new Promise(r=>setTimeout(r,50));
    }
    const result = await send('Runtime.evaluate', {awaitPromise:true, returnByValue:true, expression:`(async () => {
        const {createDetector} = await import('/js/exam-face-detector.mjs');
        const detector = await createDetector();
        const canvas = document.createElement('canvas'); canvas.width=320; canvas.height=240; canvas.currentTime=1;
        const ctx = canvas.getContext('2d'); ctx.fillStyle='white'; ctx.fillRect(0,0,320,240);
        const counts = {blank: detector.detect(canvas).length};
        await detector.enableObjects({broad:true});
        counts.blankObjects = detector.detectObjects(canvas).length;
        if (${Boolean(fixture) && !objectFixture}) {
            const img = new Image(); img.crossOrigin='anonymous'; img.src=${JSON.stringify(fixtureData)}; await img.decode();
            ctx.drawImage(img,40,210,144,81,0,0,320,240); canvas.currentTime=2;
            counts.single = detector.detect(canvas).length;
            ctx.fillStyle='white'; ctx.fillRect(0,0,320,240); ctx.drawImage(img,70,225,85,80,0,40,160,150); ctx.drawImage(img,70,225,85,80,160,40,160,150); canvas.currentTime=3;
            counts.multiple = detector.detect(canvas).length;
        }
        if (${Boolean(fixture) && objectFixture}) {
            const img = new Image(); img.crossOrigin='anonymous'; img.src=${JSON.stringify(fixtureData)}; await img.decode();
            canvas.width=640; canvas.height=480;
            ctx.drawImage(img,33,110,143,80,0,0,640,480); canvas.currentTime=4;
            counts.fixtureItems = detector.detectObjects(canvas);
        }
        detector.close(); return counts;
    })()`}, sessionId);
    if (result.exceptionDetails) throw Error(JSON.stringify(result.exceptionDetails));
    console.log('Model face counts:', JSON.stringify(result.result.value));
    assert.equal(result.result.value.blank, 0);
    assert.equal(result.result.value.blankObjects, 0);
    if (fixture && !objectFixture) { assert.equal(result.result.value.single, 1); assert.ok(result.result.value.multiple >= 2); }
    if (objectFixture && process.env.SMOKE_EXPECT_PHONE === '1') assert.ok(result.result.value.fixtureItems.includes('cell phone'), 'The supplied phone fixture was not recognized');
    console.log('Real browser model inference passed:', JSON.stringify(result.result.value));
} finally { clearTimeout(timeout); socket?.close(); chrome.kill(); server.closeAllConnections(); server.close();
    if (resolve(profile).startsWith(resolve(tmpdir()) + (process.platform === 'win32' ? '\\' : '/') + 'mk-face-smoke-')) await rm(profile, {recursive:true, force:true, maxRetries:10, retryDelay:200}).catch(()=>{});
}
