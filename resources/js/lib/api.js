const token = () => decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');

export async function api(method, url, body) {
    const raw = body instanceof Blob;
    let response;
    try {
        response = await fetch(url, {
            method,
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': token(),
                ...(body && { 'Content-Type': raw ? 'application/octet-stream' : 'application/json' }),
            },
            body: raw ? body : body && JSON.stringify(body),
        });
    } catch {
        throw Object.assign(new Error('No connection. Check your signal and try again.'), { retry: true });
    }
    if (response.status === 204) return null;
    const data = await response.json().catch(() => null);
    if (!response.ok) {
        const message = response.status === 419 ? 'This page is out of date. Please reload it.' : data?.message;
        throw Object.assign(new Error(message || 'Something went wrong. Please try again.'), { retry: response.status >= 500 });
    }
    return data;
}

/** Polls the party state, and pauses while the page is in the background. */
export function pollState(apply, every = 5000) {
    let stopped = false;
    let timer;
    const tick = async () => {
        if (!document.hidden) await api('GET', '/state').then((s) => !stopped && apply(s), () => {});
        if (!stopped) timer = setTimeout(tick, every);
    };
    timer = setTimeout(tick, every);
    return () => { stopped = true; clearTimeout(timer); };
}
