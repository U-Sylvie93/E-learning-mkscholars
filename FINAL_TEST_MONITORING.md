# Final test camera monitoring

Deployment: run `php artisan migrate` and enable the Laravel scheduler (`php artisan schedule:run` every minute). Monitoring defaults off. Instructors enable it from Course > Quiz attempts. The setting applies only to new attempts. Keep HTTPS enabled.

Only incident metadata is transmitted. No microphone, snapshots, video, face embeddings or identity matching. The scheduled monitoring:prune command removes events older than 30 days and review notes 30 days after review. Review status is independent of academic results. Arrange an alternative assessment for students unable to use cameras.

Camera access is checked before starting/resuming. Existing question navigation reloads the page and reacquires the camera; monitoring is not continuous across navigation. Browser-native FaceDetector is optional and unavailable in many browsers. The student and instructor UI disclose this; unsupported devices still report camera and tab events. These observations are untrusted client reports, can be bypassed and never establish misconduct or continuous coverage. A tab interval produces an initial event and another with elapsed duration on return. Server timestamps are receipt times.

Network failures retry in memory while a page remains open; events can be lost on navigation or close. No automatic grade changes, penalties or blocked answer submission during monitoring problems. Camera failures before the attempt starts require retry or instructor-arranged accommodation. Instructors can disable monitoring for future attempts, including an alternative attempt.

Validation: node --test tests/js/final-test-monitoring.test.mjs; php artisan test --filter=GuidedQuizExamModeTest. PHP and vendor dependencies were unavailable in the implementation workspace, so backend execution and browser/device testing remain required on staging. Verify permission denial, camera unplug, offline recovery, multiple question navigation, unauthorized student/instructor access, review persistence, scheduler deletion and unchanged grading before production enablement.

## Integrity warnings and decisions

Research basis: OIA Good Practice Framework, academic disciplinary procedures: https://www.oiahe.org.uk/resources-and-publications/good-practice-framework/disciplinary-procedures/part-a-academic-disciplinary-procedures/ . Its guidance supports proportionate sanctions, an opportunity to respond, reasons and an appeal process. The thresholds and interface here are product defaults, not a regulator-prescribed policy or a claim of legal compliance.

Live warnings cover returning from a hidden exam tab and sustained face-presence incidents where the browser supports detection. Three logged incidents mark the attempt for follow-up; camera failure is technical, not misconduct. No gaze inference, automatic mark deductions or automatic failure. The native face detector remains unavailable in many browsers, as disclosed in the panel.

Instructors may record a formal warning, clear a decision, or apply a 1–100 percentage-point deduction after the attempt is submitted. Deduction changes percentage/pass status, preserves answer marks and survives later manual grading. It replaces any previous deduction and cannot take the result below zero. A written evidence-based reason and fair-review acknowledgement are mandatory. Institution policy and a student response opportunity are prerequisites; incident counts alone are insufficient. Attempts predating this release retain their no-penalty policy. An issued certificate blocks percentage changes pending administrator resolution.

Results show decisions and allow the student to submit an explanation/appeal to their instructor. Independent appeal escalation is through the institution, not an automated panel. Decision history stores reviewer, reason, time and a snapshot of the student's current response; later decisions do not erase it. Academic decision history is retained with the attempt as an academic record and deleted if the attempt is deleted. The 30-day monitoring-event pruning does not delete academic decisions. This distinction must be covered by the institution's retention notice.

Validation added: penalty authorization, fair-review acknowledgement, repeated decisions not stacking, preserved raw marks, withdrawal on appeal, and live-warning behavior. Deployment CI runs these with final-test and guided-exam checks before upload. The scheduler and camera navigation/browser limitations above still apply.

## Cross-browser face counting update

The native FaceDetector dependency has been replaced by pinned @mediapipe/tasks-vision 0.10.21 with Google's BlazeFace short-range model (version 1). Browser module, WASM and model are all served from this application. No third-party requests carry camera frames. Build runs prepare-face-assets to copy the locked SDK runtime into public/vendor/mediapipe; the model is versioned in public/models. Do not omit generated vendor files when uploading public assets. Apache is configured for WASM and module MIME types.

The model runs locally on CPU approximately once per second, only on live camera frames in a visible tab. The panel shows zero/one/multiple faces. Sustained absence (10 seconds) and multiple faces (3 seconds) generate existing incident types, with a 30-second incident cooldown. A missing/failing model is a technical event with a reconnect/retry path, never a misconduct finding. No identity recognition, gaze inference or automatic grade penalties. Model accuracy depends on lighting, framing, occlusion and device performance.

Verification: six JS lifecycle/threshold tests plus real headless Chrome loading the self-hosted WASM/model. A private local-only test using the user's supplied screenshot produced counts 0, 1 and 2. The screenshot is not in source control. CI repeats blank-frame model inference in Chrome before deployment; real student hardware still needs camera permission and adequate lighting.

Model source: https://storage.googleapis.com/mediapipe-models/face_detector/blaze_face_short_range/float16/1/blaze_face_short_range.tflite . SDK usage: https://ai.google.dev/edge/mediapipe/solutions/vision/face_detector/web_js .

## Warning dialogs and instructor-review stops

New monitored attempts snapshot integrity_auto_stop=true and show the policy before starting. Existing attempts keep their previous behavior. After approximately two seconds of face absence or one second of multiple faces, a dismissible warning dialog appears. Continued absence for ten seconds or multiple faces for three seconds locally hides the answer form, freezes the displayed timer and sends the incident. Camera failure, model failure and tab visibility alone do not trigger this stop.

The server locks the attempt, records the incident once, sets a stopped timestamp/reason and creates an instructor in-app notification with a link to course attempts. Saved answers and grades remain unchanged. Answer-saving and submission acquire the same attempt lock and reject stopped attempts (HTTP 423), including direct POSTs. Refresh shows a stopped-attempt page. This is a suspected integrity issue, not a finding of cheating. Offline clients retain the pending incident only in memory and must reconnect with the page open; notification is not claimed until the server acknowledges. As with all browser-side monitoring, tampered clients can bypass event reporting.

The owning instructor can resume after review from Quiz attempts; the stopped interval is added back to the server expiry time and an instructor_resumed audit event is retained. Replayed incident UUIDs do not stop the attempt again after resume. No automatic failure, mark deduction, audio/video recording, email or external message sending is introduced. Notifications use the platform's in-app notification system.

Checks: brief absence recovery, blocking stop popup, prevention of Escape dismissal after stop, backend stop thresholds, direct answer/submit blocking, one instructor notice for retried events, instructor ownership and timer restoration, plus existing model/grade/privacy checks.

## Phones, books and one warning per attempt

New monitored attempts snapshot supervision_object_checks=true. Existing attempts retain their former monitored-object policy. EfficientDet Lite0 int8 (Google model version 1) is self-hosted and uses the pinned MediaPipe SDK. Only COCO labels cell phone and book at confidence >=0.55 are considered; persons, chairs, laptops and arbitrary objects do not trigger item warnings. The camera requests 640x480 capture; the UI preview stays compact. Objects are checked at most every two seconds; face checks continue separately. Model initialization or inference errors are technical events and do not establish misconduct or stop an attempt.

A possible phone/book must remain detected for approximately three seconds to receive the single warning. Continued visibility for eight seconds triggers the existing server-enforced stop and instructor in-app notification; the warning always gets its grace interval even if the browser stalls. Face thresholds remain 2/10 seconds for warning/stop on absence and 1/3 seconds for multiple faces. One warning is shared across these incident types for the whole attempt, not per question. A timestamp is saved under the attempt lock; retries and further warning requests cannot create more warning records. Session storage supplements the server state during navigation, retaining only a boolean keyed by attempt ID. Instructor resume does not reset the warning allowance. Tab switches are logged but do not use this allowance.

No camera image, audio or video is uploaded or recorded. Object detection cannot establish actual use or intent, distinguish every exam aid, or guarantee recognition of small, hidden or poorly lit phones. Tiny preview screenshots are not an adequate acceptance test for every object. A review stop is not an automatic misconduct finding or grade penalty. Institutions must announce the no-phone/no-book policy and arrange alternatives for open-book assessments/accommodations before enabling this supervision.

Model source: https://storage.googleapis.com/mediapipe-models/object_detector/efficientdet_lite0/int8/1/efficientdet_lite0.tflite . SDK guide: https://ai.google.dev/edge/mediapipe/solutions/vision/object_detector/web_js .

Verification adds phone-warning/stop lifecycle tests, persistence across question reloads, warning deduplication and owner notification, object-engine failure recovery, and real Chrome loading/inference of both models on a blank frame. Real-world phone accuracy is model- and framing-dependent; the synthetic lifecycle tests are not an accuracy benchmark.

## Strict tab visibility and observed validation limits

New monitored attempts snapshot supervision_strict_visibility=true. A Page Visibility hidden event (for example changing tabs or minimizing) locally blocks the form and sends tab_hidden. The server locks and stops eligible attempts, preserving answers and notifying the instructor. Normal answer-form submissions and ordinary Previous-question navigation are exempt, including protection against treating Ctrl-click as allowed navigation. Existing attempts retain their visibility policy. A page that remains visible on another monitor may not emit this event. An abrupt browser/process exit or tampered client is not reliably observable; this is not a lockdown browser.

No automatic suspension based on eye motion or a fabricated screenshot event has been added. Web pages have no reliable universal OS screenshot notification; focus/visibility changes do not establish that a screenshot was taken. Eye movement does not establish misconduct.

A local inference check of the supplied low-resolution phone screenshot returned no phone/book detections with the deployed Lite0 model. An experimental Lite2 model also did not recognize that screenshot; it was not substituted into production or included in the deployment. Phone detection for that image is a known miss, not a passed accuracy test. The live model check timed out, and the observed live browser was at Login. End-to-end verification against a signed-in disposable test attempt and notification review remains pending user access.

The smoke script now supports LIVE_EXAM_ORIGIN for read-only deployed-code testing and SMOKE_OBJECT_FIXTURE=1 for local photo diagnostics. Image data remains in browser memory. SMOKE_EXPECT_PHONE=1 makes a missed phone fail the fixture test; ordinary CI continues to verify model loading and blank-frame inference, not real-world object accuracy. No user screenshot is in the repository.

## Broader newly detected object categories

New monitored attempts snapshot supervision_new_objects=true. The object model now considers all its recognized non-person categories in broad mode, not only phone/book. It still cannot detect every unknown object. Three initial object samples establish a union of background categories, excluding person/phone/book; clear loose items during setup and keep the camera fixed. The server stores the reference once under an attempt lock. Question navigation, refresh and reconnection do not overwrite it. Only category names are stored, never images. Known phones/books remain prohibited even if seen during setup.

A newly recognized category absent from that reference receives the existing single warning after 3 seconds and stops for instructor review after 8 seconds if it remains detected. Existing background categories are ignored. Normal body/eye motion alone is not a category violation. Same-category additional instances, items present during setup, unknown/occluded items, and changing camera positions are limitations; this rule is not an arbitrary-object or cheating guarantee. Model failure is technical, not a misconduct event. New-object review stops retain saved answers and send the existing instructor notification. Existing attempts retain their original monitored-object scope.

Added checks cover background exemption, new-category warning/stop, immutable server reference, notification and broad-model loading. The known missed phone screenshot remains a limitation and is not claimed as fixed by this broader rule.

## Window focus and reported capture shortcuts

New monitored attempts snapshot supervision_focus_guard=true. After camera setup completes, window blur schedules a 750 ms check of document.hasFocus(); transient focus changes are canceled on focus return. A persistent loss of focus stops the client and reports window_focus_lost for the existing server lock, instructor notice and protected resume. Clicking browser controls or opening other UI can therefore pause a guarded attempt. Camera permission acquisition and preflight are not armed. Save/Next and ordinary Previous navigation retain their exemptions. Existing attempts keep their earlier policy and show a visible notice.

Observed PrintScreen keydown/keyup or Meta+Shift+S / Meta+Shift+Digit3/4/5 events report capture_shortcut and stop once, only when the browser actually delivers them to the page. This does not confirm that any screenshot was saved and does not block OS capture. OS/browser/extension screenshot tools and external cameras may produce no event at all. Server and instructor messages explicitly call this a reported shortcut, not confirmed capture or cheating. Do not promise universal screenshot detection or prevention. No eye-movement suspension or automatic failing grade is introduced.

Added tests cover persistent/transient focus changes, preflight exemption, shortcut deduplication, ordinary-key and old-policy exemptions, and server notification/stop behavior.
