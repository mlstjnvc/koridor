import { useConnectionStatus, useEcho } from '@laravel/echo-vue';
import { onBeforeUnmount, onMounted } from 'vue';
import type { Ref } from 'vue';
import { fetchMatch } from '@/lib/game/api';
import { newer } from '@/lib/game/sync';
import type { MatchData } from '@/types/game';

/**
 * Keeps `match` in step with the server:
 *  - applies `match.updated` broadcasts that are newer than what we have;
 *  - refetches the full state whenever the channel (re)subscribes — first load,
 *    after a dropped connection — and when the tab becomes visible again,
 *    so nothing broadcast while we were away is lost.
 */
export function useMatchSync(
    match: Ref<MatchData>,
    onRemoteUpdate?: (fresh: MatchData) => void,
) {
    const status = useConnectionStatus();

    function apply(incoming: MatchData) {
        const fresh = newer(match.value, incoming);
        if (fresh) {
            match.value = fresh;
            onRemoteUpdate?.(fresh);
        }
    }

    async function resync() {
        try {
            apply(await fetchMatch(match.value.id));
        } catch {
            // offline or server hiccup: the next (re)subscription or visibility change retries
        }
    }

    const { channel } = useEcho<MatchData>(
        `match.${match.value.id}`,
        '.match.updated',
        apply,
    );

    function onVisible() {
        if (document.visibilityState === 'visible') {
            void resync();
        }
    }

    onMounted(() => {
        channel().subscribed(() => void resync());
        document.addEventListener('visibilitychange', onVisible);
    });
    onBeforeUnmount(() =>
        document.removeEventListener('visibilitychange', onVisible),
    );

    return { status, resync };
}
