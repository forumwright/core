// Mail programs show no SVG, and the server can't read one: this browser draws the community's logo as a PNG, large enough for
// sharp screens. The server makes its own picture from it (Mail\Letterhead).
async function draw(svg) {
    const root = new DOMParser().parseFromString(svg, 'image/svg+xml').documentElement;
    const box = (root.getAttribute('viewBox') || '').trim().split(/[\s,]+/).map(Number);
    const px = (name) => { const v = root.getAttribute(name) || ''; return /^[\d.]+(px)?$/.test(v) ? parseFloat(v) : 0; };
    const w = px('width') || box[2] || 300, h = px('height') || box[3] || 150, by = Math.min(880 / w, 176 / h);
    if (box.length !== 4) root.setAttribute('viewBox', `0 0 ${w} ${h}`);
    const canvas = Object.assign(document.createElement('canvas'), { width: Math.max(1, Math.round(w * by)), height: Math.max(1, Math.round(h * by)) });
    root.setAttribute('width', canvas.width);
    root.setAttribute('height', canvas.height);
    const picture = new Image();
    picture.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(new XMLSerializer().serializeToString(root));
    await picture.decode();
    canvas.getContext('2d').drawImage(picture, 0, 0, canvas.width, canvas.height);

    return canvas.toDataURL('image/png');
}

/** Once per visit: when it can't be drawn, nobody hears of it, and the next visit tries again. */
export async function send({ wire, of, svg }) {
    if (sessionStorage.getItem('fw-logo-tried') === of) return;
    sessionStorage.setItem('fw-logo-tried', of);
    const png = await draw(svg);
    if (png.startsWith('data:image/png;base64,')) await wire.keepLogo(of, png.slice(22));
}
