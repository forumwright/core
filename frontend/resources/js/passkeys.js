// <fw-passkey>: a button that asks the browser for a passkey, or for a new one. It stays hidden where that can't work, so a
// page without this script, or in a browser without passkeys, shows its other ways in and nothing dead.
//
//   data-ask     where the question comes from (POST), or data-options has it already
//   data-send    where the answer goes (POST); the page then moves on. Without it, the answer goes into data-into
//   data-into    a hidden input: filled, and "passkey-ready" is fired
//   data-suggest a field in which the browser may offer passkeys by itself while someone types
//   data-with    more to send along, as JSON; data-remember is the "keep me signed in" box
const bytes = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
const text = (b) => btoa(String.fromCharCode(...new Uint8Array(b))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
export const works = () => window.isSecureContext && typeof window.PublicKeyCredential === 'function';
const ids = (list) => (list ?? []).map((c) => ({ ...c, id: bytes(c.id) }));

// One question at a time: a browser refuses the second one while the first is open.
let open = null;

const answer = async (options, extra = {}) => {
    open?.abort('another one');
    const mine = open = new AbortController();
    const make = 'user' in options;
    const publicKey = { ...options, challenge: bytes(options.challenge) };
    if (make) {
        publicKey.user = { ...options.user, id: bytes(options.user.id) };
        publicKey.excludeCredentials = ids(options.excludeCredentials);
    } else {
        publicKey.allowCredentials = ids(options.allowCredentials);
    }
    try {
        const c = await navigator.credentials[make ? 'create' : 'get']({ publicKey, signal: mine.signal, ...extra });
        const r = c.response;
        const response = { clientDataJSON: text(r.clientDataJSON) };
        if (make) {
            response.attestationObject = text(r.attestationObject);
            response.transports = r.getTransports?.() ?? [];
        } else {
            response.authenticatorData = text(r.authenticatorData);
            response.signature = text(r.signature);
            response.userHandle = r.userHandle ? text(r.userHandle) : null;
        }

        return JSON.stringify({ id: c.id, rawId: text(c.rawId), type: c.type, response, authenticatorAttachment: c.authenticatorAttachment ?? null, clientExtensionResults: {} });
    } finally {
        if (open === mine) open = null;
    }
};

class Passkey extends HTMLElement {
    connectedCallback() {
        if (this.button || ! works()) return;
        this.button = this.querySelector('button');
        this.says = this.querySelector('[role=alert]');
        this.words = JSON.parse(this.dataset.words);
        this.hidden = false;
        this.button.addEventListener('click', () => this.press());
        this.back = (e) => { if (e.persisted) this.busy(false); };
        addEventListener('pageshow', this.back);
        if (this.dataset.suggest) this.suggest();
    }

    disconnectedCallback() {
        this.gone = true;
        clearTimeout(this.later);
        removeEventListener('pageshow', this.back);
    }

    busy(on) { this.button.disabled = on; }

    // calm: nothing went wrong, so it doesn't look or sound like that.
    say(message, calm = false) {
        this.says.className = calm ? 'fw-pk-there' : 'fw-error';
        this.says.role = calm ? 'status' : 'alert';
        this.says.textContent = message ?? '';
        this.says.hidden = ! message;
    }

    async post(url, data) {
        let r;
        try {
            r = await fetch(url, { method: 'POST', credentials: 'same-origin', body: JSON.stringify({ ...JSON.parse(this.dataset.with ?? '{}'), ...data }),
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? this.dataset.token ?? '' } });
        } catch {
            throw new Error(this.words.no_answer);
        }
        if (r.ok) return r.json();
        throw new Error({ 419: this.words.reload, 429: this.words.many }[r.status] ?? (await r.json().catch(() => ({}))).message ?? this.words.wrong);
    }

    // The admin's page asks through Livewire instead: it answers this event.
    async question() {
        if (this.dataset.options) return JSON.parse(this.dataset.options);
        if (this.dataset.ask) return this.post(this.dataset.ask, {});

        return new Promise((done, no) => this.dispatchEvent(new CustomEvent('passkey-ask', { bubbles: true, detail: { done: (o) => (o ? done(o) : no(new Error(this.words.late))) } })));
    }

    async send(value) {
        if (this.dataset.send) {
            const { url } = await this.post(this.dataset.send, { answer: value, remember: document.querySelector(this.dataset.remember || null)?.checked ?? false });
            location.assign(url);

            return;
        }
        const into = document.querySelector(this.dataset.into || null);
        if (into) into.value = value;
        this.dispatchEvent(new CustomEvent('passkey-ready', { bubbles: true, detail: value }));
        this.busy(false);
    }

    async press() {
        this.busy(true);
        this.say('');
        try {
            await this.send(await answer(await this.question()));
        } catch (e) {
            this.busy(false);
            // This device has one already, often another device's that its Apple or Google account brought along.
            const there = e instanceof DOMException && e.name === 'InvalidStateError';
            this.say(there ? this.words.exists : (e instanceof DOMException ? this.words.stopped : e.message), there);
            if (there) {
                this.button.classList.replace('fw-btn-primary', 'fw-btn-ghost');
                this.dispatchEvent(new CustomEvent('passkey-there', { bubbles: true }));
            }
            if (this.dataset.suggest) this.suggest();
        }
    }

    // The browser offers passkeys in the field itself, as it does passwords. Asked anew before our question runs out.
    async suggest() {
        clearTimeout(this.later);
        if (this.gone || ! await PublicKeyCredential.isConditionalMediationAvailable?.()) return;
        this.later = setTimeout(() => this.suggest(), 240000);
        try {
            const options = await this.question();
            if (this.button.disabled) return;
            const value = await answer(options, { mediation: 'conditional' });
            this.busy(true);
            await this.send(value);
        } catch (e) {
            // Stopped by the button or by the next round: nothing to say. A passkey we refused is.
            if (e instanceof Error && ! (e instanceof DOMException) && this.button.disabled) {
                this.busy(false);
                this.say(e.message);
                this.suggest();
            }
        }
    }
}

if (! customElements.get('fw-passkey')) customElements.define('fw-passkey', Passkey);
