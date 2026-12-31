import { api } from './api';

const CHUNK = 900 * 1024;

function uuid() {
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    return [...b].map((x, i) => ([4, 6, 8, 10].includes(i) ? '-' : '') + x.toString(16).padStart(2, '0')).join('');
}

async function retrying(run) {
    for (let attempt = 0; ; attempt++) {
        try {
            return await run();
        } catch (error) {
            if (!error.retry || attempt >= 4) throw error;
            await new Promise((r) => setTimeout(r, 800 * 2 ** attempt));
        }
    }
}

/** iPhones can read HEIC but the server cannot, so convert it here. */
async function readable(file) {
    if (!/hei[cf]/i.test(file.type + file.name)) return file;
    const image = new Image();
    const url = URL.createObjectURL(file);
    try {
        image.src = url;
        await image.decode();
        const scale = Math.min(1, 4032 / Math.max(image.naturalWidth, image.naturalHeight));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(image.naturalWidth * scale);
        canvas.height = Math.round(image.naturalHeight * scale);
        canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
        const jpeg = await new Promise((r) => canvas.toBlob(r, 'image/jpeg', 0.92));
        if (!jpeg) throw new Error();
        return jpeg;
    } catch {
        throw new Error('This phone cannot convert that HEIC photo. Try a JPEG.');
    } finally {
        URL.revokeObjectURL(url);
    }
}

export async function uploadFile(file, guest, maxMb, onProgress) {
    const blob = await readable(file);
    if (blob.size > maxMb * 1024 * 1024) throw new Error(`That file is over ${maxMb} MB. Try a shorter video.`);
    if (!blob.size) throw new Error('That file is empty.');

    const id = uuid();
    const chunks = Math.ceil(blob.size / CHUNK);
    let next = 0;
    let done = 0;
    const worker = async () => {
        while (next < chunks) {
            const i = next++;
            await retrying(() => api('POST', `/uploads/${id}/${i}`, blob.slice(i * CHUNK, (i + 1) * CHUNK)));
            onProgress(++done / chunks);
        }
    };
    await Promise.all([worker(), worker(), worker()]);
    return retrying(() => api('POST', `/uploads/${id}/finish`, { chunks, guest: guest || null }));
}
