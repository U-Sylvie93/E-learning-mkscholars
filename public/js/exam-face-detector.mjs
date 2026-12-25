import {FaceDetector, FilesetResolver} from '../vendor/mediapipe/vision_bundle.mjs';

// Only model/runtime assets are downloaded. Camera frames never leave this module.
export async function createDetector() {
    const files = await FilesetResolver.forVisionTasks(new URL('../vendor/mediapipe/wasm/', import.meta.url).href.replace(/\/$/, ''));
    const engine = await FaceDetector.createFromOptions(files, {
        baseOptions: {modelAssetPath: new URL('../models/blaze_face_short_range.tflite', import.meta.url).href, delegate: 'CPU'},
        runningMode: 'VIDEO', minDetectionConfidence: 0.6,
    });
    let lastTime = -1;
    return {
        detect(video) {
            if (video.currentTime === lastTime) return null;
            lastTime = video.currentTime;
            return engine.detectForVideo(video, performance.now()).detections;
        },
        close() { engine.close(); },
    };
}
