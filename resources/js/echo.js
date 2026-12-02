import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

// Runtime values emitted by app.blade.php, then the build-time VITE_REVERB_*
// (dev), then the page's own origin. The host must never be undefined, or
// pusher-js would talk to Pusher's own servers.
const reverb = window.__reverb ?? {};
const env = import.meta.env;
const scheme = reverb.scheme ?? env.VITE_REVERB_SCHEME ?? window.location.protocol.replace(':', '');
const host = reverb.host ?? env.VITE_REVERB_HOST ?? window.location.hostname;
const port = reverb.port ?? env.VITE_REVERB_PORT ?? (window.location.port || (scheme === 'https' ? 443 : 80));

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: reverb.key ?? env.VITE_REVERB_APP_KEY,
    wsHost: host,
    wsPort: port,
    wssPort: port,
    forceTLS: scheme === 'https',
    enabledTransports: ['ws', 'wss'],
});
