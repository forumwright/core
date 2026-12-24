// Live pushes over a WebSocket (Laravel Reverb), loaded only where the host runs one. A push says "ask now" and
// nothing more; the page then asks the live endpoint as usual. While connected, the page asks rarely; if the
// connection drops, it goes back to asking every so often until it's back.
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

export function connect({ key, host, port, tls, user, channels, onNudge, onUp, onDown }) {
    window.Pusher = Pusher;
    const echo = new Echo({
        broadcaster: 'reverb',
        key,
        wsHost: host,
        wsPort: port,
        wssPort: port,
        forceTLS: tls,
        enabledTransports: ['ws', 'wss'],
        authEndpoint: '/broadcasting/auth',
        auth: { headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' } },
    });
    // Spread a crowd's requests over a second and a half, so one post doesn't make every reader ask at once.
    const nudge = () => setTimeout(onNudge, Math.random() * 1500);
    if (user) echo.private(`fw.user.${user}`).listen('.nudge', nudge);
    for (const { name, private: isPrivate } of channels) {
        (isPrivate ? echo.private(name) : echo.channel(name)).listen('.nudge', nudge);
    }
    echo.connector.pusher.connection.bind('state_change', ({ current }) => (current === 'connected' ? onUp() : onDown()));
    return echo;
}
