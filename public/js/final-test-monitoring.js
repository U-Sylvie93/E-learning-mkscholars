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
    let warnedOnce = panel.dataset.warningUsed === '1';
    const warningKey = 'mk-exam-warning-' + panel.dataset.attemptId;
    try { if (panel.dataset.attemptId && window.sessionStorage?.getItem(warningKey)) warnedOnce = true; } catch {}
    const rememberWarning = () => {
        warnedOnce = true;
        try { if (panel.dataset.attemptId) window.sessionStorage?.setItem(warningKey, '1'); } catch {}
        if (warning) warning.textContent = 'Warning used · another sustained incident will stop this attempt';
    };
    if (warnedOnce) rememberWarning();
    else if (warning) warning.textContent = 'One warning available for this attempt';
    const objectChecks = panel.dataset.objectChecks === '1';
    const newObjectChecks = panel.dataset.newObjectChecks === '1';
    let sceneBaseline = null, baselineSamples = 0;
    const baselineCandidates = new Set();
    const baselineKey = 'mk-exam-baseline-' + panel.dataset.attemptId;
    try {
        const saved = JSON.parse(panel.dataset.sceneBaseline || 'null');
        const cached = panel.dataset.attemptId ? JSON.parse(window.sessionStorage?.getItem(baselineKey) || 'null') : null;
        const chosen = saved ?? cached;
        if (Array.isArray(chosen)) sceneBaseline = chosen.filter(x=>typeof x === 'string');
    } catch {}
    const rememberBaseline = labels => {
        sceneBaseline = labels.filter(x=>typeof x === 'string' && !['person','cell phone','book'].includes(x));
        try { if (panel.dataset.attemptId) window.sessionStorage?.setItem(baselineKey, JSON.stringify(sceneBaseline)); } catch {}
    };
    const objectStatus = panel.querySelector('[data-object-status]');
    let objectReady = false, objectLabels = [], lastObjectCheck = 0;
    let intentionalNavigation = false;
    const focusGuard = panel.dataset.focusGuard === '1';
    let focusArmed = false, focusTimer = null;
    const visibilityStop = panel.dataset.visibilityStop === '1';
    let stopped = false, earlyWarning = false, warningGraceUntil = 0;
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
    dialog?.addEventListener('cancel', event => event.preventDefault());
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
            ? 'An exam supervision event raised a suspected exam integrity issue. Your instructor has been notified. Previously saved answers are preserved. Only your instructor can resume the attempt. This is not a finding that you cheated.'
            : 'An exam supervision event raised a suspected exam integrity issue. Answering is stopped. We are saving the stop and notifying your instructor; if offline, keep this page open and reconnect. This is not a finding that you cheated.');
        stream?.getTracks().forEach(track => track.stop());
    };
    const scheduleFocusCheck = () => {
        if (!focusGuard || !focusArmed || preflight || stopped || leaving || intentionalNavigation) return;
        if (focusTimer !== null) clearTimeout(focusTimer);
        focusTimer = setTimeout(() => {
            focusTimer = null;
            if (!stopped && !leaving && !intentionalNavigation && !document.hasFocus()) {
                stopAttempt(false); log('window_focus_lost');
            }
        }, 750);
    };
    window.addEventListener('blur', scheduleFocusCheck);
    window.addEventListener('focus', () => { if (focusTimer !== null) clearTimeout(focusTimer); focusTimer = null; });
    const captureShortcut = event => {
        if (!focusGuard || !focusArmed || preflight || stopped || leaving || intentionalNavigation || event.repeat) return;
        const key = (event.key || '').toLowerCase();
        const code = (event.code || '').toLowerCase();
        const reported = key === 'printscreen' || (event.metaKey && event.shiftKey && (key === 's' || ['digit3','digit4','digit5'].includes(code)));
        if (reported) { stopAttempt(false); log('capture_shortcut'); }
    };
    document.addEventListener('keydown', captureShortcut, true);
    document.addEventListener('keyup', captureShortcut, true);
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
                    if (result.warning_used) rememberWarning();
                    if (Array.isArray(result.baseline_labels)) rememberBaseline(result.baseline_labels);
                    if (result.stopped) stopAttempt(true);
                }
                queue.shift();
            }
        } catch { status.textContent = 'Connection interrupted. Monitoring logs will retry while this page stays open.'; }
        finally { flushing = false; }
    };
    const log = (type, seconds = 0, extra = {}) => {
        if (preflight || leaving) return;
        if (queue.length < 100) queue.push({event_key: crypto.randomUUID(), type, duration_seconds: Math.min(86400, Math.max(0, Math.round(seconds))), ...extra});
        flush();
    };
    const checked = ready => document.querySelectorAll('[data-camera-checked]').forEach(input => {
        input.value = ready ? '1' : '0';
        const startButton = input.form?.querySelector('[data-camera-gated-submit]');
        if (startButton) startButton.disabled = !ready;
    });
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
        focusArmed = false;
        checked(false);
        faceSince = 0; faceType = ''; objectLabels = [];
        try {
            stream?.getTracks().forEach(track => track.stop());
            stream = await navigator.mediaDevices.getUserMedia({video: {facingMode: {ideal: 'user'}, width: {ideal: 640}, height: {ideal: 480}}, audio: false});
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
            if (objectChecks && detector?.enableObjects) {
                if (objectStatus) objectStatus.textContent = 'Loading private phone and book checks…';
                try {
                    await detector.enableObjects({broad:newObjectChecks}); objectReady = true;
                    if (newObjectChecks && sceneBaseline !== null) log('object_baseline', 0, {baseline_labels: sceneBaseline});
                    if (objectStatus) objectStatus.textContent = 'Phone and book checks active · keep prohibited items out of view';
                } catch {
                    objectReady = false;
                    if (objectStatus) objectStatus.textContent = 'Object checks could not load. Reconnect to retry; face checks continue.';
                    log('object_detection_unavailable');
                }
            }
        } catch {
            status.textContent = 'Camera unavailable. Allow camera access in your browser and reconnect, or contact your instructor.';
            log('camera_unavailable');
        } finally {
            busy = false;
            focusArmed = Boolean(stream?.getVideoTracks().some(track => track.readyState === 'live'));
            if (focusArmed && typeof document.hasFocus === 'function' && !document.hasFocus()) scheduleFocusCheck();
        }
    };
    button.addEventListener('click', start);
    document.addEventListener('submit', event => {
        if (stopped) { event.preventDefault(); return; }
        if (!event.defaultPrevented && event.target?.matches('[data-quiz-guard]')) intentionalNavigation = true;
        if (preflight && document.querySelector('[data-camera-checked]')?.value !== '1') {
            event.preventDefault();
            status.textContent = 'Complete the camera check before starting or resuming.';
        }
    });
    document.addEventListener('click', event => {
        if (!event.defaultPrevented && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey && event.target?.closest('[data-exam-navigation]')) intentionalNavigation = true;
    });
    let hiddenAt = null;
    document.addEventListener('visibilitychange', () => {
        faceSince = 0; faceType = '';
        if (leaving || intentionalNavigation) return;
        if (!preflight && visibilityStop && document.hidden && !stopped) { stopAttempt(false); log('tab_hidden'); return; }
        if (document.hidden) { hiddenAt = Date.now(); log('tab_hidden'); }
        else if (hiddenAt) { log('tab_hidden', (Date.now() - hiddenAt) / 1000); hiddenAt = null; }
    });
    const interval = setInterval(async () => {
        flush();
        if (!detector || busy || stopped || leaving || document.hidden || video.readyState < 2 || !stream?.getVideoTracks().some(track => track.readyState === 'live' && !track.muted)) { faceSince = 0; faceType = ''; return; }
        busy = true;
        try {
            const faces = await detector.detect(video);
            if (faces === null) return;
            faceStatus.textContent = faces.length === 1 ? '1 face detected · monitoring active' : faces.length === 0 ? 'No face visible · return to the camera view' : faces.length + ' faces detected · only the student should be visible';
            if (objectReady && Date.now() - lastObjectCheck >= 2000) {
                lastObjectCheck = Date.now();
                try {
                    const labels = await detector.detectObjects(video);
                    if (labels !== null) {
                        objectLabels = labels;
                        if (newObjectChecks && sceneBaseline === null) {
                            labels.filter(x=>!['person','cell phone','book'].includes(x)).forEach(x=>baselineCandidates.add(x));
                            baselineSamples++;
                            if (baselineSamples >= 3) {
                                rememberBaseline([...baselineCandidates]);
                                log('object_baseline', 0, {baseline_labels: sceneBaseline});
                            }
                        }
                    }
                } catch {
                    objectReady = false; objectLabels = [];
                    if (objectStatus) objectStatus.textContent = 'Object checks interrupted. Reconnect to retry; face checks continue.';
                    log('object_detection_unavailable');
                }
            }
            const objectType = objectLabels.includes('cell phone') ? 'phone_detected' : objectLabels.includes('book') ? 'book_detected' : newObjectChecks && sceneBaseline !== null && objectLabels.some(x=>x !== 'person' && !sceneBaseline.includes(x)) ? 'new_object_detected' : '';
            if (objectReady && objectStatus) objectStatus.textContent = objectType ? (objectType === 'phone_detected' ? 'Possible phone visible' : objectType === 'book_detected' ? 'Possible book visible' : 'New object detected') + ' · remove it from view' : newObjectChecks ? (sceneBaseline === null ? 'Setup scan: keep the camera still and loose items out of view…' : 'New-object checks active · keep the camera fixed') : 'Phone and book checks active';
            const type = objectType || (faces.length === 0 ? 'no_face' : faces.length > 1 ? 'multiple_faces' : '');
            if (type !== faceType) { faceType = type; faceSince = Date.now(); earlyWarning = false; }
            const objectIssue = ['phone_detected','book_detected','new_object_detected'].includes(type);
            const warningDelay = objectIssue ? 3000 : type === 'no_face' ? 2000 : 1000;
            const stopDelay = objectIssue ? 8000 : type === 'multiple_faces' ? 3000 : 10000;
            if (!preflight && type && !warnedOnce && !earlyWarning && Date.now() - faceSince >= warningDelay) {
                earlyWarning = true;
                warningGraceUntil = Date.now() + (stopDelay - warningDelay);
                rememberWarning();
                const warningType = objectIssue ? (type === 'phone_detected' ? 'warning_phone' : type === 'book_detected' ? 'warning_book' : 'warning_object') : 'warning_' + type;
                log(warningType, (Date.now() - faceSince) / 1000);
                showDialog(objectIssue ? 'Remove the item from camera view' : type === 'no_face' ? 'Return to the camera view' : 'Only one person may be visible',
                    (objectIssue ? 'An item has been detected in the camera view. Remove it now.' : type === 'no_face' ? 'Your face is not visible. Check your position and lighting.' : 'More than one face is visible. Ask the other person to leave the camera view.') +
                    ' This is your only warning for this attempt.' + (autoStop ? ' If this continues, or another sustained incident occurs, the test will stop and your instructor will be notified.' : ' Your instructor may review this incident.'));
            }
            if (type && Date.now() >= warningGraceUntil && Date.now() - faceSince >= stopDelay && Date.now() - lastFaceEvent >= 30000) {
                status.textContent = objectIssue ? 'A possible prohibited item remained visible.' : type === 'no_face' ? 'No face detected. Check your position and lighting.' : 'Multiple faces detected.';
                if (autoStop && !preflight) stopAttempt(false);
                log(type, (Date.now() - faceSince) / 1000);
                lastFaceEvent = Date.now();
            }
        } catch { detector?.close(); detector = null; faceStatus.textContent = 'Face detection interrupted. Reconnect the camera to retry.'; log('face_detection_unavailable'); }
        finally { busy = false; }
    }, 1000);
    window.addEventListener('pagehide', () => { leaving = true; if (focusTimer !== null) clearTimeout(focusTimer); clearInterval(interval); detector?.close(); detector = null; stream?.getTracks().forEach(track => track.stop()); });
    window.addEventListener('online', flush);
    window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
    if (!preflight) start();
})();
