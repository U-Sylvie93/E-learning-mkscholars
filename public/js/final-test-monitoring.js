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
    let stopped = false, earlyWarning = false;
    const autoStop = panel.dataset.autoStop === '1';
    const dialog = panel.querySelector('[data-supervision-dialog]');
    const dismiss = panel.querySelector('[data-dialog-dismiss]');
    const showDialog = (title, message) => {
        const heading = panel.querySelector('[data-dialog-title]');
        const body = panel.querySelector('[data-dialog-message]');
        if (heading) heading.textContent = title;
        if (body) body.textContent = message;
        if (dialog && !dialog.open) dialog.showModal();
    };
    dismiss?.addEventListener('click', () => { if (!stopped) dialog?.close(); });
    dialog?.addEventListener('cancel', event => { if (stopped) event.preventDefault(); });
    const stopAttempt = confirmed => {
        stopped = true;
        panel.dataset.stopped = '1';
        const form = document.querySelector('[data-quiz-guard]');
        if (form) { form.hidden = true; form.setAttribute('inert', ''); }
        if (dismiss) dismiss.hidden = true;
        const returnLink = panel.querySelector('[data-dialog-return]');
        if (returnLink) returnLink.hidden = false;
        button.disabled = true;
        status.textContent = 'Test stopped — instructor review required.';
        showDialog('Your final test has been stopped', confirmed
            ? 'A sustained camera incident raised a suspected exam integrity issue. Your instructor has been notified. Previously saved answers are preserved. Only your instructor can resume the attempt. This is not a finding that you cheated.'
            : 'A sustained camera incident raised a suspected exam integrity issue. Answering is stopped. We are saving the stop and notifying your instructor; if offline, keep this page open and reconnect. This is not a finding that you cheated.');
        stream?.getTracks().forEach(track => track.stop());
    };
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
                if (response.status === 200) {
                    const result = await response.json();
                    if (result.stopped) stopAttempt(true);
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
    let detectorLoading = null;
    const loadDetector = async () => {
        if (detector) return;
        if (detectorLoading) return detectorLoading;
        faceStatus.textContent = 'Loading private face detection…';
        detectorLoading = (async () => {
            try {
                const factory = window.mkCreateFaceDetector || (await import(panel.dataset.faceModule)).createDetector;
                const loaded = await factory();
                if (leaving || stopped) { loaded.close(); return; }
                detector = loaded;
                faceSince = 0; faceType = ''; lastFaceEvent = 0;
                faceStatus.textContent = 'Face detection ready. Waiting for a camera frame…';
            } catch {
                faceStatus.textContent = 'Face detection could not load. Check your connection and reconnect the camera to retry. Camera and tab events continue.';
                log('face_detection_unavailable');
            } finally { detectorLoading = null; }
        })();
        return detectorLoading;
    };
    const start = async () => {
        if (busy || stopped) return;
        busy = true;
        checked(false);
        faceSince = 0; faceType = '';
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
            await loadDetector();
        } catch {
            status.textContent = 'Camera unavailable. Allow camera access in your browser and reconnect, or contact your instructor.';
            log('camera_unavailable');
        } finally { busy = false; }
    };
    button.addEventListener('click', start);
    document.addEventListener('submit', event => {
        if (stopped) { event.preventDefault(); return; }
        if (preflight && document.querySelector('[data-camera-checked]')?.value !== '1') {
            event.preventDefault();
            status.textContent = 'Complete the camera check before starting or resuming.';
        }
    });
    let hiddenAt = null;
    document.addEventListener('visibilitychange', () => {
        faceSince = 0; faceType = '';
        if (document.hidden) { hiddenAt = Date.now(); log('tab_hidden'); }
        else if (hiddenAt) { warn(); log('tab_hidden', (Date.now() - hiddenAt) / 1000); hiddenAt = null; }
    });
    const interval = setInterval(async () => {
        flush();
        if (!detector || busy || stopped || leaving || document.hidden || video.readyState < 2 || !stream?.getVideoTracks().some(track => track.readyState === 'live' && !track.muted)) { faceSince = 0; faceType = ''; return; }
        busy = true;
        try {
            const faces = await detector.detect(video);
            if (faces === null) return;
            faceStatus.textContent = faces.length === 1 ? '1 face detected · monitoring active' : faces.length === 0 ? 'No face visible · return to the camera view' : faces.length + ' faces detected · only the student should be visible';
            const type = faces.length === 0 ? 'no_face' : faces.length > 1 ? 'multiple_faces' : '';
            if (type !== faceType) { faceType = type; faceSince = Date.now(); earlyWarning = false; }
            if (!preflight && type && !earlyWarning && Date.now() - faceSince >= (type === 'no_face' ? 2000 : 1000)) {
                earlyWarning = true;
                showDialog(type === 'no_face' ? 'Return to the camera view' : 'Only one person may be visible',
                    (type === 'no_face' ? 'Your face is not visible. Check your camera position and lighting.' : 'More than one face is visible. Ask the other person to leave the camera view.') +
                    (autoStop ? ' If this continues, your test will stop and your instructor will be notified.' : ' This incident may be reviewed by your instructor.'));
            }
            if (type && Date.now() - faceSince >= (type === 'multiple_faces' ? 3000 : 10000) && Date.now() - lastFaceEvent >= 30000) {
                status.textContent = type === 'no_face' ? 'No face detected. Check your camera position and lighting.' : 'Multiple faces detected. Please check your surroundings.';
                warn();
                if (autoStop && !preflight) stopAttempt(false);
                log(type, (Date.now() - faceSince) / 1000);
                lastFaceEvent = Date.now();
            }
        } catch { detector?.close(); detector = null; faceStatus.textContent = 'Face detection interrupted. Reconnect the camera to retry.'; log('face_detection_unavailable'); }
        finally { busy = false; }
    }, 1000);
    window.addEventListener('pagehide', () => { leaving = true; clearInterval(interval); detector?.close(); detector = null; stream?.getTracks().forEach(track => track.stop()); });
    window.addEventListener('online', flush);
    window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
    if (!preflight) start();
})();
