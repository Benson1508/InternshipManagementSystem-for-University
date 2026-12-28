document.addEventListener('DOMContentLoaded', async function () {
    const source = document.getElementById('document-preview-source');
    const frame = document.getElementById('document-preview-frame');
    const status = document.getElementById('document-preview-status');

    if (!source || !frame || !status) {
        return;
    }

    try {
        if (!window.mammoth) {
            throw new Error('The local document preview library did not load.');
        }

        const response = await fetch(source.dataset.fileUrl, {
            credentials: 'same-origin'
        });
        if (!response.ok) {
            throw new Error('The document could not be loaded.');
        }

        const result = await window.mammoth.convertToHtml({
            arrayBuffer: await response.arrayBuffer()
        });
        const body = result.value || '<p>No previewable text was found in this document.</p>';
        frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8">'
            + '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src data: blob:; style-src \'unsafe-inline\'; font-src data:">'
            + '<style>body{font:16px/1.6 Arial,sans-serif;color:#222;max-width:900px;margin:32px auto;padding:0 24px}'
            + 'table{border-collapse:collapse;max-width:100%}td,th{border:1px solid #999;padding:6px;vertical-align:top}'
            + 'img{max-width:100%;height:auto}pre{white-space:pre-wrap}</style></head><body>'
            + body + '</body></html>';
        frame.hidden = false;
        status.textContent = result.messages.length
            ? 'Preview ready. Some advanced Word formatting may not be shown.'
            : 'Preview ready.';
    } catch (error) {
        status.textContent = 'This document could not be previewed. Use Download original to open it in a word processor.';
        console.error('Application document preview failed:', error);
    }
});
