import { PIECE } from './limits.js';

// Reads a file somebody chose, away from the page: a file that was made to be slow only costs this worker its life
// (open.js ends it), and the page goes on. Nothing in here can fetch anything: the ways out are closed first.
for (const name of ['fetch', 'XMLHttpRequest', 'WebSocket', 'EventSource', 'WebTransport', 'importScripts', 'Worker', 'SharedWorker', 'BroadcastChannel', 'indexedDB', 'caches']) {
    try {
        Object.defineProperty(self, name, { value: undefined, writable: false, configurable: false });
    } catch {
        // not in this browser
    }
}

// The page brings a channel of its own: pdf.js answers whatever arrives at a worker's front door as soon as it's loaded.
const channel = new Promise((come) => addEventListener('message', ({ data }) => come(data), { once: true }));

// However a PDF packs its parts, they come out into one of these. A page is never larger than this; a trap is.
const Bytes = Uint8Array;
self.Uint8Array = class Uint8Array extends Bytes {
    constructor(what, ...rest) {
        if (what > PIECE) throw new RangeError('big');
        super(what, ...rest);
    }
};

const { read, readText } = await import('./read.js');

// The big part (about 500 KB) only comes for a PDF.
const pdfjs = async () => {
    // With the browser's own unpacking, pdf.js takes everything in before it counts. With its own, PIECE holds.
    self.DecompressionStream = undefined;
    answer.postMessage('load'); // the file's own seconds start again once it's here
    const [lib, engine] = await Promise.all([import('pdfjs-dist/legacy/build/pdf.mjs'), import('pdfjs-dist/legacy/build/pdf.worker.mjs')]);
    self.pdfjsWorker = engine; // it's in a worker already
    begin();
    return lib;
};

const { answer, bytes, text } = await channel;
// A page that's left half read goes on complaining inside pdf.js. The answer doesn't depend on it.
for (const type of ['error', 'unhandledrejection']) addEventListener(type, (e) => e.preventDefault());
const begin = () => answer.postMessage('begin');
begin();
answer.postMessage(text === undefined ? await read(new Uint8Array(bytes), pdfjs) : readText(text));

