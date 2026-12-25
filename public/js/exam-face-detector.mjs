import {FaceDetector, ObjectDetector, FilesetResolver} from '../vendor/mediapipe/vision_bundle.mjs';

// Only model/runtime assets are downloaded. Camera frames never leave this module.
export async function createDetector() {
    const files = await FilesetResolver.forVisionTasks(new URL('../vendor/mediapipe/wasm/', import.meta.url).href.replace(/\/$/, ''));
    const engine = await FaceDetector.createFromOptions(files, {
        baseOptions: {modelAssetPath: new URL('../models/blaze_face_short_range.tflite', import.meta.url).href, delegate: 'CPU'},
        runningMode: 'VIDEO', minDetectionConfidence: 0.6,
    });
    let lastTime = -1, objectTime = -1, objects = null;
    return {
        async enableObjects(options = {}) {
            if (objects) return;
            objects = await ObjectDetector.createFromOptions(files, {
                baseOptions: {modelAssetPath: new URL('../models/efficientdet_lite0.tflite', import.meta.url).href, delegate: 'CPU'},
                runningMode: 'VIDEO', scoreThreshold: 0.55, maxResults: options.broad ? 20 : 5,
                ...(options.broad ? {categoryDenylist: ['person']} : {categoryAllowlist: ['cell phone', 'book']}),
            });
        },
        detectObjects(video) {
            if (!objects || video.currentTime === objectTime) return null;
            objectTime = video.currentTime;
            return objects.detectForVideo(video, performance.now()).detections.flatMap(d => d.categories.filter(c => c.score >= 0.55).map(c => c.categoryName));
        },
        detect(video) {
            if (video.currentTime === lastTime) return null;
            lastTime = video.currentTime;
            return engine.detectForVideo(video, performance.now()).detections;
        },
        close() { objects?.close(); engine.close(); },
    };
}
