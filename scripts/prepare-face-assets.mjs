import {mkdir, copyFile, cp, readFile} from 'node:fs/promises';
const model = await readFile('public/models/blaze_face_short_range.tflite');
if (model.subarray(4,8).toString() !== 'TFL3') throw Error('Invalid or missing face model');
const target = 'public/vendor/mediapipe';
await mkdir(target, {recursive: true});
await copyFile('node_modules/@mediapipe/tasks-vision/vision_bundle.mjs', `${target}/vision_bundle.mjs`);
await cp('node_modules/@mediapipe/tasks-vision/wasm', `${target}/wasm`, {recursive: true});
await copyFile('node_modules/@mediapipe/tasks-vision/package.json', `${target}/package.json`);
await copyFile('node_modules/@mediapipe/tasks-vision/README.md', `${target}/README.md`);
