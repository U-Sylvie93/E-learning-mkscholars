# Final test camera monitoring

Deployment: run `php artisan migrate` and enable the Laravel scheduler (`php artisan schedule:run` every minute). Monitoring defaults off. Instructors enable it from Course > Quiz attempts. The setting applies only to new attempts. Keep HTTPS enabled.

Only incident metadata is transmitted. No microphone, snapshots, video, face embeddings or identity matching. The scheduled monitoring:prune command removes events older than 30 days and review notes 30 days after review. Review status is independent of academic results. Arrange an alternative assessment for students unable to use cameras.

Camera access is checked before starting/resuming. Existing question navigation reloads the page and reacquires the camera; monitoring is not continuous across navigation. Browser-native FaceDetector is optional and unavailable in many browsers. The student and instructor UI disclose this; unsupported devices still report camera and tab events. These observations are untrusted client reports, can be bypassed and never establish misconduct or continuous coverage. A tab interval produces an initial event and another with elapsed duration on return. Server timestamps are receipt times.

Network failures retry in memory while a page remains open; events can be lost on navigation or close. No automatic grade changes, penalties or blocked answer submission during monitoring problems. Camera failures before the attempt starts require retry or instructor-arranged accommodation. Instructors can disable monitoring for future attempts, including an alternative attempt.

Validation: node --test tests/js/final-test-monitoring.test.mjs; php artisan test --filter=GuidedQuizExamModeTest. PHP and vendor dependencies were unavailable in the implementation workspace, so backend execution and browser/device testing remain required on staging. Verify permission denial, camera unplug, offline recovery, multiple question navigation, unauthorized student/instructor access, review persistence, scheduler deletion and unchanged grading before production enablement.
