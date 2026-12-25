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
