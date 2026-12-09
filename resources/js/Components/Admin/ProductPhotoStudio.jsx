import { AlertCircle, Check, Loader2, Wand2, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import workerUrl from '@/lib/backgroundRemoval.worker.js?worker&url';

/**
 * "Product photo" tool: removes a photo's background in the browser and puts the
 * product, centred, on a clean colour, ready for the shop. Free: nothing is sent
 * to any service (the remover model downloads once and the browser keeps it).
 */

const BACKGROUNDS = [
    { key: 'white', label: 'White', color: '#FFFFFF' },
    { key: 'cream', label: 'Cream', color: '#F5F1EA' },
    { key: 'grey', label: 'Light grey', color: '#F1F2F4' },
];
const PADDING = [
    { key: 'snug', label: 'Snug', value: 0.06 },
    { key: 'normal', label: 'Normal', value: 0.12 },
    { key: 'roomy', label: 'Roomy', value: 0.2 },
];
const MAX_INPUT = 1600;
const PREFS = 'product-photo-studio';

// One worker for the whole session, so the model stays loaded between photos.
// When a model fails on this device, the worker is replaced (a failure can leave
// it unusable) and the next, lighter option is used from then on.
let worker = null;
let attempt = 0;

// Browsers only start workers from the page's own site. In development the
// script comes from the Vite server (another port), so a same-site stub imports it.
function spawnWorker() {
    const url = new URL(workerUrl, location.href);
    if (url.origin === location.origin) return new Worker(url, { type: 'module' });
    const stub = URL.createObjectURL(new Blob([`import ${JSON.stringify(url.href)};`], { type: 'text/javascript' }));
    return new Worker(stub, { type: 'module' });
}
let nextId = 1;
const listeners = new Map();
function removeBackground(imageData, onProgress) {
    const id = nextId++;
    return new Promise((resolve, reject) => {
        const send = () => {
            if (!worker) {
                worker = spawnWorker();
                worker.onmessage = ({ data }) => listeners.get(data.id)?.(data);
                // The script itself couldn't load (offline, blocked…): don't leave anyone waiting.
                worker.onerror = (e) => {
                    console.error('Photo tool worker failed to start', e.message || e);
                    worker?.terminate();
                    worker = null;
                    for (const listener of [...listeners.values()]) listener({ type: 'error', message: 'The photo tool couldn’t start. Check your internet connection, then reload the page and try again.' });
                };
            }
            const pixels = imageData.data.buffer.slice(0);
            worker.postMessage({ id, attempt, width: imageData.width, height: imageData.height, pixels }, [pixels]);
        };
        listeners.set(id, (msg) => {
            if (msg.type === 'progress') return onProgress(msg);
            if (msg.type === 'failed') {
                worker.terminate();
                worker = null;
                attempt++;
                return send();
            }
            listeners.delete(id);
            if (msg.type === 'done') return resolve(new ImageData(new Uint8ClampedArray(msg.pixels), msg.width, msg.height));
            attempt = 0; // "Try again" later (e.g. back online) starts from the best option
            reject(new Error(msg.message));
        });
        send();
    });
}

async function readPixels(source) {
    const blob = source instanceof Blob ? source : await fetch(source).then((r) => (r.ok ? r.blob() : Promise.reject(new Error('fetch'))));
    const bitmap = await createImageBitmap(blob, { imageOrientation: 'from-image' });
    const scale = Math.min(1, MAX_INPUT / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close?.();
    return canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height);
}

/** The cut-out as a canvas cropped to the product, or null when nothing was found. */
function cropToProduct(cutout) {
    const { width, height, data } = cutout;
    let [minX, minY, maxX, maxY] = [width, height, -1, -1];
    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            if (data[(y * width + x) * 4 + 3] > 24) {
                if (x < minX) minX = x;
                if (x > maxX) maxX = x;
                if (y < minY) minY = y;
                if (y > maxY) maxY = y;
            }
        }
    }
    const w = maxX - minX + 1;
    const h = maxY - minY + 1;
    // Nothing, or a speck: the model didn't see a product.
    if (maxX < 0 || w * h < width * height * 0.01) return null;
    const full = document.createElement('canvas');
    full.width = width;
    full.height = height;
    full.getContext('2d').putImageData(cutout, 0, 0);
    const crop = document.createElement('canvas');
    crop.width = w;
    crop.height = h;
    crop.getContext('2d').drawImage(full, minX, minY, w, h, 0, 0, w, h);
    return crop;
}

function compose(canvas, product, { color, padding, shadow }) {
    const longest = Math.max(product.width, product.height);
    const size = Math.max(800, Math.min(MAX_INPUT, Math.round(longest / (1 - padding * 2))));
    const scale = (size * (1 - padding * 2)) / longest;
    const w = product.width * scale;
    const h = product.height * scale;
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = color;
    ctx.fillRect(0, 0, size, size);
    ctx.save();
    if (shadow) {
        ctx.shadowColor = 'rgba(0,0,0,0.16)';
        ctx.shadowBlur = size * 0.035;
        ctx.shadowOffsetY = size * 0.018;
    }
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(product, (size - w) / 2, (size - h) / 2, w, h);
    ctx.restore();
}

function loadPrefs() {
    try {
        return { bg: 'white', custom: '#E8EEF4', padding: 'normal', shadow: true, ...JSON.parse(localStorage.getItem(PREFS) || '{}') };
    } catch {
        return { bg: 'white', custom: '#E8EEF4', padding: 'normal', shadow: true };
    }
}

export default function ProductPhotoStudio({ source, name = 'product', onClose, onUse }) {
    const [prefs, setPrefs] = useState(loadPrefs);
    const [state, setState] = useState({ stage: 'read' });
    const [view, setView] = useState('result');
    const [originalUrl, setOriginalUrl] = useState(null);
    const [product, setProduct] = useState(null);
    const [elapsed, setElapsed] = useState(0);
    const [saving, setSaving] = useState(false);
    const [attempt, setAttempt] = useState(0);
    const canvas = useRef(null);

    const color = prefs.bg === 'custom' ? prefs.custom : BACKGROUNDS.find((b) => b.key === prefs.bg)?.color || '#FFFFFF';
    const padding = PADDING.find((p) => p.key === prefs.padding)?.value ?? 0.12;
    const update = (patch) =>
        setPrefs((p) => {
            const next = { ...p, ...patch };
            localStorage.setItem(PREFS, JSON.stringify(next));
            return next;
        });

    useEffect(() => {
        const url = source instanceof Blob ? URL.createObjectURL(source) : source;
        setOriginalUrl(url);
        return () => source instanceof Blob && URL.revokeObjectURL(url);
    }, [source]);

    useEffect(() => {
        let live = true;
        setState({ stage: 'read' });
        setProduct(null);
        (async () => {
            let pixels;
            try {
                pixels = await readPixels(source);
            } catch {
                return live && setState({ stage: 'error', message: 'This photo couldn’t be opened. Try saving the product first, or upload the photo again.' });
            }
            try {
                const cutout = await removeBackground(pixels, (p) => live && setState({ stage: p.stage, percent: p.percent }));
                if (!live) return;
                const crop = cropToProduct(cutout);
                crop ? (setProduct(crop), setState({ stage: 'ready' })) : setState({ stage: 'error', message: 'No product was found in this photo. It works best when the product stands out clearly from the background.' });
            } catch (e) {
                live && setState({ stage: 'error', message: e.message });
            }
        })();
        return () => {
            live = false;
        };
    }, [source, attempt]);

    useEffect(() => {
        if (state.stage === 'ready' || state.stage === 'error') return;
        const start = Date.now();
        const t = setInterval(() => setElapsed(Math.round((Date.now() - start) / 1000)), 1000);
        return () => {
            clearInterval(t);
            setElapsed(0);
        };
    }, [state.stage === 'ready' || state.stage === 'error']); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        if (product && canvas.current) compose(canvas.current, product, { color, padding, shadow: prefs.shadow });
    }, [product, color, padding, prefs.shadow, view]);

    useEffect(() => {
        const esc = (e) => e.key === 'Escape' && onClose();
        window.addEventListener('keydown', esc);
        const overflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            window.removeEventListener('keydown', esc);
            document.body.style.overflow = overflow;
        };
    }, [onClose]);

    const use = () => {
        setSaving(true);
        const out = document.createElement('canvas');
        compose(out, product, { color, padding, shadow: prefs.shadow });
        out.toBlob(
            (blob) => {
                const base = String(name).replace(/\.[a-z0-9]+$/i, '').replace(/[^a-z0-9-_]+/gi, '-').slice(0, 60) || 'product';
                onUse(new File([blob], `${base}-photo.jpg`, { type: 'image/jpeg' }));
            },
            'image/jpeg',
            0.92,
        );
    };

    const ready = state.stage === 'ready';

    return createPortal(
        <div className="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-label="Make product photo">
            <div className="absolute inset-0 bg-zinc-950/50 backdrop-blur-[2px] transition-opacity duration-300 starting:opacity-0" onClick={onClose} />
            <div className="relative flex max-h-[100dvh] w-full max-w-3xl flex-col overflow-hidden rounded-t-[1.75rem] bg-white shadow-2xl transition duration-300 starting:translate-y-full sm:max-h-[92vh] sm:rounded-2xl sm:starting:translate-y-4 sm:starting:opacity-0">
                <div className="flex items-center justify-between border-b border-zinc-100 px-5 py-3.5">
                    <div className="flex items-center gap-2">
                        <span className="flex size-8 items-center justify-center rounded-lg bg-violet-50 text-violet-600">
                            <Wand2 size={16} />
                        </span>
                        <div>
                            <h2 className="text-base leading-tight font-semibold text-zinc-900">Make product photo</h2>
                            <p className="text-xs text-zinc-500">Removes the background and puts your product on a clean colour</p>
                        </div>
                    </div>
                    <button type="button" onClick={onClose} className="-mr-1.5 rounded-full p-2 text-zinc-500 transition hover:bg-zinc-100 active:scale-90 sm:rounded-lg" aria-label="Close">
                        <X size={18} />
                    </button>
                </div>

                <div className="grid min-h-0 flex-1 overflow-y-auto sm:grid-cols-[minmax(0,1fr)_240px]">
                    <div className="flex flex-col gap-3 bg-zinc-50 p-4 sm:p-5">
                        {ready && (
                            <div className="mx-auto inline-flex rounded-lg bg-zinc-200/70 p-0.5 text-xs font-semibold" role="tablist" aria-label="Compare">
                                {[
                                    ['original', 'Before'],
                                    ['result', 'After'],
                                ].map(([key, label]) => (
                                    <button
                                        key={key}
                                        type="button"
                                        role="tab"
                                        aria-selected={view === key}
                                        onClick={() => setView(key)}
                                        className={`rounded-md px-4 py-1.5 transition ${view === key ? 'bg-white text-zinc-900 shadow-sm' : 'text-zinc-600 hover:text-zinc-900'}`}
                                    >
                                        {label}
                                    </button>
                                ))}
                            </div>
                        )}
                        <div className="relative mx-auto aspect-square w-full max-w-[460px] overflow-hidden rounded-xl border border-zinc-200 bg-white">
                            {ready && view === 'result' ? (
                                <canvas ref={canvas} className="h-full w-full" aria-label="Your new product photo" />
                            ) : (
                                originalUrl && <img src={originalUrl} alt="Original photo" className={`h-full w-full object-contain ${ready ? '' : 'opacity-40 blur-[1px]'}`} />
                            )}
                            {!ready && state.stage !== 'error' && <Working state={state} elapsed={elapsed} />}
                            {state.stage === 'error' && (
                                <div className="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-white/85 p-6 text-center">
                                    <AlertCircle className="text-amber-500" size={28} />
                                    <p className="max-w-xs text-sm text-zinc-700">{state.message}</p>
                                    <button type="button" onClick={() => setAttempt((a) => a + 1)} className="rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm font-semibold text-zinc-800 hover:bg-zinc-50">
                                        Try again
                                    </button>
                                </div>
                            )}
                        </div>
                    </div>

                    <div className={`flex flex-col gap-5 border-t border-zinc-100 p-4 sm:border-t-0 sm:border-l sm:p-5 ${ready ? '' : 'pointer-events-none opacity-50'}`} aria-disabled={!ready}>
                        <fieldset>
                            <legend className="mb-2 text-xs font-semibold tracking-wide text-zinc-500 uppercase">Background</legend>
                            <div className="grid grid-cols-4 gap-2">
                                {BACKGROUNDS.map((b) => (
                                    <Swatch key={b.key} label={b.label} color={b.color} active={prefs.bg === b.key} onClick={() => update({ bg: b.key })} />
                                ))}
                                <label className="flex flex-col items-center gap-1 text-[11px] text-zinc-600" title="Pick your own colour">
                                    <span
                                        className={`relative flex size-10 items-center justify-center overflow-hidden rounded-full border-2 ${prefs.bg === 'custom' ? 'border-zinc-900' : 'border-zinc-200'}`}
                                        style={{ background: prefs.bg === 'custom' ? prefs.custom : 'conic-gradient(#f87171,#facc15,#4ade80,#60a5fa,#c084fc,#f87171)' }}
                                    >
                                        {prefs.bg === 'custom' && <Check size={16} className="text-zinc-900 mix-blend-difference invert" />}
                                        <input type="color" value={prefs.custom} onChange={(e) => update({ bg: 'custom', custom: e.target.value })} onClick={() => update({ bg: 'custom' })} className="absolute inset-0 cursor-pointer opacity-0" aria-label="Custom background colour" />
                                    </span>
                                    Custom
                                </label>
                            </div>
                        </fieldset>

                        <fieldset>
                            <legend className="mb-2 text-xs font-semibold tracking-wide text-zinc-500 uppercase">Space around product</legend>
                            <div className="grid grid-cols-3 rounded-lg bg-zinc-100 p-0.5 text-xs font-semibold">
                                {PADDING.map((p) => (
                                    <button
                                        key={p.key}
                                        type="button"
                                        aria-pressed={prefs.padding === p.key}
                                        onClick={() => update({ padding: p.key })}
                                        className={`rounded-md py-1.5 transition ${prefs.padding === p.key ? 'bg-white text-zinc-900 shadow-sm' : 'text-zinc-600 hover:text-zinc-900'}`}
                                    >
                                        {p.label}
                                    </button>
                                ))}
                            </div>
                        </fieldset>

                        <label className="flex cursor-pointer items-center justify-between gap-3 text-sm text-zinc-800">
                            <span>
                                Soft shadow
                                <span className="block text-xs text-zinc-500">Makes it look like it’s sitting on a surface</span>
                            </span>
                            <input type="checkbox" checked={prefs.shadow} onChange={(e) => update({ shadow: e.target.checked })} className="size-4 accent-zinc-900" />
                        </label>

                        <p className="mt-auto text-xs leading-relaxed text-zinc-500">Your original photo is kept until you save the product, so you can undo this.</p>
                    </div>
                </div>

                <div className="flex flex-col-reverse gap-2 border-t border-zinc-100 px-4 pt-3 pb-[calc(env(safe-area-inset-bottom)+1rem)] sm:flex-row sm:justify-end sm:px-5 sm:py-3">
                    <button type="button" onClick={onClose} className="h-11 rounded-xl border border-zinc-300 px-4 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 sm:h-10 sm:rounded-lg">
                        Cancel
                    </button>
                    <button
                        type="button"
                        disabled={!ready || saving}
                        onClick={use}
                        className="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-zinc-900 px-4 text-sm font-semibold text-white hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50 sm:h-10 sm:rounded-lg"
                    >
                        {saving ? <Loader2 size={16} className="animate-spin" /> : <Check size={16} />}
                        Use this photo
                    </button>
                </div>
            </div>
        </div>,
        document.body,
    );
}

function Swatch({ label, color, active, onClick }) {
    return (
        <button type="button" onClick={onClick} aria-pressed={active} className="flex flex-col items-center gap-1 text-[11px] text-zinc-600">
            <span className={`flex size-10 items-center justify-center rounded-full border-2 shadow-inner ${active ? 'border-zinc-900' : 'border-zinc-200'}`} style={{ background: color }}>
                {active && <Check size={16} className="text-zinc-900" />}
            </span>
            {label}
        </button>
    );
}

function Working({ state, elapsed }) {
    const download = state.stage === 'download';
    const title = { read: 'Opening photo…', prepare: 'Getting the tool ready…', download: 'Downloading the background remover…', remove: 'Removing the background…' }[state.stage] || 'Working…';
    const note = download
        ? 'First time only — your browser keeps it for next time.'
        : state.stage === 'remove' && elapsed > 6
          ? 'This can take up to a minute on slower computers or phones.'
          : 'Everything happens on this device. Nothing is uploaded.';
    return (
        <div className="absolute inset-0 flex flex-col items-center justify-center gap-3 p-6 text-center" aria-live="polite">
            <Loader2 className="animate-spin text-zinc-700" size={28} />
            <p className="text-sm font-semibold text-zinc-900">{title}</p>
            {download && (
                <div className="h-1.5 w-48 overflow-hidden rounded-full bg-zinc-200" role="progressbar" aria-valuenow={state.percent || 0} aria-valuemin={0} aria-valuemax={100}>
                    <div className="h-full rounded-full bg-zinc-900 transition-[width]" style={{ width: `${state.percent || 0}%` }} />
                </div>
            )}
            <p className="max-w-xs text-xs text-zinc-600">{note}</p>
        </div>
    );
}
