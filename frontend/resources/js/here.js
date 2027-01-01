// A page of this community on another address: whoever is signed in there gets their own header here. Without the small cookie nobody
// is asked. The page says where: <meta name="fw-here" content="https://community.example.com/here">.
const at = document.querySelector('meta[name="fw-here"]')?.content;
const hint = /(?:^|; )fw_here=/;
const root = document.documentElement;
const domains = () => { const parts = location.hostname.split('.'); return parts.map((_, i) => parts.slice(i).join('.')).slice(0, -1); };
/** Signed out somewhere else: the cookie is old. Only this page can take it away, an answer sets none. */
const forget = () => domains().forEach((d) => { document.cookie = `fw_here=; Max-Age=0; Path=/; Domain=${d}; Secure; SameSite=Lax`; });
const same = (a) => { try { const u = new URL(a.href); return u.origin === location.origin && u.pathname === location.pathname && !u.hash; } catch { return false; } };

/** Which link is this page: only the page knows. */
function mark(header) {
    header.querySelectorAll('nav a[href], .fw-phone a[href]').forEach((a) => {
        if (!same(a)) return;
        a.setAttribute('aria-current', 'page');
        const group = a.closest('details:not(:has(> .fw-phone))');
        group?.querySelector('summary')?.classList.add('is-on');
        if (group?.closest('.fw-phone')) group.open = true;
    });
    header.querySelectorAll('input[name="back"]').forEach((i) => { i.value = location.pathname; });
}

export async function here() {
    if (!at || !hint.test(document.cookie)) return;
    root.classList.add('fw-asking'); // the visitor's buttons keep their place and wait
    const stop = new AbortController();
    const timer = setTimeout(() => stop.abort(), 4000);
    try {
        const r = await fetch(at, { credentials: 'include', signal: stop.signal });
        if (r.status === 204) forget();
        if (r.status !== 200) return;
        const header = new DOMParser().parseFromString(await r.text(), 'text/html').querySelector('.fw-header');
        const old = document.querySelector('.fw-header');
        if (!header || !old) return;
        mark(header);
        old.replaceWith(header);
        root.classList.add('fw-member'); // what speaks to newcomers steps back for whoever is one of us (pages/elsewhere)
        document.dispatchEvent(new CustomEvent('fw:header'));
    } catch {
        // away or too slow: the visitor's header is a good one
    } finally {
        clearTimeout(timer);
        root.classList.remove('fw-asking');
    }
}
here();
