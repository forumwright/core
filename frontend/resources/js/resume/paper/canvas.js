// Shows a page of a sheet on a canvas, drawn from the fonts' own outlines.
import { font } from './font.js';

const paths = new Map();
function drawing(name, glyph) {
    const key = `${name} ${glyph}`;
    let path = paths.get(key);
    if (path) return path;
    path = new Path2D();
    for (const [kind, ...n] of font(name).outline(glyph)) path[{ M: 'moveTo', L: 'lineTo', Q: 'quadraticCurveTo', Z: 'closePath' }[kind]](...n);
    paths.set(key, path);
    return path;
}

/** @param dots how many dots of the canvas a point of the paper gets */
export function paint(canvas, sheet, page, dots) {
    const scale = dots * sheet.scale;
    canvas.width = Math.round(sheet.width * scale);
    canvas.height = Math.round(sheet.height * scale);
    const c = canvas.getContext('2d');
    c.fillStyle = '#ffffff';
    c.fillRect(0, 0, canvas.width, canvas.height);
    for (const item of sheet.pages[page]) {
        c.setTransform(scale, 0, 0, scale, 0, 0);
        c.fillStyle = item.color;
        if (item.is === 'box') {
            c.beginPath();
            if (item.radius) c.roundRect(item.x, item.y, item.width, item.height, item.radius);
            else c.rect(item.x, item.y, item.width, item.height);
            c.fill();
        } else if (item.is === 'path') {
            figure(c, item);
        } else {
            words(c, item, scale);
        }
    }
}

function figure(c, item) {
    c.save();
    if (item.clip) {
        c.beginPath();
        c.rect(...item.clip);
        c.clip();
    }
    c.translate(item.x, item.y);
    c.scale(item.size, item.size);
    if (item.turn) c.rotate((item.turn * Math.PI) / 180);
    const path = new Path2D(item.d);
    if (item.fill) {
        c.fillStyle = item.fill;
        c.fill(path);
    }
    if (item.stroke) {
        c.strokeStyle = item.stroke;
        c.lineWidth = item.lineWidth;
        if (item.round) c.lineCap = c.lineJoin = 'round';
        c.stroke(path);
    }
    c.restore();
}

function words(c, item, scale) {
    let { x } = item;
    for (const run of item.runs) {
        const unit = (scale * item.size) / font(run.font).unitsPerEm;
        for (const g of run.glyphs) {
            x += g.kern * item.size;
            c.setTransform(unit, 0, 0, -unit, (x + g.shift * item.size) * scale, item.y * scale);
            c.fill(drawing(run.font, g.glyph));
            x += g.advance * item.size + item.spacing;
        }
    }
}
