/**
 * Product photo tool: removes the background of a photo in the admin's own
 * browser (nothing is uploaded anywhere). Runs in a worker so the page stays
 * responsive while the model works.
 *
 * Models (both free for commercial use):
 * - BiRefNet lite (MIT): best edges on real-world photos, but only runs on the
 *   graphics card (WebGPU); on the CPU path it runs out of memory.
 * - ormbg (Apache-2.0): small (44 MB) and runs on any device's CPU.
 *
 * A failed model can leave the runtime unusable, so the page starts a fresh
 * worker for each next option ("attempt"). Downloads are cached by the browser,
 * so only the first use waits for them.
 *
 * In:  { id, attempt, width, height, pixels: ArrayBuffer (RGBA) }
 * Out: { id, type: 'progress', stage, percent? } | { id, type: 'done', pixels, width, height }
 *    | { id, type: 'failed' } (try the next attempt in a new worker) | { id, type: 'error', message } (nothing left to try)
 */
import { env, pipeline, RawImage } from '@huggingface/transformers';
// The runtime that exact build was made for, served from our own build folder
// rather than transformers.js' default of downloading it from a CDN.
import ortMjs from '../../../node_modules/@huggingface/transformers/dist/ort-wasm-simd-threaded.jsep.mjs?url';
import ortWasm from '../../../node_modules/@huggingface/transformers/dist/ort-wasm-simd-threaded.jsep.wasm?url';

env.allowLocalModels = false;
env.backends.onnx.wasm.wasmPaths = { mjs: ortMjs, wasm: ortWasm };

let segmenter = null;

async function plan() {
    let webgpu = false;
    try {
        webgpu = !!(navigator.gpu && (await navigator.gpu.requestAdapter()));
    } catch {
        webgpu = false;
    }
    return [
        webgpu && { model: 'onnx-community/BiRefNet_lite-ONNX', device: 'webgpu', dtype: 'fp16' },
        { model: 'onnx-community/ormbg-ONNX', device: 'wasm', dtype: 'q8' },
    ].filter(Boolean);
}

function load(id, option) {
    const files = {};
    const progress_callback = (p) => {
        if (p.status !== 'progress' || !p.total) return;
        files[p.file] = [p.loaded, p.total];
        const [loaded, total] = Object.values(files).reduce(([a, b], [l, t]) => [a + l, b + t], [0, 0]);
        self.postMessage({ id, type: 'progress', stage: 'download', percent: Math.round((loaded / total) * 100) });
    };
    return pipeline('background-removal', option.model, { device: option.device, dtype: option.dtype, progress_callback });
}

self.onmessage = async ({ data }) => {
    const { id, attempt, width, height, pixels } = data;
    const option = (await plan())[attempt];
    if (!option) {
        self.postMessage({ id, type: 'error', message: 'The background couldn’t be removed on this device. Check your internet connection, or try on a computer.' });
        return;
    }
    try {
        self.postMessage({ id, type: 'progress', stage: 'prepare' });
        segmenter ??= await load(id, option);
        self.postMessage({ id, type: 'progress', stage: 'remove' });
        const [out] = await segmenter(new RawImage(new Uint8ClampedArray(pixels), width, height, 4).rgb());
        const rgba = out.channels === 4 ? out : out.rgba();
        const buffer = rgba.data.buffer.slice(0);
        self.postMessage({ id, type: 'done', pixels: buffer, width: rgba.width, height: rgba.height }, [buffer]);
    } catch (e) {
        // Out of memory, a failed download, no fp16 support on this GPU…
        console.warn('Background removal failed with', JSON.stringify(option), String(e?.message || e));
        self.postMessage({ id, type: 'failed' });
    }
};
