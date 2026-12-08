const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

function firstError(data) {
    if (data && data.errors) {
        const k = Object.keys(data.errors)[0];
        if (k && data.errors[k]?.length) return data.errors[k][0];
    }
    return data?.message || null;
}

async function handle(res) {
    const text = await res.text();
    let data = null;
    try {
        data = text ? JSON.parse(text) : null;
    } catch {
        data = { message: text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 300) };
    }
    if (!res.ok) {
        const err = new Error(firstError(data) || `Server error (HTTP ${res.status})`);
        err.status = res.status;
        err.data = data;
        throw err;
    }
    return data;
}

export async function getJSON(url, params = {}, { signal } = {}) {
    const u = new URL(url, window.location.origin);
    for (const [k, v] of Object.entries(params)) {
        if (v !== undefined && v !== null && v !== '') u.searchParams.set(k, v);
    }
    const res = await fetch(u, { headers: { Accept: 'application/json' }, signal });
    return handle(res);
}

export async function sendJSON(method, url, body) {
    const res = await fetch(url, {
        method,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
        body: body === undefined ? undefined : JSON.stringify(body),
    });
    return handle(res);
}

/**
 * Upload file + baca respons NDJSON secara bertahap (log proses tampil baris per baris).
 * onUploadProgress(0..1), onMessage(obj) dipanggil untuk tiap baris.
 */
export function uploadNDJSON(url, file, { onUploadProgress, onMessage } = {}) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', url);
        xhr.setRequestHeader('X-CSRF-TOKEN', csrf());
        xhr.setRequestHeader('Accept', 'application/x-ndjson, application/json');
        let seen = 0;
        let buf = '';
        const pump = () => {
            const txt = xhr.responseText || '';
            buf += txt.slice(seen);
            seen = txt.length;
            let i;
            while ((i = buf.indexOf('\n')) >= 0) {
                const line = buf.slice(0, i).trim();
                buf = buf.slice(i + 1);
                if (!line) continue;
                try {
                    onMessage?.(JSON.parse(line));
                } catch {
                    onMessage?.({ type: 'log', level: 'info', msg: line });
                }
            }
        };
        xhr.upload.onprogress = (e) => {
            if (e.lengthComputable) onUploadProgress?.(e.loaded / e.total);
        };
        xhr.upload.onload = () => onUploadProgress?.(1);
        xhr.onprogress = () => {
            if (xhr.status === 200) pump();
        };
        xhr.onload = () => {
            if (xhr.status !== 200) {
                let msg = `Upload gagal (HTTP ${xhr.status})`;
                try {
                    msg = firstError(JSON.parse(xhr.responseText)) || msg;
                } catch {
                    /* respons bukan JSON */
                }
                if (xhr.status === 413) msg = 'File terlalu besar untuk server (cek upload_max_filesize / post_max_size).';
                reject(new Error(msg));
                return;
            }
            pump();
            if (buf.trim()) {
                try {
                    onMessage?.(JSON.parse(buf.trim()));
                } catch {
                    /* abaikan sisa */
                }
            }
            resolve();
        };
        xhr.onerror = () => reject(new Error('Koneksi ke server terputus.'));
        const fd = new FormData();
        fd.append('file', file);
        xhr.send(fd);
    });
}

/** POST (atau DELETE) tanpa body file, lalu baca respons NDJSON bertahap (log/progres proses). */
export async function postNDJSON(url, onMessage, { method = 'POST' } = {}) {
    const res = await fetch(url, { method, headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/x-ndjson, application/json' } });
    if (!res.ok || !res.body) {
        let msg = `Server error (HTTP ${res.status})`;
        try {
            msg = firstError(await res.json()) || msg;
        } catch {
            /* bukan JSON */
        }
        throw new Error(msg);
    }
    const reader = res.body.getReader();
    const dec = new TextDecoder();
    let buf = '';
    for (;;) {
        const { value, done } = await reader.read();
        if (value) buf += dec.decode(value, { stream: true });
        let i;
        while ((i = buf.indexOf('\n')) >= 0) {
            const line = buf.slice(0, i).trim();
            buf = buf.slice(i + 1);
            if (!line) continue;
            try {
                onMessage(JSON.parse(line));
            } catch {
                onMessage({ type: 'log', level: 'info', msg: line });
            }
        }
        if (done) break;
    }
    if (buf.trim()) {
        try {
            onMessage(JSON.parse(buf.trim()));
        } catch {
            /* sisa tidak lengkap */
        }
    }
}

/** Kirim FormData dengan progress upload (XHR) dan balikan JSON. */
export function postForm(url, formData, onProgress) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', url);
        xhr.setRequestHeader('X-CSRF-TOKEN', csrf());
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.upload.onprogress = (e) => e.lengthComputable && onProgress?.(e.loaded, e.total);
        xhr.onload = () => {
            let data = null;
            try {
                data = JSON.parse(xhr.responseText);
            } catch {
                /* bukan JSON */
            }
            if (xhr.status >= 200 && xhr.status < 300) resolve(data);
            else reject(new Error(firstError(data) || (xhr.status === 413 ? 'File terlalu besar untuk server (post_max_size).' : `Upload gagal (HTTP ${xhr.status})`)));
        };
        xhr.onerror = () => reject(Object.assign(new Error('Koneksi ke server terputus.'), { retryable: true }));
        xhr.send(formData);
    });
}
