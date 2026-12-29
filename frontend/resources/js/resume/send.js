/** Sends choices or lines of a resume. Whoever signed in again in another tab has a new token, and only the cookie knows it. */
export function send(to, data, more = {}) {
    const fresh = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1];
    const token = fresh ? { 'X-XSRF-TOKEN': decodeURIComponent(fresh) } : { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' };
    return fetch(to, {
        method: 'POST', credentials: 'same-origin', body: JSON.stringify(data),
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...token }, ...more,
    });
}
