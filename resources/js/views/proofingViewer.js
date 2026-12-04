import * as pdfjsLib from 'pdfjs-dist';
import pdfWorkerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

pdfjsLib.GlobalWorkerOptions.workerSrc = pdfWorkerUrl;

export async function loadPdfDocument(url) {
    const loadingTask = pdfjsLib.getDocument({
        url,
        withCredentials: true,
    });
    return loadingTask.promise;
}

export async function renderPdfPage(pdfDoc, pageNumber, canvasEl, scale = 1.35) {
    if (!pdfDoc || !canvasEl) return { width: 0, height: 0 };

    const page = await pdfDoc.getPage(pageNumber);
    const viewport = page.getViewport({ scale });
    const ctx = canvasEl.getContext('2d');

    canvasEl.width = viewport.width;
    canvasEl.height = viewport.height;

    await page.render({
        canvasContext: ctx,
        viewport,
    }).promise;

    return { width: viewport.width, height: viewport.height };
}
