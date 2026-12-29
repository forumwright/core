// A zip (Word files, LinkedIn's archive), opened with what the browser has. What it says about its sizes isn't believed:
// what comes out is counted, and reading stops at the limit.
import { UNPACKED } from './limits.js';

const MOST_FILES = 3000;

/** @returns {Promise<Record<string, string>>} the files asked for, as text */
export async function unzip(bytes, wanted) {
    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    let end = bytes.length - 22;
    const farthest = Math.max(0, end - 65535);
    while (end >= farthest && view.getUint32(end, true) !== 0x06054b50) end--;
    if (end < farthest) throw new Error('broken');
    const out = {};
    const left = { bytes: UNPACKED };
    let at = view.getUint32(end + 16, true);
    const files = Math.min(view.getUint16(end + 10, true), MOST_FILES);
    for (let i = 0; i < files; i++) {
        if (view.getUint32(at, true) !== 0x02014b50) throw new Error('broken');
        const how = view.getUint16(at + 10, true);
        const size = view.getUint32(at + 20, true);
        const [nameLength, extraLength, noteLength] = [28, 30, 32].map((o) => view.getUint16(at + o, true));
        const local = view.getUint32(at + 42, true);
        const name = new TextDecoder().decode(bytes.subarray(at + 46, at + 46 + nameLength));
        at += 46 + nameLength + extraLength + noteLength;
        if (!wanted(name) || Object.hasOwn(out, name)) continue;
        const start = local + 30 + view.getUint16(local + 26, true) + view.getUint16(local + 28, true);
        out[name] = await unpack(bytes.subarray(start, start + size), how, left);
    }
    return out;
}

async function unpack(data, how, left) {
    if (how !== 0 && how !== 8) throw new Error('broken');
    if (how === 0) {
        if ((left.bytes -= data.length) < 0) throw new Error('big');
        return new TextDecoder().decode(data);
    }
    const reader = new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate-raw')).getReader();
    const text = new TextDecoder();
    let out = '';
    for (;;) {
        const { done, value } = await reader.read();
        if (done) return out + text.decode();
        if ((left.bytes -= value.length) < 0) {
            await reader.cancel();
            throw new Error('big');
        }
        out += text.decode(value, { stream: true });
    }
}
