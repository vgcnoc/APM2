import { ref } from 'vue';
import axios from 'axios';

const ALLOWED_POLL_SECONDS = [0, 5, 15, 30, 60];

/**
 * Shared account-level NOC poll interval synchronizer.
 * Keeps `Pause`, `5s`, `15s`, `30s`, and `60s` synchronized across tabs, browsers, and devices
 * logged into the same account using DB-backed monotonic versions + BroadcastChannel.
 */
export function useNocPollSync({
    prefKey,
    responseField,
    initialInterval = 15,
    initialVersion = 0,
    isRefreshing,
    onRefreshNeeded,
}) {
    const normalizeInterval = (sec, fallback = 15) => (
        ALLOWED_POLL_SECONDS.includes(Number(sec)) ? Number(sec) : fallback
    );

    const startVal = normalizeInterval(initialInterval, 15);
    const pollInterval = ref(startVal);
    const countdown = ref(startVal);
    let appliedVersion = Number(initialVersion || 0);
    let pendingSaves = 0;
    let timerId = null;
    let pauseSyncTick = 0;
    let broadcastChannel = null;
    let visibilityHandler = null;

    const triggerRefresh = () => {
        if (typeof onRefreshNeeded === 'function') {
            onRefreshNeeded();
        }
    };

    const applySyncedPoll = (meta, { triggerIfUnpaused = false } = {}) => {
        if (!meta || typeof meta !== 'object' || pendingSaves > 0) return;
        const incomingVer = Number(meta.ver ?? 0);
        if (incomingVer <= appliedVersion) {
            return;
        }

        const incomingSec = normalizeInterval(meta.poll_sec, pollInterval.value);
        const prev = pollInterval.value;
        appliedVersion = incomingVer;
        pollInterval.value = incomingSec;
        countdown.value = incomingSec === 0
            ? 0
            : (countdown.value > 0 && countdown.value <= incomingSec ? countdown.value : incomingSec);

        if (triggerIfUnpaused && incomingSec > 0 && (prev === 0 || incomingSec < prev)) {
            triggerRefresh();
        }
    };

    const fetchRemotePref = async () => {
        if (pendingSaves > 0) return;
        try {
            const { data } = await axios.get('/profile/noc-preferences');
            const meta = data?.[responseField];
            if (meta) {
                applySyncedPoll(meta, { triggerIfUnpaused: true });
            }
        } catch {
            // Silently ignore transient network issues during background pref sync
        }
    };

    const setPollInterval = async (sec) => {
        const nextSec = normalizeInterval(sec, 15);
        const prev = pollInterval.value;
        pollInterval.value = nextSec;
        countdown.value = nextSec;
        pauseSyncTick = 0;
        pendingSaves += 1;

        try {
            const { data } = await axios.post('/profile/noc-preferences', {
                key: prefKey,
                value: nextSec,
            });
            const meta = data?.sync_poll;
            if (meta) {
                appliedVersion = Math.max(appliedVersion, Number(meta.ver ?? 0));
                broadcastChannel?.postMessage({ key: prefKey, meta });
            }
        } catch (err) {
            console.warn(`Gagal menyimpan preferensi polling (${prefKey}):`, err);
        } finally {
            pendingSaves = Math.max(0, pendingSaves - 1);
            if (nextSec > 0 && (prev === 0 || nextSec < prev)) {
                triggerRefresh();
            }
        }
    };

    const startSync = () => {
        if (typeof window !== 'undefined' && 'BroadcastChannel' in window) {
            broadcastChannel = new BroadcastChannel('vizbill_noc_prefs');
            broadcastChannel.onmessage = (event) => {
                if (event?.data?.key === prefKey && event?.data?.meta) {
                    applySyncedPoll(event.data.meta, { triggerIfUnpaused: true });
                }
            };
        }

        if (typeof document !== 'undefined') {
            visibilityHandler = () => {
                if (!document.hidden) {
                    fetchRemotePref();
                }
            };
            document.addEventListener('visibilitychange', visibilityHandler);
        }

        timerId = setInterval(() => {
            if (typeof document !== 'undefined' && document.hidden) return;
            if (pollInterval.value <= 0) {
                pauseSyncTick += 1;
                if (pauseSyncTick >= 5) {
                    pauseSyncTick = 0;
                    fetchRemotePref();
                }
                return;
            }
            if (isRefreshing?.value) return;
            if (countdown.value > 1) {
                countdown.value -= 1;
            } else {
                triggerRefresh();
            }
        }, 1000);
    };

    const stopSync = () => {
        if (timerId) {
            clearInterval(timerId);
            timerId = null;
        }
        if (broadcastChannel) {
            broadcastChannel.close();
            broadcastChannel = null;
        }
        if (visibilityHandler && typeof document !== 'undefined') {
            document.removeEventListener('visibilitychange', visibilityHandler);
            visibilityHandler = null;
        }
    };

    return {
        pollInterval,
        countdown,
        setPollInterval,
        applySyncedPoll,
        startSync,
        stopSync,
    };
}
