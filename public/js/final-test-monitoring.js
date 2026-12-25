(() => {
    const panel = document.querySelector('[data-monitoring]');
    if (!panel || panel.dataset.initialized) return;
    panel.dataset.initialized = '1';
    const preflight = panel.dataset.preflight === '1';
    const video = panel.querySelector('video');
    const status = panel.querySelector('[data-monitoring-status]');
    const faceStatus = panel.querySelector('[data-face-status]');
    const button = panel.querySelector('button');
    let stream, leaving = false, busy = false, detector, faceSince = 0, faceType = '', lastFaceEvent = 0;
    const warning = panel.querySelector('[data-integrity-warning]');
    let warnings = Number(panel.dataset.warningCount || 0);
    const renderWarnings = () => {
        if (warning && warnings) warning.textContent = warnings >= 3 ? warnings + ' incidents — instructor review recommended. No automatic penalty.' : 'Warning ' + warnings + ': stay visible and keep the exam tab open.';
    };
    const warn = () => { if (!preflight) { warnings++; renderWarnings(); } };
    renderWarnings();
    const queue = [];
    let flushing = false;
    const flush = async () => {
        if (flushing || !navigator.onLine) return;
        flushing = true;
        try {
            while (queue.length) {
                const response = await fetch(panel.dataset.endpoint, {
                    method: 'POST', credentials: 'same-origin', keepalive: true,
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content},
                    body: JSON.stringify(queue[0]),
                });
                if (!response.ok) {
                    status.textContent = 'Monitoring log could not be saved. Reconnect or contact your instructor; your answers are unaffected.';
                    if ([403, 409, 419, 422].includes(response.status)) queue.shift();
                    break;
                }
                queue.shift();
            }
        } catch { status.textContent = 'Connection interrupted. Monitoring logs will retry while this page stays open.'; }
        finally { flushing = false; }
    };
    const log = (type, seconds = 0) => {
        if (preflight || leaving) return;
        if (queue.length < 100) queue.push({event_key: crypto.randomUUID(), type, duration_seconds: Math.min(86400, Math.max(0, Math.round(seconds)))});
        flush();
    };
    const checked = ready => document.querySelectorAll('[data-camera-checked]').forEach(input => input.value = ready ? '1' : '0');
    if ('FaceDetector' in window) {
        try { detector = new window.FaceDetector({fastMode: true, maxDetectedFaces: 3}); } catch {}
    }
    faceStatus.textContent = detector ? 'Face-presence checks run on this device; detection can be inaccurate.' : 'Face-presence detection is unavailable in this browser. Only camera and tab events are monitored.';
    const start = async () => {
        if (busy) return;
        busy = true;
        checked(false);
        try {
            stream?.getTracks().forEach(track => track.stop());
            stream = await navigator.mediaDevices.getUserMedia({video: {width: {ideal: 320}, height: {ideal: 240}}, audio: false});
            video.srcObject = stream;
            await video.play();
            checked(true);
            status.textContent = 'Camera connected. Keep this page open and your face visible.';
            log('camera_ready');
            stream.getVideoTracks().forEach(track => {
                const interrupted = () => {
                    if (leaving) return;
                    checked(false);
                    status.textContent = 'Camera interrupted. Please reconnect. Saved answers are unaffected.';
                    log('camera_interrupted');
                };
                track.addEventListener('ended', interrupted);
                track.addEventListener('mute', interrupted);
                track.addEventListener('unmute', () => { checked(true); status.textContent = 'Camera connected.'; log('camera_ready'); });
            });
        } catch {
            status.textContent = 'Camera unavailable. Allow camera access in your browser and reconnect, or contact your instructor.';
            log('camera_unavailable');
        } finally { busy = false; }
    };
    button.addEventListener('click', start);
    document.addEventListener('submit', event => {
        if (preflight && document.querySelector('[data-camera-checked]')?.value !== '1') {
            event.preventDefault();
            status.textContent = 'Complete the camera check before starting or resuming.';
        }
    });
    let hiddenAt = null;
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) { hiddenAt = Date.now(); log('tab_hidden'); }
        else if (hiddenAt) { warn(); log('tab_hidden', (Date.now() - hiddenAt) / 1000); hiddenAt = null; }
    });
    const interval = setInterval(async () => {
        flush();
        if (!detector || busy || document.hidden || video.readyState < 2) return;
        busy = true;
        try {
            const faces = await detector.detect(video);
            const type = faces.length === 0 ? 'no_face' : faces.length > 1 ? 'multiple_faces' : '';
            if (type !== faceType) { faceType = type; faceSince = Date.now(); }
            if (type && Date.now() - faceSince >= 10000 && Date.now() - lastFaceEvent >= 30000) {
                status.textContent = type === 'no_face' ? 'No face detected. Check your camera position and lighting.' : 'Multiple faces detected. Please check your surroundings.';
                warn();
                log(type, (Date.now() - faceSince) / 1000);
                lastFaceEvent = Date.now();
            }
        } catch { detector = null; faceStatus.textContent = 'Face checks unavailable. Camera and tab monitoring continue.'; log('face_detection_unavailable'); }
        finally { busy = false; }
    }, 3000);
    window.addEventListener('pagehide', () => { leaving = true; clearInterval(interval); stream?.getTracks().forEach(track => track.stop()); });
    window.addEventListener('online', flush);
    window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
    if (!preflight) { if (!detector) log('face_detection_unavailable'); start(); }
})();
