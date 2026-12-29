// A phone's photo is made smaller before it's sent: the server keeps 2000 px anyway, opening the whole one takes more memory than a small
// host has, and four big ones in one go are more than many take.
export default async function smaller(file, room) {
    if (file.type === 'image/gif' || file.size < Math.min(room, 1024 * 1024)) return file;
    const bitmap = await createImageBitmap(file);
    const by = Math.min(1, 2000 / Math.max(bitmap.width, bitmap.height));
    if (by === 1 && file.size < room) { bitmap.close(); return file; } // small enough: a screenshot stays as sharp as it is
    const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(bitmap.width * by), height: Math.round(bitmap.height * by) });
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();
    const type = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/webp'; // webp keeps what's see-through; Safari makes a PNG of it
    let blob = null;
    for (const quality of [.92, .8, .6]) {
        blob = await new Promise((done) => { canvas.toBlob(done, type, quality); });
        if (!blob || blob.size < room) break;
    }
    return blob && blob.size < file.size ? new File([blob], file.name, { type: blob.type }) : file;
}
