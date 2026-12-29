// The page's side of the reader: one worker per file, and an end to it.
import { LARGEST, LOADING, SECONDS } from './limits.js';

/** @returns {{found: Promise<object>, stop: () => void}} what was found, or {why}. It never throws, and it's never later than that. */
export function open(what) {
    let stop;
    const found = new Promise((tell) => {
        let worker;
        let clock;
        const end = (found) => {
            clearTimeout(clock);
            worker?.terminate();
            tell(found);
        };
        stop = () => end({ why: 'stopped' });
        if (what instanceof File && what.size > LARGEST) return void end({ why: 'big' });
        try {
            worker = new Worker(new URL('./worker.js', import.meta.url), { type: 'module' });
        } catch {
            return void end({ why: 'browser' });
        }
        const wait = (seconds) => {
            clearTimeout(clock);
            clock = setTimeout(() => end({ why: 'slow' }), seconds * 1000);
        };
        wait(LOADING); // on a slow connection that's not the file's fault
        worker.onerror = (e) => {
            e.preventDefault();
            end({ why: 'browser' });
        };
        const { port1, port2 } = new MessageChannel();
        port1.onmessage = ({ data }) => (data === 'load' ? wait(LOADING) : data === 'begin' ? wait(SECONDS) : end(data));
        if (typeof what === 'string') return void worker.postMessage({ answer: port2, text: what }, [port2]);
        what.arrayBuffer().then((bytes) => worker.postMessage({ answer: port2, bytes }, [port2, bytes])).catch(() => end({ why: 'broken' }));
    });
    return { found, stop };
}
