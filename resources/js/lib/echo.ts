import { configureEcho } from '@laravel/echo-vue';
import { xsrfToken } from '@/lib/game/http';

type AuthCallback = (
    error: Error | null,
    data: { auth: string; channel_data?: string } | null,
) => void;

/**
 * Reverb connection. Private channels are authorised with a fresh XSRF token on
 * every subscription: the default CSRF <meta> approach goes stale after an
 * Inertia login (the session token rotates without a full page load).
 */
export function initializeEcho(): void {
    configureEcho({
        broadcaster: 'reverb',
        ...sameOriginWhenUnconfigured(),
        channelAuthorization: {
            customHandler: (
                {
                    socketId,
                    channelName,
                }: { socketId: string; channelName: string },
                callback: AuthCallback,
            ) => {
                fetch('/broadcasting/auth', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-XSRF-TOKEN': xsrfToken(),
                    },
                    body: JSON.stringify({
                        socket_id: socketId,
                        channel_name: channelName,
                    }),
                })
                    .then(async (response) => {
                        if (!response.ok) {
                            throw new Error(
                                `Channel auth failed (${response.status})`,
                            );
                        }
                        callback(null, await response.json());
                    })
                    .catch((error: Error) => callback(error, null));
            },
        },
    });
}

/**
 * Development sets VITE_REVERB_HOST (Reverb on its own port). Production leaves it empty:
 * Caddy proxies /app on the site's own origin, so the browser connects back to the page's
 * host/port/scheme. Switching from an IP to a domain then needs no asset rebuild.
 */
function sameOriginWhenUnconfigured() {
    if (import.meta.env.VITE_REVERB_HOST) {
        return {};
    }

    const tls = window.location.protocol === 'https:';
    const port = Number(window.location.port) || (tls ? 443 : 80);

    return {
        wsHost: window.location.hostname,
        wsPort: port,
        wssPort: port,
        forceTLS: tls,
        enabledTransports: ['ws', 'wss'] as ('ws' | 'wss')[],
    };
}
