import * as pdfjs from 'pdfjs-dist';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;

export const openPdf = (url) => pdfjs.getDocument({ url });

// iOS refuses canvases above ~16.7 million pixels, and big ones exhaust phone memory.
const MAX_PIXELS = matchMedia('(pointer: coarse)').matches ? 7e6 : 16e6;

/**
 * Draw a page at the given CSS width. Renders off-screen and swaps in one step, so the
 * previous page stays visible instead of flashing white. Returns { done, cancel }.
 */
export function drawPage(doc, number, canvas, cssWidth) {
    let task = null;
    let cancelled = false;

    const done = (async () => {
        const page = await doc.getPage(number);
        if (cancelled) return;
        const base = page.getViewport({ scale: 1 });
        let scale = (cssWidth * Math.min(window.devicePixelRatio || 1, 3)) / base.width;
        scale = Math.min(scale, Math.sqrt(MAX_PIXELS / (base.width * base.height)));
        const viewport = page.getViewport({ scale });

        const buffer = document.createElement('canvas');
        buffer.width = Math.floor(viewport.width);
        buffer.height = Math.floor(viewport.height);
        task = page.render({ canvasContext: buffer.getContext('2d'), viewport });
        try {
            await task.promise;
            if (cancelled) return;
            canvas.width = buffer.width;
            canvas.height = buffer.height;
            canvas.getContext('2d').drawImage(buffer, 0, 0);
        } finally {
            buffer.width = buffer.height = 0; // Safari frees canvas memory late otherwise
        }
    })().catch((e) => {
        if (e?.name !== 'RenderingCancelledException') throw e;
    });

    return { done, cancel: () => { cancelled = true; task?.cancel(); } };
}
