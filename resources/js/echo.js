// Realtime messaging client (Laravel Echo over Reverb). Optional by design: when no
// VITE_REVERB_APP_KEY is built in, or the socket never connects, window.Echo stays
// undefined/disconnected and the messaging pages keep using their HTTP poll fallback.
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

const key = import.meta.env.VITE_REVERB_APP_KEY;
const csrf =
    document.querySelector('meta[name="csrf-token"]')?.content ??
    document.querySelector('input[name="_token"]')?.value;

// Only pages that opt in (data-realtime on <body> or any element) open a socket.
if (key && csrf && document.querySelector('[data-realtime]')) {
    window.Pusher = Pusher;
    const scheme = import.meta.env.VITE_REVERB_SCHEME ?? 'https';

    window.Echo = new Echo({
        broadcaster: 'reverb',
        key,
        wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
        wsPort: Number(import.meta.env.VITE_REVERB_PORT || 80),
        wssPort: Number(import.meta.env.VITE_REVERB_PORT || 443),
        forceTLS: scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        authEndpoint: '/broadcasting/auth',
        auth: { headers: { 'X-CSRF-TOKEN': csrf } },
    });
}

/** True while the websocket is up; pages use it to choose socket vs. poll. */
window.fecapmeSocketConnected = () => {
    try {
        return Boolean(window.Echo) && window.Echo.connector.pusher.connection.state === 'connected';
    } catch {
        return false;
    }
};

/** Calls fn(connected) whenever the socket connects or drops. */
window.fecapmeOnSocketState = (fn) => {
    if (!window.Echo) {
        fn(false);
        return;
    }
    window.Echo.connector.pusher.connection.bind('state_change', (s) => fn(s.current === 'connected'));
    fn(window.fecapmeSocketConnected());
};

window.dispatchEvent(new Event('fecapme:echo-ready'));
